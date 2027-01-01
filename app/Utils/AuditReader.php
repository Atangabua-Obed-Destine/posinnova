<?php

namespace App\Utils;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: Reports > Activity log, in words. Reads the lines of activity_log (what App\Utils\AuditTrail and
 * App\Observers\ProductChangeObserver keep, and the older, thinner lines) and says who did what, on which
 * document, what it was before and after, and why it may deserve a look. The page, the detail window, the
 * history of a document and the Excel file all use it, so they never disagree.
 */
class AuditReader
{
    const DELETED = ['sell_deleted', 'so_deleted', 'po_deleted', 'purchase_deleted', 'payment_deleted', 'expense_deleted', 'stock_adjustment_deleted',
        'stock_transfer_deleted', 'sell_return_deleted', 'ledger_discount_deleted', 'contact_deleted', 'product_deleted', 'role_deleted', 'deleted',
        'delivery_voided', 'sales_import_reverted', 'setup_deleted', 'rec_deleted', 'checkin_cancelled', 'plan_cancelled', ];

    const HIGH = ['sell_deleted', 'so_deleted', 'purchase_deleted', 'payment_deleted', 'expense_deleted', 'stock_adjustment_deleted', 'stock_transfer_deleted',
        'sell_return_deleted', 'ledger_discount_deleted', 'contact_deleted', 'product_deleted', 'role_deleted', 'deleted', 'sales_import_reverted', 'delivery_voided', 'pay_first_override', ];

    const ROUTINE = ['added', 'login', 'logout', 'product_added', 'vitals_taken', 'vitals_updated', 'appointment_booked', 'appointment_moved', 'claim_submitted',
        'email_notification_sent', 'sms_notification_sent', 'payment_reminder', 'payment_edited', 'register_opened', 'inventory_count_started',
        'inventory_count_submitted', 'imported', 'plan_subscribed', ];

    const PEOPLE = ['role_added', 'role_edited', 'role_deleted', 'settings_changed', 'doctor_fees_changed', 'whatsapp_settings_saved', 'password_changed',
        'setup_added', 'setup_changed', 'setup_deleted', ];

    /** A line from before the detail was kept: it cannot say whether a payment was added or changed, so it is listed. */
    const THIN = "JSON_EXTRACT(activity_log.properties, '$.doc') IS NULL";

    const RECORDS = ['rec_added', 'rec_changed', 'rec_deleted'];

    const FOCUS = ['attention', 'deleted', 'changed', 'payments', 'prices', 'people', 'cash', 'signins'];

    /** Kept in properties for the machine, or said elsewhere: not repeated under "other details". */
    const KNOWN = ['doc', 'changes', 'items', 'payments', 'flags', 'level', 'ctx', 'update_note', 'attributes', 'old', 'was_done', 'name', 'sku', 'via', 'id', 'invoice_no',
        'ref_no', 'amount', 'final_total', 'method', 'paid_on', 'transaction_id', 'location_id', 'supplier_business_name', 'type', 'date', 'origin', 'money', 'way',
        'username', 'difference', 'how', 'is_automatic', 'from_api', 'act', 'lead', 'also', 'tables', 'portal', 'warned', 'many', 'names', ];

    protected $bid;

    protected $u;

    protected $biz;

    protected $docs = [];

    protected $users = [];

    protected $methods;

    public function __construct($business_id)
    {
        $this->bid = (int) $business_id;
        $this->u = new BusinessUtil();
        $this->biz = $this->u->getDetails($this->bid);
    }

    // ------------------------------------------------------------------ which lines

    /** 3 to check, 2 a change, 1 routine: as kept on the line, else (older lines) from what it records. */
    public static function levelSql(): string
    {
        $in = fn ($a) => "'" . implode("','", $a) . "'";
        $j = fn ($p) => "JSON_UNQUOTE(JSON_EXTRACT(activity_log.properties, '$.$p'))";

        return "(CASE WHEN JSON_VALID(activity_log.properties) AND JSON_EXTRACT(activity_log.properties, '$.level') IS NOT NULL THEN CAST(" . $j('level') . " AS UNSIGNED)
            WHEN activity_log.description IN (" . $in(self::HIGH) . ") THEN 3
            WHEN activity_log.description IN (" . $in(self::ROUTINE) . ") THEN 1
            WHEN activity_log.description = 'edited' AND activity_log.subject_type = 'App\\\\Transaction' AND JSON_VALID(activity_log.properties) THEN
                (CASE WHEN COALESCE(" . $j('old.status') . ", '') NOT IN ('final','received','completed') THEN 1
                    WHEN CAST(" . $j('attributes.final_total') . " AS DECIMAL(22,4)) < CAST(" . $j('old.final_total') . " AS DECIMAL(22,4)) THEN 3 ELSE 2 END)
            ELSE 2 END)";
    }

    /** A completed sale or purchase changed afterwards. */
    protected static function completedSql(): string
    {
        return "activity_log.description = 'edited' AND activity_log.subject_type = 'App\\\\Transaction' AND JSON_VALID(activity_log.properties) AND JSON_UNQUOTE(JSON_EXTRACT(activity_log.properties, '$.old.status')) IN ('final','received','completed')";
    }

    /** The business's lines for a period, a person, a kind of record, a focus and words searched. */
    public function query(array $f)
    {
        $q = \Spatie\Activitylog\Models\Activity::query()->where('activity_log.business_id', $this->bid);
        if (! empty($f['start']) && ! empty($f['end'])) {
            $q->whereBetween('activity_log.created_at', [$f['start'] . ' 00:00:00', $f['end'] . ' 23:59:59']);
        }
        if (! empty($f['user'])) {
            $q->where('activity_log.causer_id', (int) $f['user']);
        }
        if (! empty($f['subject_id']) && ! empty($f['subject_class'])) {
            $q->where('activity_log.subject_type', $f['subject_class'])->where('activity_log.subject_id', (int) $f['subject_id']);
        }
        $this->kind($q, $f['kind'] ?? '');
        $this->focus($q, $f['focus'] ?? '');
        if (in_array($f['review'] ?? '', ['todo', 'follow', 'ok'], true)) {
            $q->whereRaw(AuditReview::sql($f['review']));
        }
        $this->search($q, trim((string) ($f['search'] ?? '')));

        return $q;
    }

    protected function kind($q, $kind): void
    {
        // the books' own lines (journal entries, accounts, budgets) only when asked for
        if ($kind === 'accounting') {
            $q->where('activity_log.subject_type', 'like', 'App\\\\Ledger\\\\%');

            return;
        }
        $q->where(fn ($w) => $w->whereNull('activity_log.subject_type')->orWhere('activity_log.subject_type', 'not like', 'App\\\\Ledger\\\\%'));
        $class = ['contact' => [\App\Contact::class], 'user' => [\App\User::class], 'product' => [\App\Product::class], 'cash_register' => [\App\CashRegister::class],
            'inventory_count' => [\App\InventoryCountSession::class],
            'settings' => array_merge([\App\Business::class, \Spatie\Permission\Models\Role::class, config('permission.models.role')], \App\Observers\AuditFieldsObserver::SETUP, AuditSweep::classes('setup')),
            'clinic' => array_merge(AuditSweep::classes('clinic'), [\App\ClinicInsurer::class, \App\ClinicWhatsappAccount::class]),
            'hotel' => AuditSweep::classes('hotel'), 'pressing' => AuditSweep::classes('pressing'), 'gym' => AuditSweep::classes('gym'), 'halls' => AuditSweep::classes('halls'), 'hr_payroll' => AuditSweep::classes('payroll'), ][$kind] ?? null;
        if ($class) {
            $q->whereIn('activity_log.subject_type', array_unique($class));
        } elseif ($kind === 'payment') {
            $q->whereIn('activity_log.description', ['payment_edited', 'payment_deleted']);
        } elseif ($kind === 'bills') {
            $q->where('activity_log.subject_type', \App\Transaction::class)
                ->whereIn('activity_log.subject_id', DB::table('transactions')->where('business_id', $this->bid)->where('type', 'sell')->whereNotNull('origin')->select('id'));
        } elseif ($kind) {
            // a deleted document is no longer in the transactions: its line says what it was
            $gone = ['sell' => 'sell_deleted', 'purchase' => 'purchase_deleted', 'expense' => 'expense_deleted', 'stock_adjustment' => 'stock_adjustment_deleted', 'sell_transfer' => 'stock_transfer_deleted',
                'sell_return' => 'sell_return_deleted', 'ledger_discount' => 'ledger_discount_deleted', 'sales_order' => 'so_deleted', 'purchase_order' => 'po_deleted', ][$kind] ?? null;
            $q->where('activity_log.subject_type', \App\Transaction::class)->where(function ($w) use ($kind, $gone) {
                $w->whereIn('activity_log.subject_id', DB::table('transactions')->where('business_id', $this->bid)->where('type', $kind)->select('id'));
                if ($gone) {
                    $w->orWhere('activity_log.description', $gone);
                }
            });
        }
    }

    protected function focus($q, $focus): void
    {
        $lv = self::levelSql();
        switch ($focus) {
            case 'important':
                $q->whereRaw($lv . ' >= 2');
                break;
            case 'attention':
                $q->whereRaw($lv . ' >= 3');
                break;
            case 'deleted':
                $q->whereIn('activity_log.description', self::DELETED);
                break;
            case 'changed':
                $q->whereRaw('(' . self::completedSql() . ') AND ' . $lv . ' >= 2');
                break;
            case 'payments':
                $q->where(fn ($w) => $w->where('activity_log.description', 'payment_deleted')->orWhere(fn ($x) => $x->where('activity_log.description', 'payment_edited')->whereRaw('(' . $lv . ' >= 2 OR ' . self::THIN . ')')));
                break;
            case 'prices':
                $q->whereIn('activity_log.description', ['product_edited', 'product_deleted']);
                break;
            case 'people':
                $q->where(fn ($w) => $w->whereIn('activity_log.description', self::PEOPLE)
                    ->orWhere(fn ($x) => $x->whereIn('activity_log.description', self::RECORDS)->whereIn('activity_log.subject_type', AuditSweep::classes('setup')))
                    ->orWhere(fn ($x) => $x->where('activity_log.subject_type', \App\User::class)->whereIn('activity_log.description', ['added', 'edited', 'deleted'])));
                break;
            case 'cash':
                $q->whereIn('activity_log.description', ['register_opened', 'register_closed']);
                break;
            case 'signins':
                $q->whereIn('activity_log.description', ['login', 'logout', 'login_failed']);
                break;
        }
    }

    /** An invoice or reference number, a customer, a product, a person, a note: wherever the line keeps it. */
    protected function search($q, string $s): void
    {
        if ($s === '') {
            return;
        }
        $like = fn ($x) => '%' . addcslashes($x, '\\%_') . '%';
        $q->where(function ($w) use ($s, $like) {
            $w->where('activity_log.properties', 'like', $like($s));
            $json = trim((string) json_encode($s), '"');
            if ($json !== $s) {
                $w->orWhere('activity_log.properties', 'like', $like($json));   // accents are kept as é
            }
            $w->orWhere(fn ($x) => $x->where('activity_log.subject_type', \App\Transaction::class)->whereIn('activity_log.subject_id',
                DB::table('transactions as t')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->where('t.business_id', $this->bid)
                    ->where(fn ($y) => $y->where('t.invoice_no', 'like', $like($s))->orWhere('t.ref_no', 'like', $like($s))->orWhere('c.name', 'like', $like($s))->orWhere('c.supplier_business_name', 'like', $like($s)))
                    ->select('t.id')));
            $w->orWhere(fn ($x) => $x->where('activity_log.subject_type', \App\Contact::class)->whereIn('activity_log.subject_id',
                DB::table('contacts')->where('business_id', $this->bid)->where(fn ($y) => $y->where('name', 'like', $like($s))->orWhere('supplier_business_name', 'like', $like($s))->orWhere('mobile', 'like', $like($s)))->select('id')));
            $w->orWhereIn('activity_log.causer_id', DB::table('users')->where('business_id', $this->bid)
                ->whereRaw("CONCAT_WS(' ', surname, first_name, last_name, username) LIKE ?", [$like($s)])->select('id'));
        });
    }

    // ------------------------------------------------------------------ the figures at the top

    public function summary(array $f): array
    {
        unset($f['focus'], $f['review']);
        $lv = self::levelSql();
        $done = self::completedSql();
        $num = fn ($p) => "CAST(JSON_UNQUOTE(JSON_EXTRACT(activity_log.properties, '$.$p')) AS DECIMAL(22,4))";
        $val = "IF(JSON_VALID(activity_log.properties), COALESCE(" . $num('doc.total') . ', ' . $num('attributes.final_total') . ', ' . $num('final_total') . ', ' . $num('amount') . ", 0), 0)";
        $money_deleted = array_diff(self::DELETED, ['ledger_discount_deleted', 'stock_transfer_deleted', 'setup_deleted', 'checkin_cancelled', 'po_deleted', 'so_deleted']);
        $in = fn ($a) => "activity_log.description IN ('" . implode("','", $a) . "')";
        $count = fn ($cond) => "SUM(CASE WHEN $cond THEN 1 ELSE 0 END)";
        $cols = "COUNT(*) n, SUM(CASE WHEN $lv >= 3 THEN 1 ELSE 0 END) attention, " . $count($in(self::DELETED)) . ' deleted, SUM(CASE WHEN ' . $in($money_deleted) . " THEN $val ELSE 0 END) deleted_value,
            " . $count("($done) AND $lv >= 2") . " changed, SUM(CASE WHEN $done THEN GREATEST(0, COALESCE(" . $num('old.final_total') . ' - ' . $num('attributes.final_total') . ', 0)) ELSE 0 END) lowered,
            ' . $count("activity_log.description = 'payment_deleted' OR (activity_log.description = 'payment_edited' AND ($lv >= 2 OR " . self::THIN . '))') . ' payments,
            ' . $count($in(['product_edited', 'product_deleted'])) . ' prices,
            ' . $count($in(self::PEOPLE) . ' OR (' . $in(self::RECORDS) . " AND activity_log.subject_type IN ('" . implode("','", array_map('addslashes', AuditSweep::classes('setup'))) . "')) OR (activity_log.subject_type = 'App\\\\User' AND " . $in(['added', 'edited', 'deleted']) . ')') . ' people,
            ' . $count($in(['register_opened', 'register_closed'])) . ' cash, ' . $count("activity_log.description = 'login'") . ' logins, ' . $count("activity_log.description = 'login_failed'") . ' failed,
            ' . $count("$lv <= 1") . ' routine, ' . $count("$lv >= 3 AND " . AuditReview::sql('todo')) . ' todo, ' . $count(AuditReview::sql('follow')) . ' follow, ' . $count(AuditReview::sql('ok')) . ' checked';
        $all = (array) $this->query($f)->toBase()->selectRaw($cols)->first();
        $people = $this->query($f)->toBase()->selectRaw('activity_log.causer_id uid, MIN(activity_log.created_at) first_at, MAX(activity_log.created_at) last_at, ' . $cols)
            ->groupBy('activity_log.causer_id')->orderByDesc('attention')->orderByDesc('n')->limit(100)->get()->map(function ($r) {
                $r->name = $r->uid ? ($this->user($r->uid) ?: '#' . $r->uid) : __('audit.system');

                return $r;
            })->all();

        return ['all' => array_map('floatval', $all), 'people' => $people];
    }

    // ------------------------------------------------------------------ one line, in words

    /** Reads once what several lines need: the documents of older lines, the people. */
    public function prime($rows): void
    {
        $tx = [];
        foreach ($rows as $r) {
            if ($r->subject_type === \App\Transaction::class && empty($this->props($r)['doc'])) {
                $tx[] = (int) $r->subject_id;
            }
        }
        foreach (array_chunk(array_diff(array_unique($tx), array_keys($this->docs)), 1000) as $ids) {
            $found = DB::table('transactions as t')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->leftJoin('business_locations as l', 'l.id', '=', 't.location_id')->whereIn('t.id', $ids)
                ->get(['t.id', 't.type', 't.origin', 't.status', 't.sub_status', 't.invoice_no', 't.ref_no', 't.final_total', 't.transaction_date', 't.created_by', 't.created_at', 't.contact_id', 'c.name', 'c.supplier_business_name', 'l.name as location']);
            foreach ($found as $t) {
                $this->docs[$t->id] = ['id' => $t->id, 'type' => $t->type, 'origin' => $t->origin, 'no' => $t->invoice_no ?: $t->ref_no, 'status' => $t->status, 'sub_status' => $t->sub_status, 'total' => (float) $t->final_total,
                    'contact' => trim((string) $t->supplier_business_name) ?: trim((string) $t->name), 'contact_id' => $t->contact_id, 'location' => $t->location, 'date' => substr((string) $t->transaction_date, 0, 16),
                    'by' => $this->user($t->created_by), 'by_id' => $t->created_by, 'recorded' => substr((string) $t->created_at, 0, 16), ];
            }
        }
    }

    public function line($r): array
    {
        $p = $this->props($r);
        $doc = $p['doc'] ?? ($r->subject_type === \App\Transaction::class ? ($this->docs[(int) $r->subject_id] ?? []) : []);
        $own = $doc['type'] ?? '';
        if (! $doc && ($r->subject_type === \App\Transaction::class || $r->subject_type === \App\TransactionPayment::class)) {
            // a document gone since, on an older line: what that line kept of it
            $own = ['sell_deleted' => 'sell', 'purchase_deleted' => 'purchase', 'expense_deleted' => 'expense', 'stock_adjustment_deleted' => 'stock_adjustment', 'sell_return_deleted' => 'sell_return',
                'so_deleted' => 'sales_order', 'po_deleted' => 'purchase_order', 'ledger_discount_deleted' => 'ledger_discount', 'ledger_discount_added' => 'ledger_discount', 'ledger_discount_edited' => 'ledger_discount', 'payment_deleted' => 'payment', ][$r->description] ?? ($p['attributes']['type'] ?? '');
            $doc = ['type' => $own];
        }
        $doc['no'] = $doc['no'] ?? ($p['invoice_no'] ?? ($p['ref_no'] ?? null));
        $amount = $doc['total'] ?? ($p['attributes']['final_total'] ?? ($p['final_total'] ?? ($p['amount'] ?? null)));
        $changes = $this->changes($r, $p, $doc);
        $flags = $this->flags($r, $p, $changes);
        $about = trim((string) ($doc['contact'] ?? ''));
        if ($about === '') {
            $about = trim((string) ($p['name'] ?? ($p['supplier_business_name'] ?? ($p['patient'] ?? ''))));
        }

        return [
            'id' => (int) $r->id, 'at' => Carbon::parse($r->created_at), 'uid' => $r->causer_id ? (int) $r->causer_id : null,
            'who' => $r->causer_id ? ($this->user($r->causer_id) ?: '#' . $r->causer_id) : ($r->description === 'login_failed' ? ($p['name'] ?? __('audit.unknown_person')) : (! empty($p['portal']) ? __('audit.who_portal', ['name' => $p['portal']]) : __('audit.system'))),
            'title' => $this->title($r, $p, $doc) . (! empty($p['many']) ? ' × ' . (int) $p['many'] : ''), 'kind' => $this->noun($own, $doc, $r), 'level' => (int) ($r->lv ?? ($p['level'] ?? 2)),
            'deleted' => in_array($r->description, self::DELETED, true),
            'no' => (string) ($doc['no'] ?? ''), 'of' => (string) ($doc['of'] ?? ''), 'about' => $about, 'sku' => (string) ($p['sku'] ?? ''), 'location' => (string) ($doc['location'] ?? ''),
            'amount' => is_numeric($amount) && ! in_array($r->description, ['login', 'logout'], true) ? (float) $amount : null,
            'changes' => $changes, 'note' => $this->note($r, $p), 'flags' => $flags, 'facts' => $this->facts($p),
            'ctx' => (array) ($p['ctx'] ?? []), 'doc' => $doc, 'link' => $this->link($r, $doc),
            'subject' => [(string) $r->subject_type, (int) $r->subject_id], 'recorded_detail' => isset($p['doc']) || isset($p['ctx']),
        ];
    }

    /** What a line changed, as short texts, for the list of activities in a document's own window (which shows status and total itself). */
    public function texts($r): array
    {
        $p = $this->props($r);
        $ownWindow = $r->subject_type === \App\Transaction::class;
        $c = array_filter($this->changes($r, $p, (array) ($p['doc'] ?? [])), fn ($x) => ! $ownWindow || in_array($x['group'], ['item', 'payment'], true));

        return array_map([self::class, 'text'], array_values($c));
    }

    protected function title($r, array $p, array $doc): string
    {
        $d = (string) $r->description;
        if (! empty($p['act']) && (! empty($p['lead']) || $d === 'acted') && \Illuminate\Support\Facades\Lang::has('audit_act.' . $p['act'])) {
            return __('audit_act.' . $p['act']);   // the action as the screen calls it
        }
        if ($d === 'login' && in_array($p['how'] ?? '', ['open', 'support'], true)) {
            return __($p['how'] === 'support' ? 'audit.t_support' : 'audit.t_opened');
        }
        $noun = $this->noun($doc['type'] ?? '', $doc, $r);
        if ($r->subject_type === \App\Transaction::class || $r->subject_type === \App\TransactionPayment::class) {
            if ($d === 'payment_edited') {
                $ops = array_unique(array_column($p['payments'] ?? [], 'op'));
                $out = in_array($doc['type'] ?? '', ['purchase', 'expense', 'sell_return', 'payroll', 'purchase_order'], true);
                if (count($ops) === 1) {
                    return __('audit.pay_' . $ops[0] . ($ops[0] === 'added' && $out ? '_out' : ''));
                }

                return __($ops ? 'audit.pay_changed' : 'audit.pay_any');
            }
            if ($d === 'payment_deleted') {
                return __('audit.pay_deleted');
            }
            if ($d === 'edited') {
                $was = $p['old']['status'] ?? null;
                $now = $p['attributes']['status'] ?? null;
                if ($was === 'draft' && $now === 'final') {
                    return __('audit.did_completed', ['doc' => $noun]);
                }

                return __('audit.did_changed', ['doc' => $noun]);
            }
            if ($d === 'added') {
                return __('audit.did_added', ['doc' => $noun]);
            }
            if (str_contains($d, 'deleted')) {
                return __('audit.did_deleted', ['doc' => $noun]);
            }
        }
        if (in_array($d, ['added', 'edited', 'deleted', 'contact_deleted', 'setup_added', 'setup_changed', 'setup_deleted', 'rec_added', 'rec_changed', 'rec_deleted'], true)) {
            if (! empty($p['money'])) {
                return __('audit.money_' . $p['money'] . ($d === 'setup_deleted' ? '_deleted' : ($d === 'setup_changed' ? '_changed' : '')));
            }
            $verb = ['added' => 'added', 'setup_added' => 'added', 'rec_added' => 'added', 'edited' => 'changed', 'setup_changed' => 'changed', 'rec_changed' => 'changed'][$d] ?? 'deleted';

            return __('audit.did_' . $verb, ['doc' => $noun]);
        }
        foreach (['audit.t_' . $d, 'lang_v1.' . $d] as $key) {
            $t = __($key);
            if ($t !== $key) {
                return $t;
            }
        }

        return mb_strtoupper(mb_substr($d, 0, 1)) . mb_substr(str_replace('_', ' ', $d), 1);
    }

    /** What the line is about, in one or two words. */
    protected function noun($type, array $doc, $r): string
    {
        if ($type === 'sell' && ! empty($doc['origin'])) {
            return __('lang_v1.so_one_' . $doc['origin']);
        }
        if ($type === 'sell' && ($doc['status'] ?? '') === 'draft') {
            return __('audit.n_' . (in_array($doc['sub_status'] ?? '', ['quotation', 'proforma'], true) ? $doc['sub_status'] : 'draft'));
        }
        if ($r->subject_type === \App\Contact::class) {
            return __('audit.n_' . (['supplier' => 'supplier', 'customer' => 'customer'][$type] ?? 'contact'));
        }
        $key = 'audit.n_' . ($type ?: strtolower(class_basename((string) $r->subject_type)));
        $t = __($key);
        if ($t !== $key) {
            return $t;
        }
        if (str_starts_with((string) $r->subject_type, 'App\\Ledger\\')) {
            return __('lang_v1.al_f_accounting');
        }

        return $type ? ucfirst(str_replace('_', ' ', $type)) : ucfirst(strtolower(trim(preg_replace('/(?<!^)[A-Z]/', ' $0', class_basename((string) $r->subject_type)))));
    }

    // ------------------------------------------------------------------ before and after

    /** [{op, label, from, to}] : op = changed, added, removed; from and to are already words. */
    protected function changes($r, array $p, array $doc): array
    {
        $out = $pays = [];
        foreach ((array) ($p['payments'] ?? []) as $x) {
            $back = (float) (($x['to'] ?? $x['from'])['amount'] ?? 0) < 0;   // kept as a negative payment
            $pays[] = ['op' => $x['op'], 'label' => __($back ? 'audit.f_given_back' : 'audit.f_payment'), 'from' => isset($x['from']) ? $this->payment($x['from']) : null, 'to' => isset($x['to']) ? $this->payment($x['to']) : null, 'group' => 'payment'];
        }
        foreach ((array) ($p['items'] ?? []) as $x) {
            $extra = array_values(array_intersect($x['f'] ?? [], ['disc', 'lot', 'exp', 'note', 'returned']));
            $out[] = ['op' => $x['op'], 'label' => $x['name'] ?? '', 'from' => isset($x['from']) ? $this->item($x['from'], $extra) : null, 'to' => isset($x['to']) ? $this->item($x['to'], $extra) : null, 'group' => 'item'];
        }
        if ($r->subject_type === \App\Product::class) {
            return array_merge($out, $this->productChanges((array) ($p['changes'] ?? [])));
        }
        foreach ((array) ($p['changes'] ?? []) as $x) {
            if (! is_array($x) || ! isset($x['f'])) {
                continue;
            }
            $out[] = ['op' => 'changed', 'label' => (! empty($x['of']) ? $x['of'] . ' · ' : '') . $this->field($x['f']), 'from' => ! empty($x['secret']) ? null : $this->value($x['f'], $x['from'] ?? null),
                'to' => ! empty($x['secret']) ? __('audit.secret_changed') : $this->value($x['f'], $x['to'] ?? null), 'group' => 'field', 'secret' => ! empty($x['secret'])];
        }
        if (isset($p['attributes'], $p['old']) || ($r->description !== 'added' && isset($p['attributes']))) {
            $have = array_column((array) ($p['changes'] ?? []), 'f');
            foreach (['status' => 'status', 'sub_status' => 'sub_status', 'final_total' => 'total', 'payment_status' => 'payment_status', 'shipping_status' => 'shipping_status'] as $k => $f) {
                $a = $p['old'][$k] ?? null;
                $b = $p['attributes'][$k] ?? null;
                if (! isset($p['old']) || in_array($f, $have, true) || ($a === null && $f !== 'shipping_status') || $b === null || $a === $b || (is_numeric($a) && is_numeric($b) && abs($a - $b) < 0.005)) {
                    continue;
                }
                $out[] = ['op' => 'changed', 'label' => $this->field($f), 'from' => $this->value($f, $a), 'to' => $this->value($f, $b), 'group' => 'field'];
            }
        }
        if ($r->description === 'payment_edited') {
            return array_merge($pays, $out);
        }
        // the totals first, then the items, then the money
        usort($out, fn ($a, $b) => ($a['group'] === 'item') <=> ($b['group'] === 'item'));
        $out = array_merge($out, $pays);
        if (isset($p['from'], $p['to']) && is_scalar($p['from']) && is_scalar($p['to'])) {
            $f = ['doctor_changed' => 'doctor', 'fee_changed' => 'fee', 'fee_waived' => 'fee', 'procedure_only' => 'fee'][$r->description] ?? 'status';
            $out[] = ['op' => 'changed', 'label' => $this->field($f), 'from' => $this->value($f, $p['from']), 'to' => $this->value($f, $p['to']), 'group' => 'field'];
        }

        return $out;
    }

    protected function productChanges(array $changes): array
    {
        $val = fn ($v) => $v === null || $v === '' ? null : ($v === 'yes' || $v === 'no' ? __('lang_v1.pa_' . $v) : (is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 4, '.', ','), '0'), '.') : (string) $v));
        $out = [];
        foreach ($changes as $c) {
            $f = (string) ($c['f'] ?? '');
            $key = 'lang_v1.pa_f_' . str_replace('.', '_', $f);
            $label = __($key);
            $label = ($label === $key ? $f : $label) . (! empty($c['g']) ? ' «' . $c['g'] . '»' : '') . (! empty($c['u']) ? ' (' . __('lang_v1.pa_per') . ' ' . $c['u'] . ')' : '') . (! empty($c['v']) ? ' [' . $c['v'] . ']' : '');
            if ($f === 'v.added') {
                $out[] = ['op' => 'added', 'label' => $label, 'from' => null, 'to' => ($c['to'] ?? '') . (! empty($c['buy']) ? ' · ' . __('lang_v1.pa_f_v_default_purchase_price') . ' ' . $val($c['buy']) : ''), 'group' => 'field'];
            } elseif ($f === 'v.removed') {
                $out[] = ['op' => 'removed', 'label' => $label, 'from' => $c['from'] ?? null, 'to' => null, 'group' => 'field'];
            } else {
                $out[] = ['op' => 'changed', 'label' => $label, 'from' => $val($c['from'] ?? null), 'to' => $val($c['to'] ?? null), 'group' => 'field'];
            }
        }

        return $out;
    }

    /** "6 tab × 500.00 = 3,000.00" */
    public function item(array $i, array $extra = []): string
    {
        $qty = (float) ($i['qty'] ?? 0);
        $s = $this->qty($qty) . (! empty($i['unit']) ? ' ' . $i['unit'] : '') . ' × ' . $this->money($i['price'] ?? 0) . ' = ' . $this->money($qty * (float) ($i['price'] ?? 0));
        foreach ($extra as $f) {
            $s .= ' · ' . $this->field('i_' . $f) . ' ' . (isset($i[$f]) ? ($f === 'exp' ? $this->date($i[$f], false) : $i[$f]) : '—');
        }

        return $s;
    }

    public function payment(array $x): string
    {
        return implode(' · ', array_filter([$this->money(abs((float) ($x['amount'] ?? 0))), $this->method($x['method'] ?? null), isset($x['on']) ? $this->date($x['on']) : null, $x['account'] ?? null, $x['no'] ?? null, $x['ref'] ?? null, $x['note'] ?? null],
            fn ($v) => $v !== null && $v !== ''));
    }

    /** The text of a change, for Excel and the sale's own activity list. */
    public static function text(array $c): string
    {
        if ($c['op'] === 'added') {
            return __('audit.op_added') . ' ' . $c['label'] . ($c['to'] !== null && $c['to'] !== '' ? ': ' . $c['to'] : '');
        }
        if ($c['op'] === 'removed') {
            return __('audit.op_removed') . ' ' . $c['label'] . ($c['from'] !== null && $c['from'] !== '' ? ': ' . $c['from'] : '');
        }

        return $c['label'] . ': ' . (! empty($c['secret']) ? $c['to'] : ($c['from'] ?? '—') . ' → ' . ($c['to'] ?? '—'));
    }

    protected function flags($r, array $p, array $changes): array
    {
        $out = [];
        if (! empty($p['warned'])) {
            $out[] = ['k' => 'warned', 't' => __('audit.flag_warned'), 'red' => true];
        }
        if (! empty($p['ctx']['support'])) {
            $out[] = ['k' => 'support', 't' => __('audit.flag_support'), 'red' => false];
        }
        foreach ((array) ($p['flags'] ?? []) as $f) {
            [$k, $v] = [$f[0] ?? '', $f[1] ?? null];
            $red = in_array($k, ['lowered', 'less', 'undone'], true);
            if ($k === 'lowered') {
                $v = $this->money($v, true);
            }
            $out[] = ['k' => $k, 't' => in_array($k, ['late', 'backdated', 'less'], true) ? trans_choice('audit.flag_' . $k, (int) $v, ['n' => (int) $v]) : __('audit.flag_' . $k, ['v' => (string) $v]), 'red' => $red];
        }
        if (! isset($p['flags']) && ! isset($p['doc'])) {
            $a = $p['old']['final_total'] ?? null;
            $b = $p['attributes']['final_total'] ?? null;
            if ($r->description === 'edited' && is_numeric($a) && is_numeric($b) && $a - $b > 0.004 && in_array($p['old']['status'] ?? '', AuditTrail::DONE, true)) {
                $out[] = ['k' => 'lowered', 't' => __('audit.flag_lowered', ['v' => $this->money($a - $b, true)]), 'red' => true];
            }
            // an older line that says "edited" and no more: said plainly, not left to be guessed
            if (! $changes && in_array($r->description, ['edited', 'payment_edited'], true) && empty($p['update_note'])) {
                $out[] = ['k' => 'unrecorded', 't' => __('audit.flag_unrecorded'), 'red' => false];
            }
        }
        if (isset($p['difference']) && (float) $p['difference'] < -0.004) {
            $out[] = ['k' => 'short', 't' => __('audit.flag_short', ['v' => $this->money(abs($p['difference']), true)]), 'red' => true];
        }

        return $out;
    }

    protected function note($r, array $p): string
    {
        $n = [];
        if (! empty($p['update_note']) && is_scalar($p['update_note'])) {
            $n[] = in_array($r->description, ['settings_changed', 'role_added', 'role_edited'], true) ? $this->plain((string) $p['update_note']) : (string) $p['update_note'];
        }
        if (! empty($p['username'])) {
            $n[] = __('audit.f_username') . ': ' . $p['username'];
        }
        if ($r->description === 'login' && ($p['how'] ?? '') === 'open') {
            $n[] = __('audit.n_opened');
        }
        if ($r->description === 'login_failed' && str_starts_with((string) ($p['how'] ?? ''), 'off_')) {
            $n[] = __('audit.n_' . $p['how']);
        }
        if (! empty($p['money'])) {
            $n[] = __('audit.way_' . (($p['way'] ?? '') === 'debit' ? 'out' : 'in'));
        }
        if ($r->description === 'payment_deleted') {
            $n[] = implode(' · ', array_filter([$this->method($p['method'] ?? null), ! empty($p['paid_on']) ? $this->date($p['paid_on']) : null]));
        }
        if ($r->subject_type === \App\Product::class && ! empty($p['via'])) {
            $via = explode('/', (string) $p['via'])[0];
            $known = ['products' => 'pa_via_product_form', 'update-product-price' => 'pa_via_bulk_price', 'import-products' => 'pa_via_import', 'inventory-count' => 'pa_via_inventory_count', 'purchases' => 'pa_via_purchase',
                'purchase-return' => 'pa_via_purchase', 'selling-price-group' => 'pa_via_price_group', 'import-opening-stock' => 'pa_via_import', 'opening-stock' => 'pa_via_opening_stock', 'pos' => 'pa_via_sale', 'sells' => 'pa_via_sale', 'console' => 'pa_via_system', ];
            $n[] = __('lang_v1.pa_via', ['where' => isset($known[$via]) ? __('lang_v1.' . $known[$via]) : $p['via']]);
        }
        if (! empty($p['is_automatic'])) {
            $n[] = __('lang_v1.automatic');
        }

        return implode(' · ', array_filter($n));
    }

    /** The names of settings and permissions inside a note, as the screens call them: "sell.view" is "View POS sell". */
    protected function plain(string $s): string
    {
        return preg_replace_callback('/(?<![\w.@])[a-z]+(?:[._][a-z0-9]+)+(?![\w@])/', function ($m) {
            foreach (['audit.f_', 'role.', 'lang_v1.', 'business.'] as $file) {
                $t = __($file . $m[0]);
                if (is_string($t) && $t !== $file . $m[0] && $t !== '') {
                    return rtrim(strip_tags($t), ' :');
                }
            }

            return str_contains($m[0], '.') ? str_replace(['.', '_'], [': ', ' '], $m[0]) : ucfirst(str_replace('_', ' ', $m[0]));
        }, $s);
    }

    /** What else the line keeps (a reason, a patient, a queue number...): label => value. */
    protected function facts(array $p): array
    {
        $out = [];
        if (! empty($p['doc']['when'])) {
            $out[__('audit.f_when')] = $this->date($p['doc']['when']);
        }
        if (! empty($p['doc']['month'])) {
            $out[__('audit.f_salary_month')] = substr($p['doc']['month'], 5, 2) . '/' . substr($p['doc']['month'], 0, 4);
        }
        if (! empty($p['warned']) && is_array($p['warned'])) {
            $out[__('audit.f_warned')] = (string) ($p['warned']['t'] ?? '');
            if (! empty($p['warned']['r'])) {
                $out[__('audit.f_reason')] = (string) $p['warned']['r'];
            }
        }
        if (! empty($p['also'])) {
            $out[__('audit.f_also')] = implode('; ', array_map([$this, 'also'], (array) $p['also']));
        }
        if (! empty($p['names'])) {
            $out[__('audit.f_names')] = (string) $p['names'];
        }
        foreach ($p as $k => $v) {
            if (in_array($k, self::KNOWN, true) || in_array($k, ['from', 'to'], true) && isset($p['from'], $p['to']) || $v === null || $v === '' || $v === [] || $v === false) {
                continue;
            }
            $v = is_array($v) ? $this->flat($v) : ($v === true ? __('messages.yes') : (string) $v);
            if ($v !== '') {
                $out[$this->field((string) $k)] = mb_substr($v, 0, 500);
            }
        }
        // a list of changes written in its own way (doctors' fees)
        if (! empty($p['changes']) && is_array($p['changes']) && ! isset(((array) reset($p['changes']))['f'])) {
            $out[$this->field('changes')] = mb_substr($this->flat($p['changes']), 0, 500);
        }

        return $out;
    }

    /** What was saved with the record: "Prescription line × 3 added", "Visit changed (Status: Waiting → Seen)". */
    protected function also(array $x): string
    {
        $key = 'audit.n_' . strtolower((string) ($x['c'] ?? ''));
        $s = __($key) !== $key ? __($key) : ucfirst(strtolower(trim(preg_replace('/(?<!^)[A-Z]/', ' $0', (string) ($x['c'] ?? '')))));
        $s .= (int) ($x['n'] ?? 1) > 1 ? ' × ' . (int) $x['n'] : '';
        $in = ! empty($x['names']) ? implode(', ', array_map(fn ($w) => preg_replace_callback('/^(deposit|payment|refund|transfer|charge|night|discount|sponsor|reduction)\b/', fn ($m) => __('audit.w_' . $m[1]), $w), $x['names'])) : '';
        if (! empty($x['ch'])) {
            $in = implode(', ', array_map(fn ($c) => ! empty($c['secret']) ? $this->field($c['f']) : self::text(['op' => 'changed', 'label' => $this->field($c['f']), 'from' => $this->value($c['f'], $c['from'] ?? null), 'to' => $this->value($c['f'], $c['to'] ?? null)]), $x['ch']));
        }

        return __('audit.also_' . ($x['op'] ?? 'changed'), ['x' => $s]) . ($in !== '' ? ' (' . $in . ')' : '');
    }

    protected function flat(array $a): string
    {
        $out = [];
        foreach ($a as $k => $v) {
            $v = is_array($v) ? '(' . $this->flat($v) . ')' : (is_bool($v) ? __($v ? 'messages.yes' : 'messages.no') : (string) $v);
            if ($v !== '' && $v !== '()') {
                $out[] = (is_int($k) ? '' : str_replace('_', ' ', $k) . ' ') . $v;
            }
        }

        return implode(', ', $out);
    }

    // ------------------------------------------------------------------ words and figures

    protected function field(string $f): string
    {
        $t = __('audit.f_' . $f);

        return $t !== 'audit.f_' . $f ? $t : ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $f)));
    }

    protected function value(string $f, $v)
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (in_array($f, ['total', 'tax', 'shipping', 'credit_limit', 'debt', 'ask_reduction', 'ask_sponsor', 'reduction', 'plan_down', 'undone'], true) && is_numeric($v)) {
            return $this->money($v);
        }
        if (in_array($f, ['date', 'dob', 'starts_at', 'ends_at', 'operation_date'], true)) {
            return $this->date($v, $f !== 'dob');
        }
        if ($f === 'purpose' && $v === 'procedure') {
            return __('procedures.only');
        }
        if ($f === 'locations' && $v === 'all') {
            return __('audit.all_locations');
        }
        if (in_array($f, ['status', 'queue_status', 'sub_status', 'payment_status', 'shipping_status', 'hk_status'], true)) {
            foreach (['audit.s_' . $v, 'lang_v1.' . $v] as $key) {
                if (is_string($t = __($key)) && $t !== $key) {
                    return $t;
                }
            }
        }
        if ($f === 'status' && ($b = ['let_go' => 'is_', 'held' => 'st_', 'back' => 'is_', 'to_test' => 'st_', 'thrown' => 'st_', 'split' => 'st_', 'stopped' => 'is_'][$v] ?? null)) {
            return __('blood.' . $b . $v);
        }
        // an operation (App\Utils\TheatreSafety): its codes in words
        $op = ['urgency' => 'urg_', 'side' => 'side_', 'outcome' => 'o_', 'consent_by' => 'c_', 'cancel_reason' => 'x_', 'anaesthesia' => 'an_', 'step' => 's_'][$f] ?? null;
        if ($op && is_string($v) && is_string($t = __($k = 'theatre.' . $op . $v)) && $t !== $k) {
            return $t;
        }
        if ($f === 'kit_mode' && in_array($v, \App\Utils\TheatreCosts::MODES, true)) {
            return __('opcost.mode_' . $v);
        }
        // the registers (App\Utils\Registers): their codes in words
        $op = ['cause' => 'ca_', 'handed_as' => 'ha_', 'police' => 'yn_', 'vaccine' => 'v_', 'status' => 'end_'][$f] ?? null;
        if ($op && is_string($v) && is_string($t = __($k = 'reg.' . $op . $v)) && $t !== $k) {
            return $t;
        }
        // the blood bank (App\Utils\BloodBank): its codes in words
        $op = ['product' => 'p_', 'crossmatch' => 'x_', 'urgency' => 'urg_', 'cancel_reason' => 'c_', 'reason' => 're_', 'thrown_why' => 'th_'][$f] ?? null;
        if ($op && is_string($v) && is_string($t = __($k = 'blood.' . $op . $v)) && $t !== $k) {
            return $t;
        }
        if (in_array($f, ['allow_login', 'is_active', 'is_closed', 'is_default', 'is_export', 'is_cmmsn_agnt', 'selected_contacts', 'is_enable_service_staff_pin', 'is_dispensed', 'is_paid', 'price_pending', 'fee_charged', 'legal_hold', 'may_leave', 'enabled', 'express', 'skipped'], true) || preg_match('/(^|_)(enabled?|needs|requires?|allow|covers|approval)(_|$)/', $f) && in_array((string) $v, ['0', '1'], true) || str_starts_with($f, 'show_')) {
            return __((int) $v ? 'messages.yes' : 'messages.no');
        }
        if (is_numeric($v) && preg_match('/(^|_)(fee|fees|amount|price|total|rate|salary|balance|deposit|credit|cost|owes)($|_)/', $f)) {
            return $this->money($v);
        }
        if (is_string($v) && preg_match('/^\d+\.\d{4}$/', $v)) {
            return $this->qty($v);
        }
        if (is_string($v) && preg_match('/^\d{4}-\d\d-\d\d( \d\d:\d\d(:\d\d)?)?$/', $v)) {
            return $this->date($v, strlen($v) > 10 && ! str_ends_with($v, ' 00:00:00'));
        }

        if (is_string($v) && preg_match('/^[\[{]/', $v) && is_array($a = json_decode($v, true))) {
            $v = $a; // a setting kept as a list
        }

        return is_array($v) ? ($this->flat($v) ?: null) : (string) $v;
    }

    public function money($v, bool $symbol = false): string
    {
        return $this->u->num_f((float) $v, $symbol, $this->biz);
    }

    protected function qty($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 4, '.', ','), '0'), '.');
    }

    public function date($v, bool $time = true): string
    {
        try {
            return $this->u->format_date($v instanceof Carbon ? $v->format('Y-m-d H:i:s') : (string) $v, $time, $this->biz);
        } catch (\Throwable $e) {
            return (string) $v;
        }
    }

    protected function method($m): ?string
    {
        if (! $m) {
            return null;
        }
        $this->methods = $this->methods ?? $this->u->payment_types(null, true, $this->bid);

        return $this->methods[$m] ?? ucfirst(str_replace('_', ' ', $m));
    }

    protected function user($id): ?string
    {
        if (! $id) {
            return null;
        }
        if (! array_key_exists($id, $this->users)) {
            $this->users[$id] = AuditTrail::userName($id);
        }

        return $this->users[$id];
    }

    protected function props($r): array
    {
        $p = $r->properties;

        return is_object($p) && method_exists($p, 'toArray') ? $p->toArray() : (is_string($p) ? (array) json_decode($p, true) : (array) $p);
    }

    /** Where the document can be seen: ['url' =>, 'modal' => bool], or null (deleted, or no screen of its own). */
    protected function link($r, array $doc): ?array
    {
        $type = $doc['type'] ?? '';
        $id = (int) $r->subject_id;
        if ($r->subject_type === \App\TransactionPayment::class && ! empty($doc['of_id'])) {
            [$type, $id] = [$doc['of_type'] ?? '', (int) $doc['of_id']];
        } elseif (in_array($r->description, self::DELETED, true)) {
            return null;
        }
        if ($r->subject_type === \App\Contact::class) {
            return ['url' => '/contacts/' . $id, 'modal' => false];
        }
        if ($r->subject_type === \App\User::class) {
            return ['url' => '/users/' . $id, 'modal' => false];
        }
        if ($r->subject_type === \App\Product::class) {
            return ['url' => '/products/view/' . $id, 'modal' => true];
        }
        $own = ['App\Consultation' => 'consultations/', 'App\Admission' => 'admissions/', 'App\LabRequest' => 'lab-requests/', 'App\ImagingRequest' => 'imaging-requests/', 'App\Visit' => 'visits/', 'App\TheatreBooking' => 'theatre/', 'App\BloodRequest' => 'blood-bank/requests/', 'App\BloodBag' => 'blood-bank/bags/', 'App\BloodDonor' => 'blood-bank/donors/', 'App\InjuryCase' => 'registers/accidents/', 'App\PhysioCourse' => 'physio/', 'App\SickleFile' => 'registers/sickle/', 'App\IcuStay' => 'icu/', 'App\EyeExam' => 'eyes/exams/', 'App\CareCase' => 'registers/tb/',
            'App\AntenatalRecord' => 'antenatal/', 'App\DeliveryRecord' => 'deliveries/', 'App\LabourWatch' => 'labour/', 'App\FpVisit' => 'family-planning/visits/', 'App\GrowthVisit' => 'child-growth/visits/', 'App\NewbornResus' => 'newborn-resus/', 'App\PatientProcedure' => 'clinic/procedures/done/', 'App\MorgueRecord' => 'morgue/', 'App\ClinicDocument' => 'clinic/documents/', 'App\ClinicOutsideTest' => 'clinic/outside-tests/',
            'App\ClinicClaim' => 'clinic/claims/', 'App\ClinicSubscription' => 'clinic/plans/', 'App\HotelReservation' => 'hotel/reservations/', 'App\PressingOrder' => 'pressing/orders/', 'App\HallBooking' => 'halls/bookings/', 'App\GymMember' => 'gym/members/',
            'App\InventoryCountSession' => 'inventory-count/', ][(string) $r->subject_type] ?? null;
        if ($own && $id) {
            return ['url' => '/' . $own . $id, 'modal' => false];
        }
        $path = ['sell' => 'sells', 'sales_order' => 'sells', 'purchase' => 'purchases', 'purchase_order' => 'purchase-order', 'stock_adjustment' => 'stock-adjustments', 'sell_transfer' => 'stock-transfers'][$type] ?? null;
        if (! $path || ! DB::table('transactions')->where('id', $id)->where('business_id', $this->bid)->exists()) {
            return null;
        }

        return ['url' => '/' . $path . '/' . $id, 'modal' => true];
    }
}
