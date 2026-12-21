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
