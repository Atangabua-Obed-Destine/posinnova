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

    /**
     * An amount typed in the search: "5000", "5,000", "5 000", "5.000", "5000.50", "5 000 FCFA" -> 5000.0; else null.
     */
    public static function amountOf($q)
    {
        $s = mb_strtolower(trim((string) $q));
        $s = preg_replace('/(fcfa|cfa|xaf|frs?|francs?|f)\.?$/u', '', $s);
        $s = str_replace(["\u{00A0}", "\u{202F}", ' ', "'"], '', trim($s));
        if ($s === '' || ! preg_match('/^[0-9][0-9.,]*$/', $s)) {
            return null;
        }
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $s)) {
            $s = str_replace(',', '', $s);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $s)) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        } elseif (preg_match('/^\d+([.,]\d{1,2})?$/', $s)) {
            $s = str_replace(',', '.', $s);
        } else {
            return null;
        }
        $v = (float) $s;

        return $v > 0 ? $v : null;
    }

    /** A short piece of a note around the first word searched for ("…paid by Mobile Money for the twins…"). */
    protected static function snippet($text, array $words, $len = 90)
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $text)));
        if ($text === '') {
            return null;
        }
        $pos = 0;
        foreach ($words as $w) {
            $p = mb_stripos($text, $w);
            if ($p !== false) {
                $pos = $p;
                break;
            }
        }
        $start = max(0, $pos - 30);
        $out = mb_substr($text, $start, $len);

        return ($start > 0 ? '…' : '') . $out . (mb_strlen($text) > $start + $len ? '…' : '');
    }

    /** The kinds this person may search, as offered in the finder. */
    public static function kinds($user)
    {
        $r = self::rights($user);

        return array_values(array_filter(['sell' => $r['sell'] ? 'sell' : null, 'sell_return' => $r['sell_return'] ? 'sell_return' : null,
            'purchase' => $r['purchase'] ? 'purchase' : null]));
    }

    /**
     * Search. $kind: sell | sell_return | purchase. $q: an invoice number, the customer's / supplier's name or phone,
     * an amount (the total, or a payment made on it) or words of its sell note / staff note ('' = the latest ones).
     * Returns up to $limit rows: id, kind, number, date, contact, phone, location, total, paid, due, state, open (url),
     * match (number|amount|payment|note|contact) and, when found by its note or a payment, why (the note, the payment).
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
        $amount = null;
        $words = [];
        if ($q !== '') {
            $digits = preg_replace('/\D/', '', $q);
            $words = array_values(array_filter(preg_split('/\s+/u', $ql), fn ($w) => mb_strlen($w) >= 2));
            $amount = self::amountOf($q);
            // an amount with words ("5000 mbah", "mbah 5,000 twins"): that amount AND those words (name or note)
            $mix_amount = null;
            $mix_words = [];
            if ($amount === null && count($words) > 1) {
                foreach ($words as $wd) {
                    $a = preg_match('/[0-9]/', $wd) ? self::amountOf($wd) : null;
                    if ($a !== null && $mix_amount === null) {
                        $mix_amount = $a;
                    } elseif (! in_array($wd, ['fcfa', 'cfa', 'xaf', 'frs', 'fr', 'f'], true)) {
                        $mix_words[] = $wd;
                    }
                }
                if ($mix_amount === null || ! $mix_words) {
                    $mix_amount = null;
                }
            }
            $t->where(function ($w) use ($q, $digits, $words, $num_field, $amount, $mix_amount, $mix_words) {
                if ($mix_amount !== null) {
                    $w->orWhere(function ($m) use ($mix_amount, $mix_words) {
                        $m->where(function ($a) use ($mix_amount) {
                            $a->whereBetween('t.final_total', [$mix_amount - 0.005, $mix_amount + 0.005])
                                ->orWhereExists(function ($p) use ($mix_amount) {
                                    $p->select(DB::raw(1))->from('transaction_payments as tp')->whereColumn('tp.transaction_id', 't.id')
                                        ->whereNull('tp.parent_id')->whereBetween('tp.amount', [$mix_amount - 0.005, $mix_amount + 0.005]);
                                });
                        });
                        foreach (array_slice($mix_words, 0, 4) as $word) {
                            $m->where(function ($o) use ($word) {
                                $o->where('c.name', 'like', '%' . $word . '%')->orWhere('c.supplier_business_name', 'like', '%' . $word . '%')
                                    ->orWhereRaw("CONCAT_WS(' ', t.additional_notes, t.staff_note) LIKE ?", ['%' . $word . '%']);
                            });
                        }
                    });
                }
                $w->orWhere($num_field, 'like', '%' . $q . '%');
                if (strlen($digits) >= 4 && preg_match('/^[\d\s+\-]+$/', $q)) {
                    $w->orWhere('c.mobile', 'like', '%' . $digits . '%')->orWhere('c.alternate_number', 'like', '%' . $digits . '%');
                }
                // the amount: the invoice's total, or a payment made on it
                if ($amount !== null) {
                    $w->orWhereBetween('t.final_total', [$amount - 0.005, $amount + 0.005])
                        ->orWhereExists(function ($p) use ($amount) {
                            $p->select(DB::raw(1))->from('transaction_payments as tp')->whereColumn('tp.transaction_id', 't.id')
                                ->whereNull('tp.parent_id')->whereBetween('tp.amount', [$amount - 0.005, $amount + 0.005]);
                        });
                }
                if ($words) {
                    $ws = array_slice($words, 0, 4);
                    // the customer's / supplier's name: every word
                    $w->orWhere(function ($n) use ($ws) {
                        foreach ($ws as $word) {
                            $n->where(function ($o) use ($word) {
                                $o->where('c.name', 'like', '%' . $word . '%')->orWhere('c.supplier_business_name', 'like', '%' . $word . '%');
                            });
                        }
                    });
                    // the sell note / staff note: every word
                    $w->orWhere(function ($n) use ($ws) {
                        foreach ($ws as $word) {
                            $n->whereRaw("CONCAT_WS(' ', t.additional_notes, t.staff_note) LIKE ?", ['%' . $word . '%']);
                        }
                    });
                }
            });
        }
        $rows = $t->orderByDesc('t.transaction_date')->orderByDesc('t.id')->limit($q === '' ? $limit : 200)
            ->get(['t.id', 't.type', 't.status', 't.sub_type', 't.is_suspend', 't.invoice_no', 't.ref_no', 't.transaction_date', 't.final_total',
                't.payment_status', 't.location_id', 't.is_direct_sale', 't.document', 't.shipping_status', 't.return_parent_id', 't.additional_notes', 't.staff_note',
                'c.name as cname', 'c.supplier_business_name as cbiz', 'c.mobile', 'c.is_default']);
        // the same number first, then the same amount, then numbers that start with it, then the rest (each newest first)
        if ($amount === null && isset($mix_amount) && $mix_amount !== null) {
            $amount = $mix_amount;
            $words = $mix_words;
        }
        if ($q !== '') {
            $rank = function ($r) use ($ql, $kind, $amount) {
                $n = mb_strtolower((string) ($kind === 'purchase' ? ($r->ref_no ?: $r->invoice_no) : $r->invoice_no));
                if (self::sameNumber($n, $ql)) {
                    return 0;
                }
                if ($amount !== null && abs((float) $r->final_total - $amount) < 0.005) {
                    return 1;
                }
                if ($n !== '' && str_starts_with($n, $ql)) {
                    return 2;
                }

                return 3;
            };
            $rows = $rows->map(fn ($r) => [$rank($r), $r])->sortBy(fn ($x) => $x[0], SORT_REGULAR, false)->values()
                ->map(fn ($x) => $x[1])->take($limit);
        }
        if ($rows->isEmpty()) {
            return [];
        }
        $ids = $rows->pluck('id')->all();
        // which payment matched the amount (to say "a payment of 3,000 on 12/07")
        $pay_hit = [];
        if ($amount !== null) {
            foreach (DB::table('transaction_payments')->whereIn('transaction_id', $ids)->whereNull('parent_id')
                ->whereBetween('amount', [$amount - 0.005, $amount + 0.005])->orderBy('paid_on')->get(['transaction_id', 'amount', 'paid_on']) as $p) {
                $pay_hit[$p->transaction_id] = $pay_hit[$p->transaction_id] ?? $p;
            }
        }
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
            ] + self::why($r, $q, $ql, $amount, $words, $pay_hit[$r->id] ?? null);
        }

        return $out;
    }

    /** Why a row came up: match = number | amount | payment | contact | note, and the note / payment when it is that. */
    protected static function why($r, $q, $ql, $amount, array $words, $pay)
    {
        if ($q === '') {
            return [];
        }
        $n = mb_strtolower((string) ($r->type === 'purchase' ? ($r->ref_no ?: $r->invoice_no) : $r->invoice_no));
        if ($n !== '' && ($n === $ql || self::sameNumber($n, $ql) || str_contains($n, $ql))) {
            return ['match' => 'number', 'exact' => $n === $ql || self::sameNumber($n, $ql)];
        }
        if ($amount !== null && abs((float) $r->final_total - $amount) < 0.005) {
            return ['match' => 'amount'];
        }
        if ($pay) {
            return ['match' => 'payment', 'why' => ['amount' => round((float) $pay->amount, 2), 'date' => Carbon::parse($pay->paid_on)->format('Y-m-d')]];
        }
        $hay = mb_strtolower(trim($r->cname . ' ' . $r->cbiz));
        if ($words && ! array_filter($words, fn ($w) => ! str_contains($hay, $w))) {
            return ['match' => 'contact'];
        }
        $note = trim(implode(' · ', array_filter([(string) $r->additional_notes, (string) $r->staff_note], fn ($x) => trim(strip_tags($x)) !== '')));
        if ($words && $note !== '' && ! array_filter($words, fn ($w) => mb_stripos($note, $w) === false)) {
            return ['match' => 'note', 'why' => self::snippet($note, $words)];
        }

        return ['match' => 'contact'];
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
