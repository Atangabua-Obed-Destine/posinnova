<?php

namespace App\Utils;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: the detail behind each line of Reports > Activity log.
 *
 * A document (sale, purchase, expense, transfer, return, adjustment...) is photographed before it is changed
 * (remember(), also called by Transaction::replicate(), which the edit screens use to keep their "before") and
 * again when its line is written (enrich(), called by Util::activityLog). The line then keeps:
 *   doc       what the document was: number, date, contact, location, amounts, who recorded it, its items
 *   changes   [{f, from, to}]        fields that changed
 *   items     [{op, name, from, to}] items added, removed, or whose quantity or price changed
 *   payments  [{op, from, to}]       payments added, removed or changed
 *   flags     what an auditor looks for (total lowered, someone else's document, days later, backdated)
 *   level     3 to check, 2 a change worth knowing, 1 daily routine
 *   ctx       address, device and screen it was done from (every line, AppServiceProvider)
 * Words are not stored, only facts: App\Utils\AuditReader writes them in the reader's language.
 * Nothing here may stop the action being recorded.
 */
class AuditTrail
{
    const MAX_ITEMS = 100;

    const DONE = ['final', 'received', 'completed'];

    /** Fields that change by themselves, or say nothing to an auditor. */
    const SKIP = ['id', 'business_id', 'updated_at', 'created_at', 'deleted_at', 'balance', 'total_rp', 'total_rp_used', 'total_rp_expired',
        'remember_token', 'available_at', 'paused_at', 'invoice_count', 'created_by', 'transfer_transaction_id', ];

    /** Said to have changed, never shown. */
    const SECRET = ['password', 'service_staff_pin', 'bank_details'];

    protected static $before = [];

    protected static $fields = [];

    // ------------------------------------------------------------------ before a change

    /** Keep a document as it is now, before it is changed. The first photograph of a change is the one kept. */
    public static function remember($t): void
    {
        try {
            $id = $t instanceof Model ? (int) $t->getKey() : (int) $t;
            if (! $id || (isset(self::$before[$id]) && self::$before[$id]['at'] > microtime(true) - 60)) {
                return;
            }
            $s = self::snapshot($id);
            if ($s) {
                self::$before[$id] = ['at' => microtime(true), 's' => $s];
            }
        } catch (\Throwable $e) {
            self::warn('remember', $e);
        }
    }

    /** A contact or a user was saved (App\Observers\AuditFieldsObserver): its changed fields, until its line is written. */
    public static function noteFields(Model $m): void
    {
        $k = get_class($m) . ':' . $m->getKey();
        foreach (self::fieldChanges($m) as $c) {
            // saved twice in one action: from the first value to the last
            if (isset(self::$fields[$k][$c['f']])) {
                $c['from'] = self::$fields[$k][$c['f']]['from'];
            }
            self::$fields[$k][$c['f']] = $c;
        }
    }

    /** What a model just saved changed, in its "updated" event: [{f, from, to}] */
    public static function fieldChanges(Model $m): array
    {
        $out = [];
        foreach (array_keys($m->getChanges()) as $f) {
            if (in_array($f, self::SKIP, true)) {
                continue;
            }
            $from = $m->getRawOriginal($f);
            $to = $m->getAttributes()[$f] ?? null;
            if (self::same($from, $to)) {
                continue;
            }
            $own = $f === 'contact_id' && $m instanceof \App\Contact;   // a contact's own number, not another contact
            $out[] = in_array($f, self::SECRET, true)
                ? ['f' => $f, 'secret' => 1, 'from' => null, 'to' => null]
                : ($own ? ['f' => $f, 'from' => $from, 'to' => $to] : ['f' => $f, 'from' => self::readable($f, $from), 'to' => self::readable($f, $to)]);
        }

        return $out;
    }

    // ------------------------------------------------------------------ when the line is written

    public static function enrich($on, $action, array $props): array
    {
        $action = (string) $action;
        try {
            if ($on instanceof \App\Transaction) {
                $props = self::transaction($on, $action, $props);
            } elseif ($on instanceof \App\TransactionPayment) {
                $props = self::payment($on, $props);
            } elseif ($on instanceof Model) {
                $k = get_class($on) . ':' . $on->getKey();
                if (! empty(self::$fields[$k])) {
                    $props['changes'] = array_merge(array_values(self::$fields[$k]), $props['changes'] ?? []);
                }
                unset(self::$fields[$k]);
                if ($on instanceof \App\Contact) {
                    $props['doc'] = array_filter(['type' => $on->type, 'no' => $on->contact_id, 'contact' => $on->supplier_business_name ?: $on->name, 'mobile' => $on->mobile]);
                    $props['level'] = $props['level'] ?? ($action === 'contact_deleted' ? 3 : ($action === 'added' ? 1 : 2));
                } elseif ($on instanceof \App\User && ! in_array($action, ['login', 'logout', 'login_failed'], true)) {
                    $props['doc'] = array_filter(['type' => 'user', 'no' => $on->username, 'contact' => trim($on->first_name . ' ' . $on->last_name)]);
                    $props['level'] = $props['level'] ?? ($action === 'deleted' ? 3 : 2);
                }
            }
        } catch (\Throwable $e) {
            self::warn('enrich ' . $action, $e);
        }

        return self::fit($props);
    }

    protected static function payment($p, array $props): array
    {
        $doc = $p->transaction_id ? DB::table('transactions')->where('id', $p->transaction_id)->first(['id', 'type', 'invoice_no', 'ref_no', 'contact_id', 'location_id']) : null;
        $contact = $doc->contact_id ?? $p->payment_for;
        $props['doc'] = array_filter(['type' => 'payment', 'no' => $p->payment_ref_no, 'of' => $doc ? ($doc->invoice_no ?: $doc->ref_no) : null, 'of_id' => $doc->id ?? null,
            'of_type' => $doc->type ?? null, 'contact' => self::contactName($contact), 'contact_id' => $contact, 'location' => self::name('business_locations', $doc->location_id ?? null),
            'total' => (float) $p->amount, 'method' => $p->method, 'paid_on' => substr((string) $p->paid_on, 0, 16), 'note' => self::cut($p->note),
            'by' => self::userName($p->created_by), 'by_id' => $p->created_by, 'recorded' => substr((string) $p->created_at, 0, 16), ], fn ($v) => $v !== null && $v !== '');
        $flags = [];
        if (auth()->id() && ! empty($p->created_by) && (int) $p->created_by !== (int) auth()->id()) {
            $flags[] = ['others', $props['doc']['by'] ?? ''];
        }
        self::late($props['doc'], $flags);
        if ($flags) {
            $props['flags'] = $flags;
        }
        $props['level'] = $props['level'] ?? 3;

        return $props;
    }

    protected static function transaction($t, string $action, array $props): array
    {
        $id = (int) $t->getKey();
        $was = self::$before[$id]['s'] ?? null;
        unset(self::$before[$id]);
        $now = self::snapshot($id);
        $deleted = str_contains($action, 'deleted');
        if (! $now || ($deleted && $was && empty($now['items']))) {
            $now = $was ?: self::fromModel($t);   // gone already when its line is written
        }
        $flags = [];
        $me = auth()->id();
        $others = $me && ! empty($now['by_id']) && (int) $now['by_id'] !== (int) $me;

        if ($deleted) {
            $level = in_array($now['status'] ?? '', ['draft', 'pending', 'ordered'], true) ? 2 : 3;
            if ($others) {
                $flags[] = ['others', $now['by'] ?? ''];
            }
            self::late($now, $flags);
        } elseif ($action === 'added') {
            $level = in_array($now['type'] ?? '', ['stock_adjustment', 'sell_return', 'purchase_return'], true) ? 2 : 1;
            $days = self::days($now['date'] ?? null, now());
            if ($days >= 2) {
                $flags[] = ['backdated', $days];   // dated well before the day it was recorded
                $level = 2;
            }
        } elseif ($was) {
            $fields = self::diff($was, $now);
            [$items, $less] = self::diffItems($was['items'] ?? [], $now['items'] ?? []);
            [$pays, $touched] = self::diffPayments($was['payments'] ?? [], $now['payments'] ?? []);
            $props['changes'] = array_merge($props['changes'] ?? [], $fields);
            $props['items'] = $items;
            $props['payments'] = array_merge($pays, $props['payments'] ?? []);
            $done = in_array($was['status'] ?? '', self::DONE, true);
            $nothing = ! $props['changes'] && ! $items && ! $props['payments'];
            if ($nothing && $action === 'edited') {
                $flags[] = ['same', null];         // saved again as it was
            }
            if ($action === 'payment_edited') {
                $level = $touched ? 3 : 1;
            } elseif (! $done || $nothing) {
                $level = 1;                        // a draft worked on or completed
            } else {
                $drop = round((float) ($was['total'] ?? 0) - (float) ($now['total'] ?? 0), 2);
                $undone = ($was['status'] ?? '') !== ($now['status'] ?? '') && ! in_array($now['status'] ?? '', self::DONE, true);
                if ($undone) {
                    $flags[] = ['undone', null];
                }
                if ($drop > 0.004) {
                    $flags[] = ['lowered', $drop];
                }
                if ($less) {
                    $flags[] = ['less', $less];
                }
                if ($others) {
                    $flags[] = ['others', $now['by'] ?? ''];
                }
                self::late($now, $flags);
                $level = $drop > 0.004 || $less || $touched || $undone ? 3 : 2;
            }
            if ($done) {
                $props['was_done'] = 1;
            }
        } else {
            $level = in_array($action, ['payment_edited', 'email_notification_sent', 'sms_notification_sent', 'payment_reminder'], true) ? 1 : 2;
        }

        if (! $deleted) {
            unset($now['payments']);   // what changed on them is said apart
        }
        if ($action === 'payment_edited' || str_contains($action, 'notification') || $action === 'payment_reminder') {
            unset($now['items']);
        }
        $props['doc'] = $now;
        if ($flags) {
            $props['flags'] = $flags;
        }
        $props['level'] = $props['level'] ?? $level;
        foreach (['changes', 'items', 'payments'] as $k) {
            if (empty($props[$k])) {
                unset($props[$k]);
            }
        }

        return $props;
    }

    /** Changed or deleted days after it was recorded. */
    protected static function late(array $doc, array &$flags): void
    {
        $d = self::days($doc['recorded'] ?? null, now());
        if ($d >= 1) {
            $flags[] = ['late', $d];
        }
    }

    protected static function days($from, $to): int
    {
        try {
            return $from ? (int) \Carbon\Carbon::parse($from)->startOfDay()->diffInDays(\Carbon\Carbon::parse($to)->startOfDay(), false) : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    // ------------------------------------------------------------------ photographs

    /** A document as the database has it now; null when it is not there. */
    public static function snapshot(int $id): ?array
    {
        $t = DB::table('transactions')->where('id', $id)->first();
        if (! $t) {
            return null;
        }
        $s = self::head($t);
        $items = self::items($t);
        $s['items_n'] = count($items);
        $s['items'] = array_slice($items, 0, self::MAX_ITEMS);
        $s['payments'] = DB::table('transaction_payments as p')->leftJoin('accounts as a', 'a.id', '=', 'p.account_id')->where('p.transaction_id', $id)->orderBy('p.id')->limit(self::MAX_ITEMS)
            ->get(['p.id', 'p.payment_ref_no', 'p.amount', 'p.method', 'p.paid_on', 'p.is_return', 'p.note', 'p.transaction_no', 'a.name as account'])
            ->map(fn ($p) => array_filter(['id' => (int) $p->id, 'ref' => $p->payment_ref_no, 'amount' => ($p->is_return ? -1 : 1) * (float) $p->amount, 'method' => $p->method,
                'on' => substr((string) $p->paid_on, 0, 16), 'note' => self::cut($p->note), 'no' => $p->transaction_no, 'account' => $p->account, ], fn ($v) => $v !== null && $v !== ''))->all();

        return array_filter($s, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    protected static function fromModel($t): array
    {
        return array_filter(self::head((object) $t->getAttributes()), fn ($v) => $v !== null && $v !== '');
    }

    protected static function head($t): array
    {
        return [
            'id' => $t->id ?? null, 'type' => $t->type ?? null, 'origin' => $t->origin ?? null, 'no' => ($t->invoice_no ?? null) ?: ($t->ref_no ?? null),
            'date' => substr((string) ($t->transaction_date ?? ''), 0, 16), 'status' => $t->status ?? null, 'sub_status' => $t->sub_status ?? null,
            'contact' => self::contactName($t->contact_id ?? null), 'contact_id' => $t->contact_id ?? null, 'location' => self::name('business_locations', $t->location_id ?? null),
            'total' => (float) ($t->final_total ?? 0), 'discount' => self::discount($t->discount_amount ?? 0, $t->discount_type ?? ''),
            'tax' => (float) ($t->tax_amount ?? 0) ?: null, 'shipping' => (float) ($t->shipping_charges ?? 0) ?: null, 'shipping_status' => $t->shipping_status ?? null,
            'category' => self::name('expense_categories', $t->expense_category_id ?? null), 'for' => self::userName($t->expense_for ?? null),
            'note' => self::cut($t->additional_notes ?? null), 'staff_note' => self::cut($t->staff_note ?? null),
            'by' => self::userName($t->created_by ?? null), 'by_id' => $t->created_by ?? null, 'recorded' => substr((string) ($t->created_at ?? ''), 0, 16),
        ];
    }

    protected static function items($t): array
    {
        $cols = ['l.id', 'l.variation_id', 'p.name as product', 'v.name as variation', 'v.sub_sku', 'u.short_name as unit'];
        $q = fn ($table, $tid) => DB::table($table . ' as l')->leftJoin('products as p', 'p.id', '=', 'l.product_id')->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')->where('l.transaction_id', $tid)->orderBy('l.id')->limit(1000);
        if (in_array($t->type, ['sell', 'sales_order', 'sell_transfer'], true)) {
            $rows = $q('transaction_sell_lines', $t->id)->whereNull('l.parent_sell_line_id')->get(array_merge($cols, ['l.quantity', 'l.unit_price_inc_tax as price',
                'l.quantity_returned as returned', 'l.line_discount_amount as disc', 'l.line_discount_type as disc_type', 'l.sell_line_note as note', ]));
        } elseif (in_array($t->type, ['purchase', 'purchase_order', 'opening_stock', 'purchase_transfer', 'purchase_return'], true)) {
            $rows = $q('purchase_lines', $t->id)->get(array_merge($cols, ['l.quantity', 'l.purchase_price_inc_tax as price', 'l.quantity_returned as returned', 'l.lot_number as lot', 'l.exp_date as exp']));
        } elseif ($t->type === 'stock_adjustment') {
            $rows = $q('stock_adjustment_lines', $t->id)->get(array_merge($cols, ['l.quantity', 'l.unit_price as price']));
        } elseif ($t->type === 'sell_return' && $t->return_parent_id) {
            // what was brought back is kept on the lines of the sale
            $rows = $q('transaction_sell_lines', $t->return_parent_id)->where('l.quantity_returned', '>', 0)->get(array_merge($cols, ['l.quantity_returned as quantity', 'l.unit_price_inc_tax as price']));
        } else {
            return [];
        }

        return $rows->map(function ($l) {
            $v = trim((string) $l->variation);

            return array_filter([
                'id' => (int) $l->id, 'v' => (int) $l->variation_id,
                'name' => trim($l->product . ($v !== '' && strtoupper($v) !== 'DUMMY' ? ' - ' . $v : '')), 'sku' => $l->sub_sku, 'unit' => $l->unit,
                'qty' => (float) $l->quantity, 'price' => round((float) $l->price, 4), 'returned' => (float) ($l->returned ?? 0) ?: null,
                'disc' => self::discount($l->disc ?? 0, $l->disc_type ?? ''), 'lot' => $l->lot ?? null, 'exp' => $l->exp ?? null, 'note' => self::cut($l->note ?? null, 80),
            ], fn ($x) => $x !== null && $x !== '');
        })->all();
    }

    // ------------------------------------------------------------------ comparing

    protected static function diff(array $a, array $b): array
    {
        $out = [];
        foreach (['no', 'date', 'status', 'sub_status', 'contact', 'location', 'total', 'discount', 'tax', 'shipping', 'shipping_status', 'category', 'for', 'note', 'staff_note'] as $f) {
            if (! self::same($a[$f] ?? null, $b[$f] ?? null)) {
                $out[] = ['f' => $f, 'from' => $a[$f] ?? null, 'to' => $b[$f] ?? null];
            }
        }

        return $out;
    }

    /** @return array the differences, and how many took something away (removed, fewer, cheaper) */
    protected static function diffItems(array $a, array $b): array
    {
        $out = [];
        $less = 0;
        $old = collect($a)->keyBy('id')->all();
        $new = collect($b)->keyBy('id')->all();
        $pairs = [];
        foreach ($new as $id => $n) {
            if (isset($old[$id])) {
                $pairs[] = [$old[$id], $n];
                unset($old[$id], $new[$id]);
            }
        }
        // a line written again under another number is the same product, not one removed and one added
        foreach ($new as $id => $n) {
            foreach ($old as $oid => $o) {
                if (($o['v'] ?? 0) === ($n['v'] ?? -1)) {
                    $pairs[] = [$o, $n];
                    unset($old[$oid], $new[$id]);
                    break;
                }
            }
        }
        $pick = fn ($i) => array_intersect_key($i, array_flip(['qty', 'price', 'disc', 'unit', 'lot', 'exp', 'note', 'returned', 'sku']));
        foreach ($old as $o) {
            $out[] = ['op' => 'removed', 'name' => $o['name'] ?? '', 'from' => $pick($o)];
            $less++;
        }
        foreach ($pairs as [$o, $n]) {
            $x = $pick($o);
            $y = $pick($n);
            $diff = array_values(array_filter(array_keys($x + $y), fn ($f) => ! self::same($x[$f] ?? null, $y[$f] ?? null)));
            if ($diff) {
                $out[] = ['op' => 'changed', 'name' => $n['name'] ?? '', 'from' => $x, 'to' => $y, 'f' => $diff];
                if ((float) ($n['qty'] ?? 0) < (float) ($o['qty'] ?? 0) - 0.0001 || (float) ($n['price'] ?? 0) < (float) ($o['price'] ?? 0) - 0.004) {
                    $less++;
                }
            }
        }
        foreach ($new as $n) {
            $out[] = ['op' => 'added', 'name' => $n['name'] ?? '', 'to' => $pick($n)];
        }

        return [array_slice($out, 0, self::MAX_ITEMS), $less];
    }

    /** @return array the differences, and whether a payment already there was changed or removed */
    protected static function diffPayments(array $a, array $b): array
    {
        $out = [];
        $touched = false;
        $old = collect($a)->keyBy('id')->all();
        $new = collect($b)->keyBy('id')->all();
        foreach ($old as $id => $o) {
            if (! isset($new[$id])) {
                $out[] = ['op' => 'removed', 'from' => $o];
                $touched = true;
                continue;
            }
            $diff = array_filter(['amount', 'method', 'on', 'account', 'no', 'note'], fn ($f) => ! self::same($o[$f] ?? null, $new[$id][$f] ?? null));
            if ($diff) {
                $out[] = ['op' => 'changed', 'from' => $o, 'to' => $new[$id]];
                $touched = $touched || array_intersect($diff, ['amount', 'method', 'on', 'account']);
            }
        }
        foreach ($new as $id => $n) {
            if (! isset($old[$id]) && abs((float) ($n['amount'] ?? 0)) > 0.004) {
                $out[] = ['op' => 'added', 'to' => $n];
            }
        }

        return [array_slice($out, 0, self::MAX_ITEMS), $touched];
    }

    protected static function same($a, $b): bool
    {
        $empty = fn ($v) => $v === null || $v === '' || $v === [] || $v === '[]' || (is_numeric($v) && (float) $v == 0);
        if ($empty($a) && $empty($b)) {
            return true;
        }
        // phone numbers and codes are text: "0677" is not "677"
        if (is_numeric($a) && is_numeric($b) && ! preg_match('/^0\d/', (string) $a) && ! preg_match('/^0\d/', (string) $b)) {
            return abs((float) $a - (float) $b) < 0.00005;
        }

        return (is_scalar($a) || $a === null) && (is_scalar($b) || $b === null) ? trim((string) $a) === trim((string) $b) : json_encode($a) === json_encode($b);
    }

    // ------------------------------------------------------------------ small things

    protected static function discount($amount, $type): ?string
    {
        $n = (float) $amount;

        return $n > 0 ? rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') . ($type === 'percentage' ? '%' : '') : null;
    }

    /** A field's value as a person reads it: names instead of numbers. */
    protected static function readable(string $f, $v)
    {
        if ($v === null || $v === '') {
            return null;
        }
        $tables = ['customer_group_id' => 'customer_groups', 'location_id' => 'business_locations', 'invoice_layout_id' => 'invoice_layouts', 'sale_invoice_layout_id' => 'invoice_layouts',
            'invoice_scheme_id' => 'invoice_schemes', 'sale_invoice_scheme_id' => 'invoice_schemes', 'selling_price_group_id' => 'selling_price_groups', 'category_id' => 'categories',
            'brand_id' => 'brands', 'account_id' => 'accounts', 'ward_id' => 'wards', 'from_ward_id' => 'wards', 'to_ward_id' => 'wards', 'insurer_id' => 'clinic_insurers',
            'package_id' => 'clinic_packages', 'partner_facility_id' => 'clinic_partner_facilities', 'department_id' => 'departments', 'room_type_id' => 'hotel_room_types', 'plan_id' => 'gym_plans',
            'product_id' => 'products', 'payment_account_id' => 'accounts', 'expense_category_id' => 'expense_categories', ];
        if (isset($tables[$f])) {
            return self::name($tables[$f], $v) ?: '#' . $v;
        }
        if (is_numeric($v)) {
            if (in_array($f, ['bed_id', 'from_bed_id', 'to_bed_id'], true)) {
                return DB::table('beds')->where('id', $v)->value('bed_number') ?: '#' . $v;
            }
            if ($f === 'room_id') {
                return DB::table('hotel_rooms')->where('id', $v)->value('number') ?: '#' . $v;
            }
            if ($f === 'contact_id') {
                return self::contactName($v) ?: '#' . $v;
            }
            if (in_array($f, ['user_id', 'doctor_id', 'admitting_doctor_id', 'surgeon_id', 'anaesthetist_id', 'hod_id'], true) || str_ends_with($f, '_by')) {
                return self::userName($v) ?: '#' . $v;
            }
        }

        return self::cut(is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE), 160);
    }

    /** A person got in: through the form, still signed in from before (open), or support on their behalf. */
    public static function signedIn($user, string $how): void
    {
        try {
            $tz = optional($user->business)->time_zone;
            if ($tz) {
                date_default_timezone_set($tz);
            }
            $a = activity()->performedOn($user)->causedBy($user)->withProperties(['level' => $how === 'support' ? 2 : 1, 'how' => $how])->log('login');
            $a->business_id = $user->business_id;
            $a->save();
        } catch (\Throwable $e) {
            self::warn('sign-in', $e);
        }
    }

    /** The right password, but the person or the business is switched off. */
    public static function signInRefused($user, string $why): void
    {
        try {
            $a = activity()->performedOn($user)->withProperties(['level' => 2, 'username' => $user->username, 'name' => self::userName($user->id), 'how' => 'off_' . $why])->log('login_failed');
            $a->causer_id = null;
            $a->causer_type = null;
            $a->business_id = $user->business_id;
            $a->save();
        } catch (\Throwable $e) {
            self::warn('sign-in refused', $e);
        }
    }

    /** The name of a contact, a location... */
    public static function nameOf(string $table, $id): ?string
    {
        return $table === 'contacts' ? self::contactName($id) : self::name($table, $id);
    }

    protected static function name(string $table, $id): ?string
    {
        return $id ? DB::table($table)->where('id', $id)->value('name') : null;
    }

    protected static function contactName($id): ?string
    {
        $c = $id ? DB::table('contacts')->where('id', $id)->first(['name', 'supplier_business_name']) : null;

        return $c ? (trim((string) $c->supplier_business_name) ?: trim((string) $c->name)) : null;
    }

    public static function userName($id): ?string
    {
        $u = $id ? DB::table('users')->where('id', $id)->first(['surname', 'first_name', 'last_name']) : null;

        return $u ? trim(preg_replace('/\s+/', ' ', $u->surname . ' ' . $u->first_name . ' ' . $u->last_name)) : null;
    }

    protected static function cut($v, int $n = 200): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : (mb_strlen($v) > $n ? mb_substr($v, 0, $n - 1) . '…' : $v);
    }

    /** The column holds 64 KB: a very long document keeps its head, its changes and its first items. */
    protected static function fit(array $props): array
    {
        foreach ([60, 25, 5] as $n) {
            if (strlen((string) json_encode($props)) < 58000) {
                break;
            }
            foreach (['items', 'payments'] as $k) {
                if (isset($props['doc'][$k])) {
                    $props['doc'][$k] = array_slice($props['doc'][$k], 0, $n);
                }
                if (isset($props[$k])) {
                    $props[$k] = array_slice($props[$k], 0, $n);
                }
            }
        }

        return $props;
    }

    /**
     * A set-up record saved straight in the database (no model event): does it, then writes what changed.
     * @return mixed what $do returns
     */
    public static function around(?Model $m, \Closure $do)
    {
        $before = $m ? (array) DB::table($m->getTable())->where('id', $m->getKey())->first() : [];
        $result = $do();
        try {
            if ($m && $before) {
                $after = (array) DB::table($m->getTable())->where('id', $m->getKey())->first();
                $changes = [];
                foreach ($after as $f => $v) {
                    if (! in_array($f, self::SKIP, true) && ! self::same($before[$f] ?? null, $v)) {
                        $changes[] = ['f' => $f, 'from' => self::readable($f, $before[$f] ?? null), 'to' => self::readable($f, $v)];
                    }
                }
                if ($changes) {
                    (new Util())->activityLog($m, 'setup_changed', null, ['name' => $after['name'] ?? null, 'changes' => $changes, 'level' => 2], false);
                }
            }
        } catch (\Throwable $e) {
            self::warn('around', $e);
        }

        return $result;
    }

    /** Role and locations of a member of staff, as [{f, from, to}] against what they were. */
    public static function access($user_id, ?array $was = null): array
    {
        $u = \App\User::find($user_id);
        $role = $u && $u->roles->first() ? explode('#', $u->roles->first()->name)[0] : null;
        $loc = $u ? $u->permitted_locations($u->business_id) : [];
        $now = ['role' => $role, 'locations' => $loc === 'all' ? 'all' : implode(', ', DB::table('business_locations')->whereIn('id', (array) $loc)->orderBy('name')->pluck('name')->all())];
        if ($was === null) {
            return $now;
        }
        $out = [];
        foreach ($now as $f => $v) {
            if (! self::same($was[$f] ?? null, $v)) {
                $out[] = ['f' => $f, 'from' => $was[$f] ?? null, 'to' => $v];
            }
        }

        return $out;
    }

    /** A refused sign-in, when it is known whose business it was for. What was typed is shown only if it is a real username. */
    public static function failedLogin($event): void
    {
        try {
            if (($event->guard ?? 'web') !== 'web') {
                return;
            }
            $typed = trim((string) ($event->credentials['username'] ?? ''));
            $user = $event->user ?: ($typed !== '' ? \App\User::where('username', $typed)->first() : null);
            $business_id = $event->credentials['business_id'] ?? ($user->business_id ?? null);
            if (! $business_id) {
                return;
            }
            $a = activity()->withProperties(['level' => 2, 'username' => $user ? $user->username : null, 'name' => $user ? self::userName($user->id) : null])->log('login_failed');
            if ($user && (int) $user->business_id === (int) $business_id) {
                $a->subject()->associate($user);
            } else {
                $a->properties = ['level' => 2, 'ctx' => self::context()];   // another business's account: not said here
            }
            $a->causer_id = null;
            $a->causer_type = null;
            $a->business_id = $business_id;
            $a->save();
        } catch (\Throwable $e) {
            self::warn('failed login', $e);
        }
    }

    /** Where it was done from, kept on every line. */
    public static function context(): array
    {
        $r = request();
        if (app()->runningInConsole() && ! $r->userAgent()) {
            return ['system' => 1];
        }

        return array_filter(['support' => $r->hasSession() && $r->session()->get('audit_support') ? 1 : null, 'ip' => $r->ip(), 'device' => self::device((string) $r->userAgent()), 'path' => mb_substr($r->path(), 0, 120)]);
    }

    public static function device(string $ua): ?string
    {
        if ($ua === '') {
            return null;
        }
        $pick = function (array $m) use ($ua) {
            foreach ($m as $re => $name) {
                if (preg_match('#' . $re . '#i', $ua)) {
                    return $name;
                }
            }

            return null;
        };
        $browser = $pick(['Edg' => 'Edge', 'OPR|Opera' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox|FxiOS' => 'Firefox', 'Chrome|CriOS' => 'Chrome', 'Safari' => 'Safari']);
        $os = $pick(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac OS' => 'Mac', 'Linux' => 'Linux']);

        return implode(' · ', array_filter([$browser, $os])) ?: mb_substr($ua, 0, 60);
    }

    protected static function warn(string $where, \Throwable $e): void
    {
        \Illuminate\Support\Facades\Log::warning('audit trail, ' . $where . ': ' . $e->getMessage());
    }
}
