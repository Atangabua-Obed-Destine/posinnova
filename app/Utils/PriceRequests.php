<?php

namespace App\Utils;

use App\Business;
use App\PriceRequest;
use App\PriceRequestAnswer;
use App\PriceRequestLine;
use App\PriceRequestSupplier;
use App\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PosInnova: price requests (requests for quotation).
 *
 * The business lists what it wants to buy (products, or typed names of things not in the system yet), each
 * supplier gets a private link (/q/{token}) and answers on their phone: what they have, how many, the price,
 * brand, expiry, a substitute, other products they offer. The business compares the answers side by side,
 * chooses per item (or all from one supplier) and one click makes the purchase orders, one per supplier.
 *
 * Rules:
 *  - suppliers never see each other's answers; they can change theirs until the deadline (or until closed);
 *  - choosing and ordering happen once answers are closed (deadline passed or closed by hand), so an answer
 *    never changes under a choice;
 *  - something not in the system (typed item, substitute, other product) needs a product before it is ordered;
 *    nothing is added to Products unless it is bought;
 *  - a supplier typed by name becomes a contact only when an order goes to them;
 *  - manager approval before sending is a business setting (off unless switched on).
 */
class PriceRequests
{
    public const STATUSES = ['draft', 'waiting', 'open', 'closed', 'ordered', 'cancelled'];

    // ------------------------------------------------------------------ switches and who may do what

    public static function settings($business_id, $fresh = false)
    {
        $s = null;
        if (! $fresh && (int) session('business.id') === (int) $business_id) {
            $s = session('business.common_settings');
        }
        if (! is_array($s)) {
            $raw = \Illuminate\Support\Facades\DB::table('business')->where('id', $business_id)->value('common_settings');
            $s = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        }

        return $s;
    }

    /** Switched on in Business settings > Purchases (it makes purchase orders, so those must be on too). */
    public static function enabled($business_id)
    {
        $s = self::settings($business_id);

        return ! empty($s['enable_rfq']) && ! empty($s['enable_purchase_order']);
    }

    /** Read from the saved settings, not the session: a buyer signed in before it was switched on must not skip it. */
    public static function approvalOn($business_id)
    {
        return ! empty(self::settings($business_id, true)['rfq_approval']);
    }

    public static function canSee($user)
    {
        return $user && ($user->can('purchase_order.view_all') || $user->can('purchase_order.view_own') || $user->can('purchase_order.create'));
    }

    public static function canMake($user)
    {
        return $user && $user->can('purchase_order.create');
    }

    public static function canApprove($user)
    {
        return $user && $user->can('price_request.approve');
    }

    /** Only my own requests when I may see only my own purchase orders. */
    public static function scopeFor($user, $business_id)
    {
        $q = PriceRequest::forBusiness($business_id);
        if (! $user->can('purchase_order.view_all') && ! self::canApprove($user)) {
            $q->where('created_by', $user->id);
        }
        $locs = $user->permitted_locations($business_id);
        if ($locs !== 'all') {
            $q->where(fn ($w) => $w->whereIn('location_id', $locs)->orWhereNull('location_id'));
        }

        return $q;
    }

    public static function find($user, $business_id, $id)
    {
        return self::scopeFor($user, $business_id)->where('id', (int) $id)->first();
    }

    // ------------------------------------------------------------------ numbers

    public static function num($v)
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^\d.,\-]/', '', (string) $v);
        // "4.500" and "12.000" are thousands (prices in FCFA are written so); "0.125" or "2.5" stay decimals
        if (preg_match('/^-?[1-9]\d{0,2}(\.\d{3})+$/', $s)) {
            return (float) str_replace('.', '', $s);
        }
        if ($s === '') {
            return null;
        }
        if (preg_match('/^-?[1-9]\d{0,2}(,\d{3})+(\.\d+)?$/', $s)) {          // 1,500 / 12,000.50
            $s = str_replace(',', '', $s);
        } elseif (preg_match('/^-?[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/', $s)) {    // 1.250,75
            $s = str_replace(['.', ','], ['', '.'], $s);
        } elseif (preg_match('/^-?\d+,\d+$/', $s)) {                          // 2,5 / 0,125
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(',', '', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }

    public static function date($v)
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'j/n/Y', 'd/m/y'] as $f) {
            $d = \DateTime::createFromFormat('!'.$f, $v);
            if ($d && $d->format($f) === $v) {
                return Carbon::instance($d)->startOfDay();
            }
        }
        foreach (['m/Y', 'n/Y', 'm/y'] as $f) {   // expiry written as month/year: the end of that month
            $d = \DateTime::createFromFormat('!'.$f, $v);
            if ($d && $d->format($f) === $v) {
                return Carbon::instance($d)->endOfMonth()->startOfDay();
            }
        }

        return null;
    }

    public static function money($n)
    {
        if ($n === null) {
            return '';
        }

        return number_format((float) $n, abs($n - round($n)) > 0.004 ? 2 : 0, '.', ' ');
    }

    public static function qty($n)
    {
        if ($n === null) {
            return '';
        }
        $s = rtrim(rtrim(number_format((float) $n, 4, '.', ''), '0'), '.');

        return $s === '' ? '0' : $s;
    }

    // ------------------------------------------------------------------ making the list

    /**
     * Save (or change) a request that is still a draft. $d: title, notes, deadline (Y-m-d H:i or Y-m-d),
     * location_id, allow_offers, lang, requisition_id, lines[] {variation_id?, name, sub_unit_id?, unit_name,
     * quantity, description, requisition_line_id?}, suppliers[] {id?, contact_id?, name, phone, email}.
     * Returns ['ok'=>true, 'request'=>PriceRequest] or ['ok'=>false, 'errors'=>[...]].
     */
    public static function save($user, $business_id, array $d, ?PriceRequest $pr = null)
    {
        $errors = [];
        if ($pr && ! in_array($pr->status, ['draft', 'waiting'], true)) {
            return ['ok' => false, 'errors' => [__('rfq.e_not_draft')]];
        }
        $loc = (int) ($d['location_id'] ?? 0);
        if ($loc) {
            $ok = DB::table('business_locations')->where('business_id', $business_id)->where('id', $loc)->exists();
            $locs = $user->permitted_locations($business_id);
            if (! $ok || ($locs !== 'all' && ! in_array($loc, array_map('intval', (array) $locs), true))) {
                $errors[] = __('rfq.e_location');
            }
        } else {
            $loc = null;
        }
        $deadline = null;
        if (! empty($d['deadline'])) {
            try {
                $deadline = Carbon::parse(str_replace('T', ' ', (string) $d['deadline']));
                if (strlen(trim((string) $d['deadline'])) <= 10) {
                    $deadline->setTime(18, 0);
                }
            } catch (\Throwable $e) {
                $errors[] = __('rfq.e_deadline');
            }
        }
        if (! $deadline) {
            $errors[] = __('rfq.e_deadline');
        } elseif ($deadline->lte(now())) {
            $errors[] = __('rfq.e_deadline_past');
        }

        // the lines
        $lines = [];
        $vids = [];
        foreach ((array) ($d['lines'] ?? []) as $i => $l) {
            $name = trim((string) ($l['name'] ?? ''));
            $vid = (int) ($l['variation_id'] ?? 0);
            $qty = self::num($l['quantity'] ?? null);
            if ($name === '' && ! $vid && $qty === null) {
                continue;   // an empty row
            }
            $lines[] = ['vid' => $vid, 'name' => $name, 'qty' => $qty, 'sub_unit_id' => (int) ($l['sub_unit_id'] ?? 0) ?: null,
                'unit_name' => trim((string) ($l['unit_name'] ?? '')), 'description' => trim((string) ($l['description'] ?? '')),
                'requisition_line_id' => (int) ($l['requisition_line_id'] ?? 0) ?: null, 'row' => count($lines) + 1];
            if ($vid) {
                $vids[] = $vid;
            }
        }
        if (! $lines) {
            $errors[] = __('rfq.e_no_lines');
        }
        $items = collect((new PurchaseAssistant())->items($business_id, $vids, $loc ?: 0))->keyBy('vid');
        $seen = [];
        foreach ($lines as $k => $l) {
            if ($l['vid']) {
                $it = $items[$l['vid']] ?? null;
                if (! $it) {
                    $errors[] = __('rfq.e_line_product', ['n' => $l['row']]);
                    continue;
                }
                $lines[$k]['pid'] = $it['pid'];
                $lines[$k]['name'] = $it['name'];
                $unit = collect($it['units'])->firstWhere('id', (int) $l['sub_unit_id']) ?: collect($it['units'])->firstWhere('id', $it['unit_id']) ?: ($it['units'][0] ?? null);
                $lines[$k]['sub_unit_id'] = $unit ? $unit['id'] : null;
                $lines[$k]['unit_name'] = $unit ? $unit['name'] : $l['unit_name'];
                $key = 'v'.$l['vid'].'-'.$lines[$k]['sub_unit_id'];
            } else {
                if (mb_strlen($l['name']) < 2) {
                    $errors[] = __('rfq.e_line_name', ['n' => $l['row']]);
                }
                $lines[$k]['pid'] = null;
                $lines[$k]['sub_unit_id'] = null;
                $key = 'n'.mb_strtolower($l['name']).'-'.mb_strtolower($l['unit_name']);
            }
            if ($l['qty'] === null || $l['qty'] <= 0) {
                $errors[] = __('rfq.e_line_qty', ['n' => $l['row'], 'name' => $lines[$k]['name']]);
            }
            if (isset($seen[$key])) {
                $errors[] = __('rfq.e_line_twice', ['name' => $lines[$k]['name']]);
            }
            $seen[$key] = 1;
        }
        if (count($lines) > 300) {
            $errors[] = __('rfq.e_too_many');
        }

        // the suppliers
        $sups = self::cleanSuppliers($business_id, (array) ($d['suppliers'] ?? []), $errors);

        // the requisition it comes from (its lines must belong to it)
        $req_id = (int) ($d['requisition_id'] ?? 0) ?: null;
        if ($req_id) {
            $ok = Transaction::where('business_id', $business_id)->where('type', 'purchase_requisition')->where('id', $req_id)->exists();
            if (! $ok) {
                $req_id = null;
            }
        }
        $reqLines = $req_id ? DB::table('purchase_lines')->where('transaction_id', $req_id)->pluck('id')->map(fn ($x) => (int) $x)->all() : [];
        foreach ($lines as $k => $l) {
            if ($l['requisition_line_id'] && ! in_array($l['requisition_line_id'], $reqLines, true)) {
                $lines[$k]['requisition_line_id'] = null;
            }
        }

        if ($errors) {
            return ['ok' => false, 'errors' => array_values(array_unique($errors))];
        }

        $pr = DB::transaction(function () use ($user, $business_id, $d, $pr, $loc, $deadline, $lines, $sups, $req_id) {
            $fields = [
                'location_id' => $loc, 'title' => Str::limit(trim((string) ($d['title'] ?? '')), 180, ''),
                'notes' => trim((string) ($d['notes'] ?? '')) ?: null, 'deadline' => $deadline,
                'allow_offers' => ! empty($d['allow_offers']), 'lang' => in_array($d['lang'] ?? '', ['en', 'fr'], true) ? $d['lang'] : 'fr',
                'open_link' => ! array_key_exists('open_link', $d) || ! empty($d['open_link']),
                'requisition_id' => $req_id,
            ];
            if (! $pr) {
                $ref = self::nextRef($business_id);
                $pr = PriceRequest::create($fields + ['business_id' => $business_id, 'ref_no' => $ref, 'status' => 'draft', 'created_by' => $user->id]);
            } else {
                $pr->update($fields);
                $pr->lines()->delete();
            }
            foreach (array_values($lines) as $i => $l) {
                PriceRequestLine::create([
                    'price_request_id' => $pr->id, 'product_id' => $l['pid'], 'variation_id' => $l['vid'] ?: null, 'sub_unit_id' => $l['sub_unit_id'],
                    'name' => Str::limit($l['name'], 185, ''), 'unit_name' => Str::limit($l['unit_name'], 58, '') ?: null, 'quantity' => $l['qty'],
                    'description' => Str::limit($l['description'], 495, '') ?: null, 'requisition_line_id' => $l['requisition_line_id'], 'sort' => $i,
                ]);
            }
            self::syncSuppliers($pr, $sups);
            self::openToken($pr);

            return $pr;
        });

        return ['ok' => true, 'request' => $pr->fresh()];
    }

    /** Suppliers typed on the form: from Contacts (contact_id) or new (a name and a phone or email). */
    protected static function cleanSuppliers($business_id, array $rows, array &$errors)
    {
        $out = [];
        $seen = [];
        foreach ($rows as $s) {
            $cid = (int) ($s['contact_id'] ?? 0);
            $name = trim((string) ($s['name'] ?? ''));
            $phone = trim((string) ($s['phone'] ?? ''));
            $email = trim((string) ($s['email'] ?? ''));
            if (! $cid && $name === '' && $phone === '' && $email === '') {
                continue;
            }
            if ($cid) {
                $c = DB::table('contacts')->where('business_id', $business_id)->where('id', $cid)->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')->first();
                if (! $c) {
                    $errors[] = __('rfq.e_supplier_contact');
                    continue;
                }
                $name = $name !== '' ? $name : trim(($c->supplier_business_name ? $c->supplier_business_name.' - ' : '').$c->name);
                $phone = $phone !== '' ? $phone : (string) $c->mobile;
                $email = $email !== '' ? $email : (string) $c->email;
            }
            if (mb_strlen($name) < 2) {
                $errors[] = __('rfq.e_supplier_name');
                continue;
            }
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = __('rfq.e_supplier_email', ['name' => $name]);
            }
            $key = $cid ? 'c'.$cid : 'n'.mb_strtolower($name);
            if (isset($seen[$key])) {
                $errors[] = __('rfq.e_supplier_twice', ['name' => $name]);
                continue;
            }
            $seen[$key] = 1;
            $out[] = ['id' => (int) ($s['id'] ?? 0) ?: null, 'contact_id' => $cid ?: null, 'name' => Str::limit($name, 185, ''),
                'phone' => Str::limit($phone, 38, '') ?: null, 'email' => Str::limit($email, 185, '') ?: null];
        }

        return $out;
    }

    /** Keep the suppliers listed (their link stays the same), add the new ones, drop the others (only those who never answered). */
    protected static function syncSuppliers(PriceRequest $pr, array $sups, $dropMissing = true)
    {
        $keep = [];
        $existing = $pr->suppliers()->get();
        foreach ($sups as $s) {
            $row = null;
            if ($s['id']) {
                $row = $existing->firstWhere('id', $s['id']);
            }
            if (! $row) {
                $row = $existing->first(fn ($e) => ($s['contact_id'] && (int) $e->contact_id === (int) $s['contact_id'])
                    || (! $s['contact_id'] && ! $e->contact_id && mb_strtolower($e->name) === mb_strtolower($s['name'])));
            }
            if ($row) {
                $row->update(['contact_id' => $s['contact_id'], 'name' => $s['name'], 'phone' => $s['phone'], 'email' => $s['email']]);
            } else {
                $row = PriceRequestSupplier::create(['price_request_id' => $pr->id, 'contact_id' => $s['contact_id'], 'name' => $s['name'],
                    'phone' => $s['phone'], 'email' => $s['email'], 'token' => self::token(), 'status' => 'invited']);
            }
            $keep[] = $row->id;
        }
        if ($dropMissing) {
            foreach ($existing as $e) {
                if (! in_array($e->id, $keep, true) && ! $e->answered_at) {
                    $e->delete();
                }
            }
        }
    }

    /** Add suppliers to a request already sent (they get their own link; the others are not touched). */
    public static function addSuppliers($user, PriceRequest $pr, array $rows)
    {
        if (! in_array($pr->stage(), ['draft', 'waiting', 'open'], true)) {
            return ['ok' => false, 'errors' => [__('rfq.e_closed_add')]];
        }
        $errors = [];
        $sups = self::cleanSuppliers($pr->business_id, $rows, $errors);
        if (! $sups && ! $errors) {
            $errors[] = __('rfq.e_supplier_name');
        }
        if ($errors) {
            return ['ok' => false, 'errors' => array_values(array_unique($errors))];
        }
        $before = $pr->suppliers()->count();
        self::syncSuppliers($pr, $sups, false);

        return ['ok' => true, 'added' => $pr->suppliers()->count() - $before];
    }

    public static function removeSupplier(PriceRequest $pr, PriceRequestSupplier $s)
    {
        if ($s->answered_at || $s->purchase_order_id) {
            return ['ok' => false, 'errors' => [__('rfq.e_remove_answered')]];
        }
        $s->delete();

        return ['ok' => true];
    }

    public static function token()
    {
        do {
            $t = Str::random(40);
        } while (PriceRequestSupplier::where('token', $t)->exists());

        return $t;
    }

    public static function nextRef($business_id)
    {
        $util = new Util();
        $n = $util->setAndGetReferenceCount('price_request', $business_id);

        return 'RFQ'.now()->year.'/'.str_pad($n, 4, '0', STR_PAD_LEFT);
    }

    // ------------------------------------------------------------------ sending

    /** Draft -> open (or -> waiting for a manager when the business wants approval first). */
    public static function send($user, PriceRequest $pr)
    {
        if (! in_array($pr->status, ['draft', 'waiting'], true)) {
            return ['ok' => false, 'errors' => [__('rfq.e_not_draft')]];
        }
        $errors = [];
        if (! $pr->lines()->exists()) {
            $errors[] = __('rfq.e_no_lines');
        }
        if (! $pr->suppliers()->exists() && ! $pr->open_link) {
            $errors[] = __('rfq.e_no_suppliers');
        }
        if (! $pr->deadline || $pr->deadline->lte(now())) {
            $errors[] = __('rfq.e_deadline_past');
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        if (self::approvalOn($pr->business_id) && ! self::canApprove($user)) {
            $pr->update(['status' => 'waiting']);

            return ['ok' => true, 'waiting' => true];
        }
        $pr->update(['status' => 'open', 'opened_at' => now(), 'approved_by' => self::approvalOn($pr->business_id) ? $user->id : null,
            'approved_at' => self::approvalOn($pr->business_id) ? now() : null]);

        return ['ok' => true, 'waiting' => false];
    }

    /** A manager sends back a request waiting for approval (it becomes a draft again, with a reason in the notes log). */
    public static function refuse($user, PriceRequest $pr)
    {
        if ($pr->status !== 'waiting' || ! self::canApprove($user)) {
            return ['ok' => false, 'errors' => [__('rfq.e_not_waiting')]];
        }
        $pr->update(['status' => 'draft']);

        return ['ok' => true];
    }

    public static function close(PriceRequest $pr)
    {
        if ($pr->status !== 'open' || $pr->closed_at) {
            return ['ok' => false, 'errors' => [__('rfq.e_not_open')]];
        }
        $pr->update(['closed_at' => now()]);

        return ['ok' => true];
    }

    /** Open again for answers with a new deadline (nothing ordered yet). */
    public static function reopen(PriceRequest $pr, $deadline)
    {
        if ($pr->status !== 'open') {
            return ['ok' => false, 'errors' => [__('rfq.e_not_open')]];
        }
        try {
            $dl = Carbon::parse(str_replace('T', ' ', (string) $deadline));
            if (strlen(trim((string) $deadline)) <= 10) {
                $dl->setTime(18, 0);
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'errors' => [__('rfq.e_deadline')]];
        }
        if ($dl->lte(now())) {
            return ['ok' => false, 'errors' => [__('rfq.e_deadline_past')]];
        }
        // choices made on the old answers are dropped: suppliers may change them now
        PriceRequestAnswer::whereIn('price_request_supplier_id', $pr->suppliers()->pluck('id'))->update(['awarded' => 0, 'award_qty' => null]);
        $pr->update(['deadline' => $dl, 'closed_at' => null]);

        return ['ok' => true];
    }

    public static function cancel(PriceRequest $pr)
    {
        if (in_array($pr->status, ['ordered', 'cancelled'], true)) {
            return ['ok' => false, 'errors' => [__('rfq.e_cannot_cancel')]];
        }
        $pr->update(['status' => 'cancelled', 'closed_at' => $pr->closed_at ?: now()]);

        return ['ok' => true];
    }

    /** The message each supplier receives with their link, in the request's language. */
    public static function message(PriceRequestSupplier $s)
    {
        $pr = $s->request;
        $lang = $pr->lang ?: 'fr';
        $biz = Business::where('id', $pr->business_id)->value('name');
        $n = $pr->lines()->count();

        return __('rfq.msg_invite', [
            'supplier' => $s->name, 'business' => $biz, 'ref' => $pr->ref_no, 'title' => $pr->title ?: $pr->ref_no, 'n' => $n,
            'deadline' => $pr->deadline ? $pr->deadline->format('d/m/Y H:i') : '', 'link' => $s->link(),
        ], $lang);
    }

    public static function reminder(PriceRequestSupplier $s)
    {
        $pr = $s->request;
        $lang = $pr->lang ?: 'fr';
        $biz = Business::where('id', $pr->business_id)->value('name');

        return __('rfq.msg_remind', [
            'supplier' => $s->name, 'business' => $biz, 'ref' => $pr->ref_no, 'title' => $pr->title ?: $pr->ref_no,
            'deadline' => $pr->deadline ? $pr->deadline->format('d/m/Y H:i') : '', 'link' => $s->link(),
        ], $lang);
    }

    /** Where "Send by WhatsApp / email" goes: wa.me with the text, or mailto. Null when there is no number / address. */
    public static function sendUrl(PriceRequestSupplier $s, $via, $remind = false)
    {
        $text = $remind ? self::reminder($s) : self::message($s);
        if ($via === 'wa') {
            $n = $s->phone ? ClinicWhatsApp::waNumber($s->request->business_id, $s->phone) : null;

            return $n ? 'https://wa.me/'.$n.'?text='.rawurlencode($text) : 'https://wa.me/?text='.rawurlencode($text);
        }
        if ($via === 'mail') {
            if (! $s->email) {
                return null;
            }
            $pr = $s->request;
            $subject = __('rfq.mail_subject', ['ref' => $pr->ref_no, 'business' => Business::where('id', $pr->business_id)->value('name')], $pr->lang ?: 'fr');

            return 'mailto:'.$s->email.'?subject='.rawurlencode($subject).'&body='.rawurlencode($text);
        }

        return null;
    }

    public static function markSent(PriceRequestSupplier $s, $remind = false)
    {
        if ($remind && $s->sent_at) {
            $s->update(['reminded_at' => now()]);
        } else {
            $s->update(['sent_at' => $s->sent_at ?: now()]);
        }
    }

    // ------------------------------------------------------------------ the supplier's page

    // ------------------------------------------------------------------ the open link (any supplier, in Contacts or not)

    /** The request's open link token (made once). */
    public static function openToken(PriceRequest $pr)
    {
        if (! $pr->open_token) {
            do {
                $t = Str::random(40);
            } while (PriceRequest::where('open_token', $t)->exists() || PriceRequestSupplier::where('token', $t)->exists());
            $pr->forceFill(['open_token' => $t])->save();
        }

        return $pr->open_token;
    }

    public static function openUrl(PriceRequest $pr)
    {
        return url('q/o/'.self::openToken($pr));
    }

    /** The text to post in a group or send to anyone (WhatsApp share). */
    public static function openMessage(PriceRequest $pr)
    {
        $lang = $pr->lang ?: 'fr';

        return __('rfq.msg_open', [
            'business' => Business::where('id', $pr->business_id)->value('name'), 'ref' => $pr->ref_no, 'title' => $pr->title ?: $pr->ref_no,
            'n' => $pr->lines()->count(), 'deadline' => $pr->deadline ? $pr->deadline->format('d/m/Y H:i') : '', 'link' => self::openUrl($pr),
        ], $lang);
    }

    /** The request behind an open link: switched on, sent (not a draft / waiting for approval). */
    public static function byOpenToken($token)
    {
        $token = (string) $token;
        if (! preg_match('/^[A-Za-z0-9]{30,64}$/', $token)) {
            return null;
        }
        $pr = PriceRequest::where('open_token', $token)->first();
        if (! $pr || ! $pr->open_link || in_array($pr->status, ['draft', 'waiting'], true)) {
            return null;
        }

        return $pr;
    }

    /** Phone numbers compared on their last 9 digits (Cameroon numbers with or without 237, spaces, dashes). */
    public static function phoneKey($phone)
    {
        $d = preg_replace('/\D+/', '', (string) $phone);

        return strlen($d) >= 8 ? substr($d, -9) : null;
    }

    /** A supplier in Contacts with this phone number (or null). */
    public static function contactByPhone($business_id, $phone)
    {
        $k = self::phoneKey($phone);
        if (! $k) {
            return null;
        }

        return \App\Contact::where('business_id', $business_id)->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')
            ->whereRaw("RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(mobile, ' ', ''), '-', ''), '+', ''), '.', ''), 9) = ?", [$k])->orderBy('id')->first();
    }

    /**
     * A supplier answers through the open link: their name and phone make them a supplier of this request with
     * their own page (like an invited one). A number already on the request does not get in again: they use the
     * link they had (so nobody takes over someone else's answer by typing their number).
     */
    public static function join(PriceRequest $pr, array $in)
    {
        if (! $pr->takesAnswers()) {
            return ['ok' => false, 'errors' => [__('rfq.j_closed')]];
        }
        $name = trim(preg_replace('/\s+/u', ' ', (string) ($in['name'] ?? '')));
        $phone = trim((string) ($in['phone'] ?? ''));
        $email = trim((string) ($in['email'] ?? ''));
        $errors = [];
        if (mb_strlen($name) < 2) {
            $errors[] = __('rfq.j_e_name');
        }
        $key = self::phoneKey($phone);
        if (! $key) {
            $errors[] = __('rfq.j_e_phone');
        }
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = __('rfq.j_e_email');
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        foreach ($pr->suppliers()->get(['id', 'phone']) as $x) {
            if (self::phoneKey($x->phone) === $key) {
                return ['ok' => false, 'known' => true, 'errors' => [__('rfq.j_e_known', ['business' => Business::where('id', $pr->business_id)->value('name')])]];
            }
        }
        if ($pr->suppliers()->where('source', 'link')->count() >= 150) {
            return ['ok' => false, 'errors' => [__('rfq.j_e_full')]];
        }
        $s = PriceRequestSupplier::create(['price_request_id' => $pr->id, 'contact_id' => null, 'name' => Str::limit($name, 185, ''),
            'phone' => Str::limit($phone, 38, ''), 'email' => Str::limit($email, 185, '') ?: null, 'token' => self::token(),
            'status' => 'opened', 'source' => 'link', 'opened_at' => now()]);

        return ['ok' => true, 'supplier' => $s];
    }

    public static function byToken($token)
    {
        $token = (string) $token;
        if (! preg_match('/^[A-Za-z0-9]{30,64}$/', $token)) {
            return null;
        }
        $s = PriceRequestSupplier::where('token', $token)->with('request')->first();
        if (! $s || ! $s->request || in_array($s->request->status, ['draft', 'waiting'], true)) {
            return null;
        }

        return $s;
    }

    public static function opened(PriceRequestSupplier $s)
    {
        if (! $s->opened_at) {
            $s->update(['opened_at' => now(), 'status' => $s->status === 'invited' ? 'opened' : $s->status]);
        }
    }

    /**
     * The supplier's answer. $in: lines[line_id] {available yes|no, quantity, price, brand, expiry, sub_name, sub_on, note},
     * extras[] {name, unit, quantity, price, brand, expiry, note}, delivery_days, valid_until, prices_include_tax, note,
     * decline (nothing to offer). Replaces their previous answer.
     */
    public static function answer(PriceRequestSupplier $s, array $in, $file = null)
    {
        $pr = $s->request;
        if (! $pr->takesAnswers()) {
            return ['ok' => false, 'errors' => [__('rfq.p_e_closed')]];
        }
        $errors = [];
        $rows = [];
        $decline = ! empty($in['decline']);
        $lines = $pr->lines()->get()->keyBy('id');
        if (! $decline) {
            foreach ($lines as $line) {
                $a = (array) (($in['lines'] ?? [])[$line->id] ?? []);
                $avail = (string) ($a['available'] ?? '');
                $price = self::num($a['price'] ?? null);
                $qty = self::num($a['quantity'] ?? null);
                $subOn = ! empty($a['sub_on']) && $pr->allow_offers;
                $subName = trim((string) ($a['sub_name'] ?? ''));
                if ($avail === '' && $price === null) {
                    continue;   // not answered: shown as "no answer"
                }
                if ($avail === 'no') {
                    $rows[] = ['line' => $line->id, 'available' => 0];
                    continue;
                }
                $label = $line->name;
                if ($price === null || $price <= 0) {
                    $errors[] = __('rfq.p_e_price', ['name' => $label]);
                    continue;
                }
                if ($price > 1e11) {
                    $errors[] = __('rfq.p_e_price', ['name' => $label]);
                    continue;
                }
                if ($qty !== null && $qty <= 0) {
                    $errors[] = __('rfq.p_e_qty', ['name' => $label]);
                    continue;
                }
                if ($subOn && mb_strlen($subName) < 2) {
                    $errors[] = __('rfq.p_e_sub_name', ['name' => $label]);
                    continue;
                }
                $exp = null;
                if (trim((string) ($a['expiry'] ?? '')) !== '') {
                    $exp = self::date($a['expiry']);
                    if (! $exp) {
                        $errors[] = __('rfq.p_e_expiry', ['name' => $label]);
                        continue;
                    }
                    if ($exp->lte(today())) {
                        $errors[] = __('rfq.p_e_expired', ['name' => $label]);
                        continue;
                    }
                }
                $rows[] = ['line' => $line->id, 'available' => 1, 'quantity' => $qty !== null ? min($qty, 1e9) : null, 'unit_price' => $price,
                    'brand' => Str::limit(trim((string) ($a['brand'] ?? '')), 118, '') ?: null, 'expiry' => $exp,
                    'is_substitute' => $subOn ? 1 : 0, 'offered_name' => $subOn ? Str::limit($subName, 185, '') : null,
                    'note' => Str::limit(trim((string) ($a['note'] ?? '')), 495, '') ?: null];
            }
            if ($pr->allow_offers) {
                $n = 0;
                foreach ((array) ($in['extras'] ?? []) as $x) {
                    $name = trim((string) ($x['name'] ?? ''));
                    $price = self::num($x['price'] ?? null);
                    $qty = self::num($x['quantity'] ?? null);
                    if ($name === '' && $price === null) {
                        continue;
                    }
                    if (++$n > 50) {
                        break;
                    }
                    if (mb_strlen($name) < 2) {
                        $errors[] = __('rfq.p_e_extra_name');
                        continue;
                    }
                    if ($price === null || $price <= 0 || $price > 1e11) {
                        $errors[] = __('rfq.p_e_price', ['name' => $name]);
                        continue;
                    }
                    $exp = null;
                    if (trim((string) ($x['expiry'] ?? '')) !== '') {
                        $exp = self::date($x['expiry']);
                        if (! $exp || $exp->lte(today())) {
                            $errors[] = __('rfq.p_e_expiry', ['name' => $name]);
                            continue;
                        }
                    }
                    $rows[] = ['line' => null, 'available' => 1, 'quantity' => $qty !== null && $qty > 0 ? min($qty, 1e9) : null, 'unit_price' => $price,
                        'brand' => Str::limit(trim((string) ($x['brand'] ?? '')), 118, '') ?: null, 'expiry' => $exp, 'is_substitute' => 0,
                        'offered_name' => Str::limit($name, 185, ''), 'offered_unit' => Str::limit(trim((string) ($x['unit'] ?? '')), 58, '') ?: null,
                        'note' => Str::limit(trim((string) ($x['note'] ?? '')), 495, '') ?: null];
                }
            }
            if (! $errors && ! collect($rows)->contains(fn ($r) => $r['available'])) {
                $errors[] = collect($rows)->isEmpty() ? __('rfq.p_e_nothing') : __('rfq.p_e_all_no');
            }
        }
        $days = self::num($in['delivery_days'] ?? null);
        if ($days !== null && ($days < 0 || $days > 365)) {
            $errors[] = __('rfq.p_e_days');
        }
        $valid = null;
        if (trim((string) ($in['valid_until'] ?? '')) !== '') {
            $valid = self::date($in['valid_until']);
            if (! $valid || $valid->lt(today())) {
                $errors[] = __('rfq.p_e_valid');
            }
        }
        $path = $s->attachment;
        if ($file) {
            $ext = strtolower($file->getClientOriginalExtension());
            if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'xlsx', 'xls', 'docx', 'doc'], true) || $file->getSize() > 5 * 1024 * 1024) {
                $errors[] = __('rfq.p_e_file');
            }
        }
        if ($errors) {
            return ['ok' => false, 'errors' => array_values(array_unique($errors))];
        }
        if ($file) {
            $name = $s->id.'-'.Str::random(10).'.'.strtolower($file->getClientOriginalExtension());
            // private storage (the default disk of this install is public/uploads): staff open it through the request page only
            $file->move(storage_path('app/rfq/'.$pr->business_id), $name);
            if ($s->attachment) {
                @unlink(storage_path('app/rfq/'.$pr->business_id.'/'.$s->attachment));
            }
            $path = $name;
        }

        DB::transaction(function () use ($s, $rows, $decline, $in, $days, $valid, $path) {
            $s->answers()->delete();
            foreach ($rows as $r) {
                PriceRequestAnswer::create([
                    'price_request_supplier_id' => $s->id, 'price_request_line_id' => $r['line'], 'available' => $r['available'],
                    'quantity' => $r['quantity'] ?? null, 'unit_price' => $r['unit_price'] ?? null, 'brand' => $r['brand'] ?? null,
                    'expiry' => $r['expiry'] ?? null, 'is_substitute' => $r['is_substitute'] ?? 0, 'offered_name' => $r['offered_name'] ?? null,
                    'offered_unit' => $r['offered_unit'] ?? null, 'note' => $r['note'] ?? null,
                ]);
            }
            $inc = $in['prices_include_tax'] ?? null;
            $s->update([
                'status' => $decline ? 'declined' : 'answered', 'answered_at' => now(), 'seen_at' => null,
                'opened_at' => $s->opened_at ?: now(),
                'delivery_days' => $days !== null ? (int) round($days) : null, 'valid_until' => $valid,
                'prices_include_tax' => $inc === null || $inc === '' ? null : (int) ($inc === '1' || $inc === 1 || $inc === true),
                'note' => Str::limit(trim((string) ($in['note'] ?? '')), 990, '') ?: null, 'attachment' => $path,
            ]);
        });

        return ['ok' => true];
    }

    // ------------------------------------------------------------------ comparing

    /**
     * The side-by-side view. Lines × suppliers: each cell the answer (price, qty, brand, expiry, substitute),
     * the best exact price per line, the totals per supplier, the best combination, the last price paid and
     * the last price quoted in an earlier request; then the other products suppliers proposed.
     */
    public static function compare(PriceRequest $pr)
    {
        $lines = $pr->lines()->get();
        $sups = $pr->suppliers()->with('answers')->get();
        $items = collect((new PurchaseAssistant())->items($pr->business_id, $lines->pluck('variation_id')->filter()->all(), $pr->location_id ?: 0))->keyBy('vid');
        $rows = [];
        $tot = [];
        foreach ($sups as $s) {
            $tot[$s->id] = ['total' => 0.0, 'covered' => 0, 'subs' => 0, 'short' => 0];
        }
        $bestTotal = 0.0;
        $missing = 0;
        foreach ($lines as $line) {
            $cells = [];
            $best = null;
            foreach ($sups as $s) {
                $a = $s->answers->firstWhere('price_request_line_id', $line->id);
                $cells[$s->id] = $a;
                if ($a && $a->available && $a->unit_price !== null && ! $a->is_substitute) {
                    $p = (float) $a->unit_price;
                    $tot[$s->id]['total'] += $p * (float) $line->quantity;
                    $tot[$s->id]['covered']++;
                    if ($a->quantity !== null && (float) $a->quantity < (float) $line->quantity) {
                        $tot[$s->id]['short']++;
                    }
                    if ($best === null || $p < $best['price']) {
                        $best = ['price' => $p, 'supplier' => $s->id, 'answer' => $a->id];
                    }
                } elseif ($a && $a->available && $a->is_substitute) {
                    $tot[$s->id]['subs']++;
                }
            }
            if ($best) {
                $bestTotal += $best['price'] * (float) $line->quantity;
            } else {
                $missing++;
            }
            $last = null;
            if ($line->variation_id && isset($items[$line->variation_id])) {
                $it = $items[$line->variation_id];
                if ($it['cost'] !== null) {
                    $size = (float) (collect($it['units'])->firstWhere('id', (int) $line->sub_unit_id)['size'] ?? 1);
                    $last = $it['cost'] * ($size ?: 1);
                }
            }
            $rows[] = ['line' => $line, 'cells' => $cells, 'best' => $best, 'last_paid' => $last, 'last_quote' => self::lastQuote($pr, $line)];
        }
        $extras = [];
        foreach ($sups as $s) {
            foreach ($s->answers->whereNull('price_request_line_id') as $a) {
                $extras[] = ['supplier' => $s, 'answer' => $a];
            }
        }
        $cheapest = null;
        $full = $lines->count();
        foreach ($tot as $sid => $t) {
            if ($t['covered'] === $full && $full > 0 && ($cheapest === null || $t['total'] < $tot[$cheapest]['total'])) {
                $cheapest = $sid;
            }
        }

        return ['lines' => $lines, 'suppliers' => $sups, 'rows' => $rows, 'totals' => $tot, 'best_total' => $bestTotal, 'missing' => $missing,
            'cheapest_full' => $cheapest, 'extras' => $extras, 'answered' => $sups->whereIn('status', ['answered'])->count()];
    }

    /** The last price quoted for the same product and unit in an earlier request of this business (and by whom). */
    protected static function lastQuote(PriceRequest $pr, PriceRequestLine $line)
    {
        if (! $line->variation_id) {
            return null;
        }
        $r = DB::table('price_request_answers as a')
            ->join('price_request_lines as l', 'l.id', '=', 'a.price_request_line_id')
            ->join('price_request_suppliers as s', 's.id', '=', 'a.price_request_supplier_id')
            ->join('price_requests as r', 'r.id', '=', 'l.price_request_id')
            ->where('r.business_id', $pr->business_id)->where('r.id', '!=', $pr->id)
            ->where('l.variation_id', $line->variation_id)->where(fn ($w) => $line->sub_unit_id ? $w->where('l.sub_unit_id', $line->sub_unit_id) : $w->whereNull('l.sub_unit_id'))
            ->where('a.available', 1)->where('a.is_substitute', 0)->whereNotNull('a.unit_price')
            ->orderByDesc('s.answered_at')->first(['a.unit_price', 's.name', 's.answered_at', 'r.ref_no']);

        return $r ? ['price' => (float) $r->unit_price, 'supplier' => $r->name, 'at' => Carbon::parse($r->answered_at), 'ref' => $r->ref_no] : null;
    }

    public static function markSeen(PriceRequest $pr)
    {
        $pr->suppliers()->whereNotNull('answered_at')->whereNull('seen_at')->update(['seen_at' => now()]);
    }

    // ------------------------------------------------------------------ choosing and ordering

    /** Answers can be chosen once no more answers come in (deadline passed or closed by hand). */
    public static function canChoose(PriceRequest $pr)
    {
        return $pr->status === 'open' && ! $pr->takesAnswers();
    }

    /**
     * Save the choices. $pick[line_id] = answer_id (or '' for none), $qty[answer_id] = quantity to order,
     * $extra[answer_id] = 1 for other products proposed that are wanted.
     */
    public static function choose(PriceRequest $pr, array $pick, array $qty, array $extra)
    {
        if (! self::canChoose($pr)) {
            return ['ok' => false, 'errors' => [__('rfq.e_choose_open')]];
        }
        $sids = $pr->suppliers()->pluck('id')->all();
        $answers = PriceRequestAnswer::whereIn('price_request_supplier_id', $sids)->get()->keyBy('id');
        $lines = $pr->lines()->get()->keyBy('id');
        $chosen = [];
        $errors = [];
        foreach ($pick as $lid => $aid) {
            $aid = (int) $aid;
            if (! $aid) {
                continue;
            }
            $a = $answers[$aid] ?? null;
            if (! $a || (int) $a->price_request_line_id !== (int) $lid || ! $a->available || $a->unit_price === null || ! isset($lines[$lid])) {
                $errors[] = __('rfq.e_bad_choice');
                continue;
            }
            $chosen[$aid] = $lines[$lid]->quantity;
        }
        foreach ($extra as $aid => $on) {
            $a = $answers[(int) $aid] ?? null;
            if (! $on || ! $a) {
                continue;
            }
            if ($a->price_request_line_id || ! $a->available) {
                $errors[] = __('rfq.e_bad_choice');
                continue;
            }
            $chosen[(int) $aid] = $a->quantity ?: 1;
        }
        foreach ($chosen as $aid => $def) {
            $q = array_key_exists($aid, $qty) ? self::num($qty[$aid]) : (float) $def;
            if ($q === null || $q <= 0) {
                $a = $answers[$aid];
                $errors[] = __('rfq.e_choice_qty', ['name' => $a->offered_name ?: optional($lines[$a->price_request_line_id] ?? null)->name]);
            }
            $chosen[$aid] = $q;
        }
        if ($errors) {
            return ['ok' => false, 'errors' => array_values(array_unique($errors))];
        }
        DB::transaction(function () use ($sids, $chosen) {
            PriceRequestAnswer::whereIn('price_request_supplier_id', $sids)->update(['awarded' => 0, 'award_qty' => null]);
            foreach ($chosen as $aid => $q) {
                PriceRequestAnswer::where('id', $aid)->update(['awarded' => 1, 'award_qty' => $q]);
            }
        });

        return ['ok' => true, 'n' => count($chosen)];
    }

    /**
     * What a chosen answer will be ordered as: the line's product, or the product it was linked to
     * (substitutes, other products, typed items). Null = it needs a product first.
     */
    public static function productFor(PriceRequestAnswer $a, ?PriceRequestLine $line)
    {
        if ($a->variation_id) {
            return ['vid' => (int) $a->variation_id, 'pid' => (int) $a->product_id, 'sub_unit_id' => $a->sub_unit_id];
        }
        if (! $a->is_substitute && $line && $line->variation_id) {
            return ['vid' => (int) $line->variation_id, 'pid' => (int) $line->product_id, 'sub_unit_id' => $line->sub_unit_id];
        }

        return null;
    }

    /** Link an answer (substitute / other product) or a typed line to a product of the business. */
    public static function link(PriceRequest $pr, $what, $id, $variation_id, $sub_unit_id = null)
    {
        if (in_array($pr->status, ['ordered', 'cancelled'], true)) {
            return ['ok' => false, 'errors' => [__('rfq.e_done')]];
        }
        $it = collect((new PurchaseAssistant())->items($pr->business_id, [(int) $variation_id], $pr->location_id ?: 0))->first();
        if (! $it) {
            return ['ok' => false, 'errors' => [__('rfq.e_link_product')]];
        }
        $unit = collect($it['units'])->firstWhere('id', (int) $sub_unit_id) ?: collect($it['units'])->firstWhere('id', $it['unit_id']);
        $uid = $unit ? $unit['id'] : null;
        if ($what === 'line') {
            $line = $pr->lines()->where('id', (int) $id)->first();
            if (! $line || $line->variation_id) {
                return ['ok' => false, 'errors' => [__('rfq.e_link_product')]];
            }
            $line->update(['variation_id' => $it['vid'], 'product_id' => $it['pid'], 'sub_unit_id' => $uid, 'unit_name' => $unit['name'] ?? $line->unit_name]);
        } else {
            $a = PriceRequestAnswer::whereIn('price_request_supplier_id', $pr->suppliers()->pluck('id'))->where('id', (int) $id)->first();
            if (! $a || ! $a->isOffer()) {
                return ['ok' => false, 'errors' => [__('rfq.e_link_product')]];
            }
            $a->update(['variation_id' => $it['vid'], 'product_id' => $it['pid'], 'sub_unit_id' => $uid]);
        }

        return ['ok' => true, 'name' => $it['name'], 'unit' => $unit['name'] ?? ''];
    }

    /** Before ordering: the chosen answers grouped per supplier, and what still blocks (a product to link). */
    public static function plan(PriceRequest $pr)
    {
        $lines = $pr->lines()->get()->keyBy('id');
        $sups = $pr->suppliers()->with(['answers' => fn ($q) => $q->where('awarded', 1)])->get();
        $groups = [];
        $blocks = [];
        foreach ($sups as $s) {
            foreach ($s->answers as $a) {
                $line = $a->price_request_line_id ? ($lines[$a->price_request_line_id] ?? null) : null;
                $prod = self::productFor($a, $line);
                $name = $a->offered_name ?: optional($line)->name;
                if (! $prod) {
                    $blocks[] = ['answer' => $a, 'line' => $line, 'supplier' => $s, 'name' => $name];
                    continue;
                }
                $groups[$s->id]['supplier'] = $s;
                $groups[$s->id]['items'][] = ['answer' => $a, 'line' => $line, 'prod' => $prod, 'name' => $name, 'qty' => (float) $a->award_qty,
                    'price' => (float) $a->unit_price, 'total' => (float) $a->award_qty * (float) $a->unit_price];
            }
        }
        foreach ($groups as $sid => $g) {
            $groups[$sid]['total'] = array_sum(array_column($g['items'], 'total'));
        }

        return ['groups' => $groups, 'blocks' => $blocks];
    }

    /** Make the purchase orders: one per supplier chosen, with the chosen items, quantities and prices. */
    public static function order($user, PriceRequest $pr)
    {
        if (! self::canChoose($pr)) {
            return ['ok' => false, 'errors' => [__('rfq.e_choose_open')]];
        }
        $plan = self::plan($pr);
        if ($plan['blocks']) {
            return ['ok' => false, 'errors' => collect($plan['blocks'])->map(fn ($b) => __('rfq.e_needs_product', ['name' => $b['name']]))->unique()->values()->all()];
        }
        if (! $plan['groups']) {
            return ['ok' => false, 'errors' => [__('rfq.e_nothing_chosen')]];
        }
        if (! $pr->location_id) {
            $loc = DB::table('business_locations')->where('business_id', $pr->business_id)->where('is_active', 1)->orderBy('id')->value('id');
            $pr->location_id = $loc;
        }
        $pu = new ProductUtil();
        $tu = new TransactionUtil();
        $units = DB::table('products')->whereIn('id', collect($plan['groups'])->flatMap(fn ($g) => collect($g['items'])->pluck('prod.pid'))->unique()->all())->pluck('unit_id', 'id');
        $dec = session('currency.decimal_separator') ?: '.';
        $qf = fn ($n) => str_replace('.', $dec, self::qty($n));            // quantities: read with the session's separators
        $pf = fn ($n) => rtrim(rtrim(number_format((float) $n, 6, '.', ''), '0'), '.') ?: '0';   // prices: read with the plain format below
        $plain = (object) ['thousand_separator' => '', 'decimal_separator' => '.'];
        $made = [];

        try {
            DB::transaction(function () use ($user, $pr, $plan, $pu, $tu, $units, $qf, $pf, $plain, &$made) {
                $reqLineIds = [];
                foreach ($plan['groups'] as $sid => $g) {
                    $s = $g['supplier'];
                    $contact_id = $s->contact_id ?: optional(self::contactByPhone($pr->business_id, $s->phone))->id;
                    if ($contact_id && ! $s->contact_id) {
                        $s->update(['contact_id' => $contact_id]);   // already in Contacts (same phone): no second contact
                    }
                    if (! $contact_id) {
                        $res = (new ContactUtil())->createNewContact([
                            'business_id' => $pr->business_id, 'type' => 'supplier', 'name' => $s->name, 'first_name' => $s->name,
                            'supplier_business_name' => null, 'mobile' => $s->phone ?: '', 'email' => $s->email, 'created_by' => $user->id, 'contact_status' => 'active',
                        ]);
                        $contact_id = $res['data']->id ?? null;
                        if (! $contact_id) {
                            throw new \RuntimeException('supplier contact');
                        }
                        $s->update(['contact_id' => $contact_id]);
                    }
                    $ref = $pu->generateReferenceNumber('purchase_order', $pu->setAndGetReferenceCount('purchase_order', $pr->business_id), $pr->business_id);
                    $t = Transaction::create([
                        'business_id' => $pr->business_id, 'location_id' => $pr->location_id, 'type' => 'purchase_order', 'status' => 'ordered',
                        'contact_id' => $contact_id, 'ref_no' => $ref, 'transaction_date' => now(), 'created_by' => $user->id,
                        'total_before_tax' => round($g['total'], 4), 'final_total' => round($g['total'], 4), 'discount_type' => null, 'discount_amount' => 0,
                        'tax_amount' => 0, 'shipping_charges' => 0, 'exchange_rate' => 1,
                        'delivery_date' => $s->delivery_days !== null ? now()->addDays($s->delivery_days) : null,
                        'additional_notes' => __('rfq.po_note', ['ref' => $pr->ref_no]),
                        'purchase_requisition_ids' => $pr->requisition_id ? [$pr->requisition_id] : null,
                    ]);
                    $rows = [];
                    foreach ($g['items'] as $it) {
                        $p = $pf($it['price']);
                        $rows[] = [
                            'product_id' => $it['prod']['pid'], 'variation_id' => $it['prod']['vid'], 'quantity' => $qf($it['qty']),
                            'product_unit_id' => $units[$it['prod']['pid']] ?? null, 'sub_unit_id' => $it['prod']['sub_unit_id'],
                            'pp_without_discount' => $p, 'discount_percent' => '0', 'purchase_price' => $p, 'purchase_price_inc_tax' => $p,
                            'item_tax' => '0', 'purchase_line_tax_id' => null, 'lot_number' => null,
                            'exp_date' => null,   // set below as a plain date (the purchase code reads dates in the business's format)
                            'purchase_requisition_line_id' => ! $it['answer']->is_substitute && $it['line'] ? $it['line']->requisition_line_id : null,
                        ];
                        if (! $it['answer']->is_substitute && $it['line'] && $it['line']->requisition_line_id) {
                            $reqLineIds[] = $it['line']->requisition_line_id;
                        }
                    }
                    $pu->createOrUpdatePurchaseLines($t, $rows, $plain, null);
                    foreach ($g['items'] as $it) {
                        if ($it['answer']->expiry) {
                            DB::table('purchase_lines')->where('transaction_id', $t->id)->where('variation_id', $it['prod']['vid'])
                                ->update(['exp_date' => $it['answer']->expiry->toDateString()]);
                        }
                    }
                    $s->update(['purchase_order_id' => $t->id]);
                    $tu->activityLog($t, 'added');
                    $made[] = ['id' => $t->id, 'ref' => $ref, 'supplier' => $s->name, 'total' => $g['total']];
                }
                if ($pr->requisition_id) {
                    $tu->updatePurchaseOrderStatus([$pr->requisition_id]);
                }
                $pr->update(['status' => 'ordered', 'closed_at' => $pr->closed_at ?: now(), 'location_id' => $pr->location_id]);
            });
        } catch (\Throwable $e) {
            \Log::emergency('Price request order: '.$e->getFile().':'.$e->getLine().' '.$e->getMessage());

            return ['ok' => false, 'errors' => [__('messages.something_went_wrong')]];
        }

        return ['ok' => true, 'orders' => $made];
    }

    // ------------------------------------------------------------------ helpers to fill the list

    /** The lines of a purchase requisition still to order (what was asked minus what is already on an order). */
    public static function fromRequisition($business_id, $req_id)
    {
        $t = Transaction::where('business_id', $business_id)->where('type', 'purchase_requisition')->where('id', (int) $req_id)->first();
        if (! $t) {
            return null;
        }
        $pl = DB::table('purchase_lines')->where('transaction_id', $t->id)->get();
        $items = collect((new PurchaseAssistant())->items($business_id, $pl->pluck('variation_id')->all(), $t->location_id))->keyBy('vid');
        $lines = [];
        foreach ($pl as $l) {
            $left = (float) $l->quantity - (float) $l->po_quantity_purchased;
            $it = $items[$l->variation_id] ?? null;
            if ($left <= 0 || ! $it) {
                continue;
            }
            $lines[] = ['variation_id' => $it['vid'], 'name' => $it['name'], 'units' => $it['units'], 'sub_unit_id' => $it['unit_id'],
                'unit_name' => collect($it['units'])->firstWhere('id', $it['unit_id'])['name'] ?? '', 'quantity' => self::qty($left),
                'requisition_line_id' => $l->id, 'stock' => $it['stock']];
        }

        return ['id' => $t->id, 'ref' => $t->ref_no, 'location_id' => $t->location_id, 'lines' => $lines];
    }

    /** Products at or below their alert quantity at a branch, with a quantity that brings them back to twice the alert. */
    public static function lowStock($business_id, $location_id, $limit = 80)
    {
        $rows = DB::table('variation_location_details as vld')->join('products as p', 'p.id', '=', 'vld.product_id')
            ->join('variations as v', 'v.id', '=', 'vld.variation_id')
            ->where('p.business_id', $business_id)->where('vld.location_id', (int) $location_id)->where('p.enable_stock', 1)->where('p.is_inactive', 0)
            ->whereNull('v.deleted_at')->whereNotNull('p.alert_quantity')->where('p.alert_quantity', '>', 0)
            ->whereRaw('vld.qty_available <= p.alert_quantity')
            ->orderByRaw('vld.qty_available / p.alert_quantity')->limit($limit)
            ->get(['vld.variation_id', 'vld.qty_available', 'p.alert_quantity']);
        $items = collect((new PurchaseAssistant())->items($business_id, $rows->pluck('variation_id')->all(), $location_id))->keyBy('vid');
        $out = [];
        foreach ($rows as $r) {
            $it = $items[$r->variation_id] ?? null;
            if (! $it) {
                continue;
            }
            $want = max(1, ceil((float) $r->alert_quantity * 2 - max(0, (float) $r->qty_available)));
            $out[] = ['variation_id' => $it['vid'], 'name' => $it['name'], 'units' => $it['units'], 'sub_unit_id' => $it['unit_id'],
                'unit_name' => collect($it['units'])->firstWhere('id', $it['unit_id'])['name'] ?? '', 'quantity' => self::qty($want), 'stock' => $it['stock']];
        }

        return $out;
    }

    // ------------------------------------------------------------------ the activity bubble

    public static function bubbleOn($user, $business_id)
    {
        try {
            return $user && self::canSee($user) && self::enabled($business_id)
                && PriceRequest::forBusiness($business_id)->whereIn('status', ['waiting', 'open'])->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function bubble($user, $business_id)
    {
        $items = [];
        $prs = self::scopeFor($user, $business_id)->whereIn('status', ['waiting', 'open'])->orderBy('deadline')->limit(30)->get();
        foreach ($prs as $pr) {
            $label = $pr->title ?: $pr->ref_no;
            if ($pr->status === 'waiting') {
                if (self::canApprove($user)) {
                    $items[] = ['key' => 'rfqa'.$pr->id, 'kind' => 'rfq_approve', 'group' => 'now', 'id' => $pr->id, 'icon' => 'fa-file-signature', 'color' => '#7c3aed',
                        'title' => __('rfq.bub_approve', ['ref' => $pr->ref_no]), 'sub' => $label.' · '.optional($pr->creator)->first_name,
                        'action' => 'link', 'label' => __('rfq.bub_open'), 'url' => url('price-requests/'.$pr->id), 'peek' => __('rfq.bub_peek_approve')];
                }
                continue;
            }
            $new = $pr->suppliers()->whereNotNull('answered_at')->whereNull('seen_at')->get();
            foreach ($new as $s) {
                $items[] = ['key' => 'rfqn'.$s->id.'-'.$s->answered_at->timestamp, 'kind' => 'rfq_answer', 'group' => 'now', 'id' => $s->id, 'icon' => 'fa-file-invoice-dollar',
                    'color' => '#0f766e', 'title' => __($s->status === 'declined' ? 'rfq.bub_declined' : 'rfq.bub_answer', ['name' => $s->name]),
                    'sub' => $pr->ref_no.' · '.$label, 'action' => 'link', 'label' => __('rfq.bub_open'), 'url' => url('price-requests/'.$pr->id.'#compare'),
                    'peek' => __('rfq.bub_peek_answer')];
            }
            if (! $pr->takesAnswers()) {
                $n = $pr->suppliers()->where('status', 'answered')->count();
                $items[] = ['key' => 'rfqc'.$pr->id, 'kind' => 'rfq_choose', 'group' => 'progress', 'id' => $pr->id, 'icon' => 'fa-balance-scale', 'color' => '#b54708',
                    'title' => __('rfq.bub_choose', ['ref' => $pr->ref_no]), 'sub' => $label.' · '.trans_choice('rfq.n_answers', $n, ['n' => $n]),
                    'action' => 'link', 'label' => __('rfq.bub_open'), 'url' => url('price-requests/'.$pr->id.'#compare'), 'peek' => __('rfq.bub_peek_choose')];
            }
        }

        return $items;
    }
}
