<?php

namespace App\Utils;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: "Find an invoice" in the activity bubble (layouts/partials/invoice_finder) and the documents the AI
 * assistant looks up by number (Ai\AskContext::documents). Finds sales (with quotations, drafts and parked sales),
 * returns and purchases by their number, the customer's / supplier's name or phone, newest first, the same number
 * before the numbers that only contain it. Only what this person may see: their rights (all / own only) and branches.
 */
class DocumentFinder
{
    /** Which documents of each kind this person may see: 'all', 'own' or null (none). */
    public static function rights($user)
    {
        $sell = ($user->can('sell.view') || $user->can('direct_sell.view') || $user->can('direct_sell.access')) ? 'all' : ($user->can('view_own_sell_only') ? 'own' : null);

        return [
            'sell' => $sell, 'sell_return' => $sell,
            'purchase' => $user->can('purchase.view') ? 'all' : ($user->can('view_own_purchase') ? 'own' : null),
            'expense' => $user->can('all_expense.access') ? 'all' : ($user->can('view_own_expense') ? 'own' : null),
        ];
    }

    /** The finder is shown to whoever may see sales or purchases. */
    public static function available($user, $business_id)
    {
        try {
            if (! $user || ! $business_id) {
                return false;
            }
            $r = self::rights($user);

            return (bool) ($r['sell'] || $r['purchase']);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** The same number: exactly, or the same digits at the end ("297" is 0297 and INV2026/0297, never 1297). */
    public static function sameNumber($value, $num)
    {
        $v = mb_strtolower(trim((string) $value));
        $num = mb_strtolower(trim((string) $num));
        if ($v === '' || $num === '') {
            return false;
        }
        if ($v === $num) {
            return true;
        }
        if (! preg_match('/([0-9]+)$/', $num, $m) || ! preg_match('/^[a-z]{0,6}[\/\-]?[0-9\/\-]*$/', $num)) {
            return false;
        }
        $digits = ltrim($m[1], '0') ?: '0';

        return (bool) preg_match('/(^|[^0-9])0*' . preg_quote($digits, '/') . '$/', $v);
    }

    /** The kinds this person may search, as offered in the finder. */
    public static function kinds($user)
    {
        $r = self::rights($user);

        return array_values(array_filter(['sell' => $r['sell'] ? 'sell' : null, 'sell_return' => $r['sell_return'] ? 'sell_return' : null,
            'purchase' => $r['purchase'] ? 'purchase' : null]));
    }

    /**
     * Search. $kind: sell | sell_return | purchase. $q: a number, a name or a phone ('' = the latest ones).
     * Returns up to $limit rows: id, kind, number, date, contact, phone, location, total, paid, due, state, open (url).
     */
    public static function search($user, $business_id, $permitted, $q, $kind = 'sell', $limit = 15)
    {
        $rights = self::rights($user);
        if (! isset($rights[$kind]) || ! $rights[$kind] || $kind === 'expense') {
            return [];
        }
        $q = trim(mb_substr((string) $q, 0, 60));
        $ql = mb_strtolower($q);
        $t = DB::table('transactions as t')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $business_id)->where('t.type', $kind);
        if ($kind === 'sell') {
            $t->whereIn('t.status', ['final', 'draft']);
        }
        if (! empty($permitted) && $permitted !== 'all') {
            $t->whereIn('t.location_id', (array) $permitted);
        }
        if ($rights[$kind] === 'own') {
            $t->where('t.created_by', $user->id);
        }
        $num_field = $kind === 'purchase' ? 't.ref_no' : 't.invoice_no';
        if ($q !== '') {
            $digits = preg_replace('/\D/', '', $q);
            $words = array_values(array_filter(preg_split('/\s+/u', $ql), fn ($w) => mb_strlen($w) >= 2));
            $t->where(function ($w) use ($q, $digits, $words, $num_field) {
                $w->where($num_field, 'like', '%' . $q . '%');
                if (strlen($digits) >= 4) {
                    $w->orWhere('c.mobile', 'like', '%' . $digits . '%')->orWhere('c.alternate_number', 'like', '%' . $digits . '%');
                }
                if ($words) {
                    $w->orWhere(function ($n) use ($words) {
                        foreach (array_slice($words, 0, 4) as $word) {
                            $n->where(function ($o) use ($word) {
                                $o->where('c.name', 'like', '%' . $word . '%')->orWhere('c.supplier_business_name', 'like', '%' . $word . '%');
                            });
                        }
                    });
                }
            });
        }
        $rows = $t->orderByDesc('t.transaction_date')->orderByDesc('t.id')->limit($q === '' ? $limit : 200)
            ->get(['t.id', 't.type', 't.status', 't.sub_type', 't.is_suspend', 't.invoice_no', 't.ref_no', 't.transaction_date', 't.final_total',
                't.payment_status', 't.location_id', 't.is_direct_sale', 't.document', 't.shipping_status', 't.return_parent_id',
                'c.name as cname', 'c.supplier_business_name as cbiz', 'c.mobile', 'c.is_default']);
        // the same number first, then numbers that start with it, then the rest (each newest first)
        if ($q !== '') {
            $rank = function ($r) use ($ql, $kind) {
                $n = mb_strtolower((string) ($kind === 'purchase' ? ($r->ref_no ?: $r->invoice_no) : $r->invoice_no));
                if (self::sameNumber($n, $ql)) {
                    return 0;
                }
                if ($n !== '' && str_starts_with($n, $ql)) {
                    return 1;
                }

                return 2;
            };
            $rows = $rows->map(fn ($r) => [$rank($r), $r])->sortBy(fn ($x) => $x[0], SORT_REGULAR, false)->values()
                ->map(fn ($x) => $x[1])->take($limit);
        }
        if ($rows->isEmpty()) {
            return [];
        }
        $ids = $rows->pluck('id')->all();
        $paid = DB::table('transaction_payments')->whereIn('transaction_id', $ids)->whereNull('parent_id')
            ->groupBy('transaction_id')->selectRaw('transaction_id, SUM(IF(is_return = 1, -amount, amount)) as p')->pluck('p', 'transaction_id');
        $locs = DB::table('business_locations')->where('business_id', $business_id)->pluck('name', 'id');
        $is_admin = false;
        try {
            $is_admin = (new BusinessUtil())->is_admin($user, $business_id);
        } catch (\Throwable $e) {
            $is_admin = false;
        }
        $multi = count($locs) > 1;
        $out = [];
        foreach ($rows as $r) {
            $p = (float) ($paid[$r->id] ?? 0);
            $state = 'final';
            if ($r->type === 'sell' && $r->status === 'draft') {
                $state = in_array($r->sub_type, ['quotation', 'proforma']) ? $r->sub_type : 'draft';
            } elseif ($r->is_suspend) {
                $state = 'parked';
            } elseif ($r->type === 'purchase' && $r->status !== 'received') {
                $state = $r->status;
            }
            $contact = trim((string) $r->cbiz) !== '' ? $r->cbiz . ' (' . $r->cname . ')' : (string) $r->cname;
            $out[] = [
                'id' => (int) $r->id, 'kind' => $r->type,
                'number' => $r->type === 'purchase' ? ($r->ref_no ?: $r->invoice_no) : $r->invoice_no,
                'date' => Carbon::parse($r->transaction_date)->format('Y-m-d H:i'),
                'contact' => $contact, 'walk_in' => (bool) $r->is_default, 'phone' => $r->is_default ? null : $r->mobile,
                'location' => $multi ? ($locs[$r->location_id] ?? null) : null,
                'total' => round((float) $r->final_total, 2), 'paid' => round($p, 2), 'due' => round(max(0, (float) $r->final_total - $p), 2),
                'payment_status' => $r->payment_status, 'state' => $state,
                // a return opens through its sale (SellReturnController::show takes the sale's id)
                'open' => $r->type === 'sell_return' ? url('sell-return/' . $r->return_parent_id) : url(['sell' => 'sells/', 'purchase' => 'purchases/'][$r->type] . $r->id),
                'actions' => self::actions($r, $is_admin),
            ];
        }

        return $out;
    }

    /**
     * The list's own "Actions" menu for a row (App\Utils\ListActions), for the finder: the purchase and return
     * deletes go through the finder's own handler (their list pages' scripts are not on every page) and "Update
     * status" (a form that lives on the purchases page) is left to that page.
     */
    public static function actions($r, $is_admin = false)
    {
        try {
            if ($r->type === 'sell') {
                $html = ListActions::sell($r, false, $is_admin, null);
            } elseif ($r->type === 'purchase') {
                $html = ListActions::purchase($r);
                $html = preg_replace('#<li><a href="\#" data-purchase_id="[^"]*"\s*data-status="[^"]*" class="update_status">.*?</a></li>#s', '', $html);
                $html = str_replace('class="delete-purchase"', 'class="pi-fi-delete"', $html);
            } elseif ($r->type === 'sell_return') {
                $r->parent_sale_id = $r->return_parent_id;
                $html = str_replace('class="delete_sell_return"', 'class="pi-fi-delete"', ListActions::sellReturn($r));
            } else {
                return '';
            }

            return $html;
        } catch (\Throwable $e) {
            \Log::warning('Find an invoice: actions failed', ['id' => $r->id, 'error' => $e->getMessage()]);

            return '';
        }
    }
}
