<?php

namespace App\Utils;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: a different price for one patient.
 *
 * The doctor ticks a procedure, a lab test or a scan and, when he holds "clinic.patient_price", may bill it for this
 * patient at another price than the clinic's: more (more work than usual), less (family, can't pay) or free. A reason
 * is always asked. Nothing else changes: the clinic's price stays, the invoice is made at the patient's price, and the
 * change is kept in patient_price_changes so the manager sees it (bubble, its own page, month-end checklist).
 *
 * Form fields, for a ticked item only:  pp[kind][id] = the price   ppr[kind][id] = why
 *   kind  proc (clinic_procedures.id) | lab (lab_tests.id) | imaging (imaging_catalogue.id)
 *
 * A consultation fee made free, lower or higher for one patient is kept here too (kind consult, item_id = the visit):
 * see App\Utils\VisitFee.
 */
class PatientPrice
{
    public const KINDS = ['proc', 'lab', 'imaging', 'consult'];

    public const FEE_MAX = 100000000;

    public static function available(): bool
    {
        static $on = null;

        return $on ??= Schema::hasTable('patient_price_changes');
    }

    /** May give one patient another price. */
    public static function canSet($user = null): bool
    {
        $user = $user ?? auth()->user();

        return $user && self::available() && $user->can('clinic.patient_price');
    }

    /** Looks at every price changed (the manager, the accountant). */
    public static function canReview($user = null): bool
    {
        $user = $user ?? auth()->user();

        return $user && self::available() && ($user->can('profit_loss_report.view') || $user->can('clinic_settings.manage'));
    }

    /** What was typed for one ticked item: ['fee' => float|null (blank), 'reason' => string]. */
    protected static function typed(Request $r, string $kind, int $id): ?array
    {
        $all = (array) $r->input('pp.'.$kind, []);
        if (! array_key_exists($id, $all) && ! array_key_exists((string) $id, $all)) {
            return null;
        }
        $v = trim(str_replace([' ', ','], ['', '.'], (string) ($all[$id] ?? '')));

        return ['fee' => $v === '' ? null : $v, 'reason' => trim((string) $r->input('ppr.'.$kind.'.'.$id, ''))];
    }

    /**
     * Checks the prices typed for the items ticked, before anything is saved. $items: kind => [id => [name, list fee]].
     * Returns the refusal, or null.
     */
    public static function check(Request $r, array $items): ?string
    {
        if (! self::available()) {
            return null;
        }
        foreach ($items as $kind => $rows) {
            foreach ($rows as $id => [$name, $list]) {
                $t = self::typed($r, $kind, (int) $id);
                if ($t === null || $t['fee'] === null) {
                    continue;
                }
                if (! is_numeric($t['fee']) || (float) $t['fee'] < 0) {
                    return __('pprice.err_number', ['name' => $name]);
                }
                if ((float) $t['fee'] > self::FEE_MAX) {
                    return __('pprice.err_max', ['name' => $name]);
                }
                if (abs(round((float) $t['fee'], 2) - round((float) $list, 2)) < 0.005) {
                    continue;   // the clinic's price, unchanged
                }
                if (! self::canSet()) {
                    return __('pprice.err_perm', ['name' => $name]);
                }
                if (mb_strlen($t['reason']) < 3) {
                    return __('pprice.err_reason', ['name' => $name]);
                }
            }
        }

        return null;
    }

    /** The patient's price for one ticked item, or null when it is the clinic's (checked before by check()). */
    public static function pick(Request $r, string $kind, int $id, float $list): ?array
    {
        if (! self::available() || ! self::canSet()) {
            return null;
        }
        $t = self::typed($r, $kind, $id);
        if ($t === null || $t['fee'] === null || ! is_numeric($t['fee'])) {
            return null;
        }
        $fee = round(max(0, (float) $t['fee']), 4);
        if (abs(round($fee, 2) - round($list, 2)) < 0.005) {
            return null;
        }

        return ['fee' => $fee, 'list' => $list, 'reason' => mb_substr($t['reason'], 0, 255)];
    }

    /** Keeps one change. */
    public static function log(int $bid, string $kind, int $item_id, array $price, string $name, int $contact_id, ?int $consultation_id, ?int $transaction_id, int $user_id): void
    {
        DB::table('patient_price_changes')->insert([
            'business_id' => $bid, 'kind' => $kind, 'item_id' => $item_id, 'consultation_id' => $consultation_id,
            'contact_id' => $contact_id, 'transaction_id' => $transaction_id, 'name' => mb_substr($name, 0, 191),
            'list_fee' => $price['list'], 'fee' => $price['fee'], 'reason' => $price['reason'],
            'changed_by' => $user_id, 'created_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ the manager's page

    /** The changes between two dates: rows + totals. $only_by: a doctor sees only his own. */
    public static function list(int $bid, string $start, string $end, ?string $kind = null, ?int $by = null, bool $unseen = false, ?int $only_by = null): array
    {
        $q = DB::table('patient_price_changes as c')
            ->leftJoin('contacts as p', 'p.id', '=', 'c.contact_id')
            ->leftJoin('users as u', 'u.id', '=', 'c.changed_by')
            ->leftJoin('users as s', 's.id', '=', 'c.seen_by')
            ->leftJoin('transactions as t', 't.id', '=', 'c.transaction_id')
            ->where('c.business_id', $bid)
            ->whereBetween('c.created_at', [$start.' 00:00:00', $end.' 23:59:59']);
        if ($kind && in_array($kind, self::KINDS, true)) {
            $q->where('c.kind', $kind);
        }
        if ($by) {
            $q->where('c.changed_by', $by);
        }
        if ($only_by) {
            $q->where('c.changed_by', $only_by);
        }
        if ($unseen) {
            $q->whereNull('c.seen_at');
        }
        $rows = $q->orderByDesc('c.created_at')->orderByDesc('c.id')->limit(1000)
            ->get(['c.*', 'p.name as patient', 'p.contact_id as patient_no', 't.invoice_no', 't.payment_status',
                DB::raw("TRIM(CONCAT(COALESCE(u.surname,''),' ',COALESCE(u.first_name,''),' ',COALESCE(u.last_name,''))) as by_name"),
                DB::raw("TRIM(CONCAT(COALESCE(s.first_name,''),' ',COALESCE(s.last_name,''))) as seen_name")]);
        $less = $more = 0.0;
        foreach ($rows as $r) {
            $d = (float) $r->fee - (float) $r->list_fee;
            $d < 0 ? $less += -$d : $more += $d;
        }

        return ['rows' => $rows, 'n' => $rows->count(), 'less' => $less, 'more' => $more,
            'free' => $rows->filter(fn ($r) => (float) $r->fee <= 0)->count(),
            'unseen' => $rows->whereNull('seen_at')->count()];
    }

    public static function unseenCount(int $bid): int
    {
        return self::available() ? DB::table('patient_price_changes')->where('business_id', $bid)->whereNull('seen_at')->count() : 0;
    }

    public static function markSeen(int $bid, array $ids, int $user_id): int
    {
        if (! $ids) {
            return 0;
        }

        return DB::table('patient_price_changes')->where('business_id', $bid)->whereNull('seen_at')->whereIn('id', array_map('intval', $ids))
            ->update(['seen_by' => $user_id, 'seen_at' => now()]);
    }

    /** For the bubble: one line for the manager while changes wait to be looked at. */
    public static function activityItems($user, int $bid): array
    {
        if (! self::canReview($user)) {
            return [];
        }
        $n = self::unseenCount($bid);
        if (! $n) {
            return [];
        }
        $last = DB::table('patient_price_changes as c')->leftJoin('users as u', 'u.id', '=', 'c.changed_by')
            ->where('c.business_id', $bid)->whereNull('c.seen_at')->orderByDesc('c.id')
            ->first(['c.name', 'c.list_fee', 'c.fee', 'c.reason', 'u.first_name', 'u.last_name']);
        $f = fn ($v) => number_format((float) $v, 0, '.', ',');

        return [[
            'key' => 'pprice', 'kind' => 'resume', 'group' => 'unfinished', 'icon' => 'fa-tags', 'color' => '#7c3aed',
            'title' => trans_choice('pprice.act_t', $n, ['n' => $n]),
            'sub' => __('pprice.act_s', ['who' => trim(($last->first_name ?? '').' '.($last->last_name ?? '')) ?: '—', 'name' => $last->name,
                'from' => $f($last->list_fee), 'to' => (float) $last->fee > 0 ? $f($last->fee) : __('pprice.free'), 'why' => $last->reason]),
            'action' => 'link', 'label' => __('pprice.act_btn'), 'url' => url('clinic/patient-prices?unseen=1'),
            'peek' => __('pprice.act_peek'),
        ]];
    }

    /** For the month-end checklist: how many changes in the period, and the money given away / added. */
    public static function periodSummary(int $bid, string $start, string $end): array
    {
        if (! self::available()) {
            return ['n' => 0, 'less' => 0, 'more' => 0];
        }
        $r = DB::table('patient_price_changes')->where('business_id', $bid)
            ->whereBetween('created_at', [$start.' 00:00:00', $end.' 23:59:59'])
            ->selectRaw('COUNT(*) n, COALESCE(SUM(GREATEST(list_fee - fee, 0)),0) less, COALESCE(SUM(GREATEST(fee - list_fee, 0)),0) more')->first();

        return ['n' => (int) $r->n, 'less' => (float) $r->less, 'more' => (float) $r->more];
    }
}
