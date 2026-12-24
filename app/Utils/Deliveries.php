<?php

namespace App\Utils;

use App\Transaction;
use Carbon\Carbon;

/**
 * PosInnova: delivering the customer's goods (furniture, appliances…): the day it is planned for
 * (transactions.delivery_date), and the customer told on WhatsApp when it is planned, on its way and
 * delivered, with what is left to pay (sent through App\Utils\CustomerWhatsApp, kind 'delivery').
 */
class Deliveries
{
    /** The statuses the customer hears about. */
    const TOLD = ['ordered', 'packed', 'shipped', 'delivered'];

    /** Not at the customer's yet. */
    const OPEN = ['ordered', 'packed', 'shipped'];

    /** Does this person see every delivery of their branches (true), only their own (false), or none (null)? */
    public static function sees($user): ?bool
    {
        if (! $user) {
            return null;
        }
        if ($user->can('access_shipping') || $user->hasRole('Admin#'.$user->business_id)) {
            return true;
        }

        return $user->hasAnyPermission(['access_own_shipping', 'access_commission_agent_shipping']) ? false : null;
    }

    /** May this person change this delivery? Someone who sees only their own: given to them, or sold by them. */
    public static function mine($user, Transaction $t): bool
    {
        return (bool) self::sees($user) || in_array((int) $user->id, [(int) $t->delivery_person, (int) $t->created_by, (int) $t->commission_agent], true);
    }

    /**
     * What is left to deliver, for the home page: late ones first, then by day, those with no day last.
     *
     * @return array{total: int, late: int, rows: array}
     */
    public static function toDo($user, int $bid, int $limit = 6): array
    {
        $all = self::sees($user);
        if ($all === null) {
            return ['total' => 0, 'late' => 0, 'rows' => []];
        }
        $q = Transaction::where('transactions.business_id', $bid)->where('transactions.type', 'sell')->where('transactions.status', 'final')
            ->whereIn('transactions.shipping_status', self::OPEN)->where('transactions.transaction_date', '>=', now()->subDays(180))
            // older than two months: delivered long ago and never marked, not something to do today
            ->where(fn ($w) => $w->where('transactions.delivery_date', '>=', today()->subDays(60))
                ->orWhere(fn ($n) => $n->whereNull('transactions.delivery_date')->where('transactions.transaction_date', '>=', today()->subDays(60))));
        if ($all) {
            $places = $user->permitted_locations($bid);
            $places === 'all' ?: $q->whereIn('transactions.location_id', (array) $places);
        } else {
            $q->where(fn ($w) => $w->where('transactions.delivery_person', $user->id)->orWhere('transactions.created_by', $user->id)->orWhere('transactions.commission_agent', $user->id));
        }
        $today = today();
        $total = (clone $q)->count();
        if (! $total) {
            return ['total' => 0, 'late' => 0, 'rows' => []];
        }
        $late = (clone $q)->whereNotNull('transactions.delivery_date')->where('transactions.delivery_date', '<', $today)->count();
        $list = $q->with(['contact:id,name,supplier_business_name,mobile,is_default', 'delivery_person_user:id,surname,first_name,last_name', 'sell_lines' => fn ($l) => $l->whereNull('parent_sell_line_id'), 'sell_lines.product:id,name,enable_stock', 'sell_lines.variations:id,name'])
            ->orderByRaw('transactions.delivery_date IS NULL')->orderBy('transactions.delivery_date')->orderBy('transactions.id')->limit($limit)->get();
        $paid = \Illuminate\Support\Facades\DB::table('transaction_payments')->whereIn('transaction_id', $list->pluck('id'))->groupBy('transaction_id')
            ->selectRaw('transaction_id, SUM(IF(is_return = 1, -amount, amount)) p')->pluck('p', 'transaction_id');
        $rows = [];
        foreach ($list as $t) {
            $goods = [];
            foreach ($t->sell_lines as $l) {
                if ($l->product && ! $l->product->enable_stock && $t->sell_lines->count() > 1) {
                    continue; // the delivery or the assembly itself, sold as a service
                }
                $v = optional($l->variations)->name;
                $goods[] = rtrim(rtrim(number_format((float) $l->quantity, 2, '.', ''), '0'), '.').' × '.trim(optional($l->product)->name.($v && $v !== 'DUMMY' ? ' '.$v : ''));
            }
            $d = $t->delivery_date ? Carbon::parse($t->delivery_date) : null;
            $rows[] = ['id' => $t->id, 'no' => $t->invoice_no, 'status' => $t->shipping_status, 'customer' => trim((string) (optional($t->contact)->supplier_business_name ?: optional($t->contact)->name)),
                'phone' => optional($t->contact)->is_default ? '' : preg_replace('/[^0-9+]/', '', (string) optional($t->contact)->mobile), 'address' => trim((string) $t->shipping_address), 'date' => $d,
                'late' => $d ? max(0, (int) $d->copy()->startOfDay()->diffInDays($today, false)) : 0, 'goods' => $goods, 'due' => max(0, round((float) $t->final_total - (float) ($paid[$t->id] ?? 0), 2)),
                'by' => (int) $t->delivery_person === (int) $user->id ? '' : trim((string) optional($t->delivery_person_user)->user_full_name)];
        }

        return ['total' => $total, 'late' => $late, 'rows' => $rows];
    }

    /** "Today, 14:00", "Tomorrow", "Saturday 27/12". */
    public static function day(?Carbon $d): string
    {
        if (! $d) {
            return __('delivery.no_day');
        }
        $s = $d->isToday() ? __('delivery.today') : ($d->isTomorrow() ? __('delivery.tomorrow') : ucfirst($d->copy()->locale(app()->getLocale())->isoFormat('dddd')).' '.$d->format('d/m'));

        return $s.($d->format('H:i') !== '00:00' ? ', '.$d->format('H:i') : '');
    }

    /** '2026-12-27T09:30' / '2026-12-27' / '' → 'Y-m-d H:i:s' or null. */
    public static function parseDate($v)
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        try {
            return Carbon::parse(str_replace('T', ' ', $v))->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** For a datetime-local input. */
    public static function inputValue($v)
    {
        return $v ? Carbon::parse($v)->format('Y-m-d\TH:i') : '';
    }

    /** Should the customer hear about this change (status moved to a told one, or the day changed)? */
    public static function worthTelling(Transaction $after, $before_status, $before_date): bool
    {
        $status = (string) $after->shipping_status;
        $date_changed = (string) ($after->delivery_date ?? '') !== (string) ($before_date ?? '') && ! empty($after->delivery_date);

        return in_array($status, self::TOLD, true) && ($status !== (string) $before_status || $date_changed);
    }

    /** "samedi 27/12/2026 à 09:30" / "Saturday 27/12/2026 at 09:30" (no time when it is midnight). */
    public static function when($d, $lang)
    {
        if (! $d) {
            return '';
        }
        $c = Carbon::parse($d)->locale($lang === 'fr' ? 'fr' : 'en');
        $s = $c->isoFormat('dddd').' '.$c->format('d/m/Y');
        if ($c->format('H:i') !== '00:00') {
            $s .= ' '.__('custwa.d_at', [], $lang).' '.$c->format('H:i');
        }

        return $s;
    }

    /** The message the customer reads. */
    public static function text(Transaction $t, $lang)
    {
        $bid = $t->business_id;
        $L = fn ($k, $r = []) => __('custwa.'.$k, $r, $lang);
        $out = ['*'.(string) \App\Business::where('id', $bid)->value('name').'*', $L('r_hello', ['name' => CustomerWhatsApp::name($t->contact)])];
        $items = [];
        foreach ($t->sell_lines()->with(['product', 'variations'])->whereNull('parent_sell_line_id')->get()->take(6) as $l) {
            $name = trim((string) optional($l->product)->name.(optional($l->variations)->name && optional($l->variations)->name !== 'DUMMY' ? ' '.$l->variations->name : ''));
            $items[] = rtrim(rtrim(number_format((float) $l->quantity, 2, '.', ''), '0'), '.').' × '.$name;
        }
        $out[] = $L('d_order', ['no' => $t->invoice_no]).($items ? ': '.implode(', ', $items) : '');
        $when = self::when($t->delivery_date, $lang);
        $status = (string) $t->shipping_status;
        if ($status === 'delivered') {
            $out[] = $L('d_delivered');
        } elseif ($status === 'shipped') {
            $out[] = $L('d_shipped');
        } elseif ($when !== '') {
            $out[] = $L('d_planned', ['when' => $when]);
        } else {
            $out[] = $L('d_preparing');
        }
        if ($status !== 'delivered' && trim((string) $t->shipping_address) !== '') {
            $out[] = $L('d_address', ['address' => CustomerWhatsApp::clean($t->shipping_address)]);
        }
        $v = CustomerWhatsApp::saleValues($t);
        if ($v['due'] > 0) {
            $out[] = $L($status === 'delivered' ? 'd_left' : 'd_left_before', ['v' => CustomerWhatsApp::money($bid, $v['due'])]);
        }
        $phone = (string) optional($t->location)->mobile;
        if ($status !== 'delivered' && $phone !== '') {
            $out[] = $L('d_call', ['phone' => $phone]);
        }
        $out[] = $L('r_thanks');

        return implode("\n", $out);
    }
}
