<?php

namespace App\Utils;

use App\Business;
use App\PlanQuote;
use App\PlanRequest;
use App\SubscriptionPayment;
use App\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;

/**
 * PosInnova: Business Plus from the first question to the first day of work.
 * request (from the site, from inside a Lite business, or typed by the administrator) -> quotation sent by link or PDF ->
 * the client accepts it and pays (Mobile Money, or cash that the administrator writes down) -> the administrator sets up
 * the business and starts the plan. Money never starts a plan by itself here: a person decides, seeing what was paid.
 */
class PlanQuotes
{
    const NEEDS = ['branches', 'hospital', 'hotel', 'payroll', 'accounting', 'shop', 'offline', 'import', 'training', 'hardware'];

    const VALID_DAYS = 30;

    // ------------------------------------------------------------------ the request

    /** @param array $d validated: name, person, phone, email, city, business_type, branches, users, needs, message */
    public static function ask(array $d, string $lang, string $source = 'page', ?int $business_id = null): PlanRequest
    {
        $d['needs'] = array_values(array_intersect(self::NEEDS, (array) ($d['needs'] ?? [])));
        $d['business_type'] = BusinessTypes::clean($d['business_type'] ?? null);
        $d += ['email' => null, 'city' => null, 'branches' => null, 'users' => null, 'message' => null];
        $d = array_intersect_key($d, array_flip(['name', 'person', 'phone', 'email', 'city', 'business_type', 'branches', 'users', 'needs', 'message']));
        $d['phone_key'] = PlanLevel::phoneKey($d['phone']);
        $d['lang'] = $lang === 'en' ? 'en' : 'fr';
        // sent twice, or completed a little later: one request, with the latest words
        $old = PlanRequest::where('phone_key', $d['phone_key'])->whereIn('status', ['new', 'talking'])->where('created_at', '>', now()->subDays(3))
            ->when($business_id, fn ($q) => $q->where('business_id', $business_id), fn ($q) => $q->whereNull('business_id'))->latest('id')->first();
        if ($old && Str::lower($old->name) === Str::lower($d['name'])) {
            if ($old->message && $d['message'] && ! str_contains($old->message, $d['message'])) {
                $d['message'] = $old->message."\n---\n".$d['message'];
            } elseif ($old->message) {
                unset($d['message']);
            }
            $old->update(array_filter($d, fn ($v) => $v !== null && $v !== []) + ['seen_at' => null]);

            return $old;
        }

        return PlanRequest::create($d + ['source' => $source, 'business_id' => $business_id, 'status' => 'new']);
    }

    // ------------------------------------------------------------------ the quotation

    /** A clean list of lines out of a form. */
    public static function lines($raw): array
    {
        $out = [];
        foreach ((array) $raw as $l) {
            $what = Str::limit(trim((string) ($l['what'] ?? '')), 180, '');
            if ($what === '') {
                continue;
            }
            $out[] = ['what' => $what, 'qty' => max(1, (int) self::num($l['qty'] ?? 1)), 'price' => self::num($l['price'] ?? 0), 'every' => ($l['every'] ?? '') === 'period' ? 'period' : 'once'];
        }

        return array_slice($out, 0, 30);
    }

    /** "150 000", "150,000", "150000" (whole francs) */
    public static function num($v): float
    {
        $v = trim((string) $v);
        if (! SubscriptionPay::francs()) {
            return max(0, (float) str_replace([' ', ','], '', $v));
        }

        return (float) preg_replace('/\D/', '', preg_replace('/[.,]\d{1,2}$/', '', $v));
    }

    /** @return array{once:float, period:float, discount:float, total:float} */
    public static function sums(array $lines, float $discount = 0): array
    {
        $s = ['once' => 0.0, 'period' => 0.0];
        foreach ($lines as $l) {
            $s[$l['every']] += $l['qty'] * $l['price'];
        }
        $discount = min($s['once'] + $s['period'], max(0, $discount));

        return $s + ['discount' => $discount, 'total' => $s['once'] + $s['period'] - $discount];
    }

    /** The administrator writes or changes a quotation. One that was answered is never changed: a new one is written. */
    public static function write(PlanRequest $r, array $in, User $by, ?PlanQuote $q = null): PlanQuote
    {
        if ($q && ! in_array($q->status, ['draft', 'sent'], true)) {
            throw new PlanQuoteException(__('plans.q_locked'));
        }
        $lines = self::lines($in['lines'] ?? []);
        if (! $lines) {
            throw new PlanQuoteException(__('plans.q_no_lines'));
        }
        $s = self::sums($lines, self::num($in['discount'] ?? 0));
        $first = trim((string) ($in['first_payment'] ?? '')) === '' ? null : self::num($in['first_payment']);
        try {
            $until = \Carbon::createFromFormat('Y-m-d', (string) ($in['valid_until'] ?? ''))->startOfDay();
        } catch (\Throwable $e) {
            $until = \Carbon::today()->addDays(self::VALID_DAYS);
        }
        if ($until->lt(\Carbon::today())) {
            throw new PlanQuoteException(__('plans.q_past'));
        }
        $data = [
            'lines' => $lines, 'interval' => ($in['interval'] ?? '') === 'months' ? 'months' : 'years', 'discount' => $s['discount'], 'total' => $s['total'], 'renewal' => $s['period'],
            'first_payment' => $first !== null && $first < $s['total'] ? $first : null, 'branches' => max(0, (int) ($in['branches'] ?? 0)), 'users' => max(0, (int) ($in['users'] ?? 0)),
            'modules' => array_values(array_intersect(PlanLevel::PLUS_MODULES, (array) ($in['modules'] ?? []))), 'note' => Str::limit(trim((string) ($in['note'] ?? '')), 3000, '') ?: null,
            'lang' => ($in['lang'] ?? $r->lang) === 'en' ? 'en' : 'fr', 'valid_until' => $until->toDateString(),
        ];
        if ($q) {
            $q->update($data);

            return $q;
        }

        return Cache::lock('plan_quote_number', 10)->block(8, function () use ($r, $data, $by) {
            $head = 'Q'.now()->format('Y').'-';
            $last = PlanQuote::where('number', 'like', $head.'%')->orderByDesc('id')->value('number');

            return PlanQuote::create($data + ['request_id' => $r->id, 'number' => $head.str_pad((string) ((int) substr((string) $last, strlen($head)) + 1), 4, '0', STR_PAD_LEFT),
                'token' => Str::lower(Str::random(32)), 'status' => 'draft', 'created_by' => $by->id]);
        });
    }

    /** From now on the client can open it. An older one still waiting for an answer is replaced. */
    public static function send(PlanQuote $q): void
    {
        if (! in_array($q->status, ['draft', 'sent'], true)) {
            throw new PlanQuoteException(__('plans.q_locked'));
        }
        DB::transaction(function () use ($q) {
            PlanQuote::where('request_id', $q->request_id)->where('id', '!=', $q->id)->where('status', 'sent')->update(['status' => 'replaced']);
            $q->update(['status' => 'sent', 'sent_at' => now()]);
            PlanRequest::whereKey($q->request_id)->whereIn('status', ['new', 'talking', 'lost'])->update(['status' => 'quoted']);
        });
    }

    public static function whatsapp(PlanQuote $q): string
    {
        $r = $q->request;
        $text = __('plans.wa_quote', ['person' => $r->person, 'business' => $r->name, 'number' => $q->number, 'url' => $q->url().'?lang='.$q->lang], $q->lang);

        return 'https://wa.me/'.self::waNumber($r->phone).'?text='.rawurlencode($text);
    }

    /** 677 00 11 22 -> 237677001122 */
    public static function waNumber($phone): string
    {
        $n = ltrim(preg_replace('/\D+/', '', (string) $phone), '0');

        return strlen($n) === 9 ? '237'.$n : $n;
    }

    // ------------------------------------------------------------------ the client's answer

    /** @return ?string why it cannot be answered any more */
    public static function closed(PlanQuote $q): ?string
    {
        if ($q->expired()) {
            return __('plans.q_expired', ['date' => $q->valid_until->format('d/m/Y')]);
        }

        return $q->status === 'sent' ? null : __('plans.q_closed_'.(in_array($q->status, ['accepted', 'declined', 'replaced'], true) ? $q->status : 'draft'));
    }

    public static function answer(PlanQuote $quote, bool $yes, string $name, ?string $note = null): PlanQuote
    {
        return DB::transaction(function () use ($quote, $yes, $name, $note) {
            $q = PlanQuote::whereKey($quote->id)->lockForUpdate()->first();
            if ($why = self::closed($q)) {
                throw new PlanQuoteException($why);
            }
            $q->update(['status' => $yes ? 'accepted' : 'declined', 'answered_at' => now(), 'answered_by' => Str::limit(trim($name), 110, ''), 'answer_note' => Str::limit(trim((string) $note), 480, '') ?: null]);
            PlanRequest::whereKey($q->request_id)->update(['status' => $yes ? 'won' : 'talking', 'seen_at' => null]);

            return $q;
        });
    }

    /** Cash, bank transfer, or Mobile Money received outside the page: written down by the administrator. */
    public static function payByHand(PlanQuote $quote, float $amount, string $medium, ?string $note, User $by): SubscriptionPayment
    {
        return DB::transaction(function () use ($quote, $amount, $medium, $note, $by) {
            $q = PlanQuote::whereKey($quote->id)->lockForUpdate()->first();
            if ($q->status !== 'accepted') {
                throw new PlanQuoteException(__('plans.pay_not_accepted'));
            }
            if ($amount <= 0 || $amount > $q->left() + 0.01) {
                throw new PlanQuoteException(__('plans.pay_wrong', ['left' => SubscriptionPay::money($q->left())]));
            }

            return SubscriptionPayment::create(['quote_id' => $q->id, 'user_id' => $by->id, 'environment' => 'hand', 'external_id' => 'hand'.$q->id.'-'.Str::lower(Str::random(12)),
                'original_price' => $amount, 'price' => $amount, 'fee' => 0, 'amount' => (int) round($amount), 'received' => (int) round($amount), 'status' => 'successful',
                'medium' => in_array($medium, ['cash', 'bank', 'momo'], true) ? $medium : 'cash', 'reason' => Str::limit(trim((string) $note), 240, '') ?: null, 'paid_at' => now()]);
        });
    }

    // ------------------------------------------------------------------ the plan

    /** What a Lite business has paid and will not use when it moves up today: offered as a discount. */
    public static function unusedLite($business_id): float
    {
        $sum = 0.0;
        foreach (Subscription::where('business_id', $business_id)->approved()->whereDate('end_date', '>=', \Carbon::today())->where('package_price', '>', 0)->get() as $s) {
            if (PlanLevel::ofSubscription($s) !== PlanLevel::LITE || ! $s->start_date || ! $s->end_date) {
                continue;
            }
            $all = max(1, $s->start_date->diffInDays($s->end_date));
            $left = $s->start_date->gt(\Carbon::today()) ? $all : min($all, \Carbon::today()->diffInDays($s->end_date));
            $sum += (float) $s->package_price * $left / $all;
        }

        return floor($sum);
    }

    /**
     * The administrator starts Business Plus: a private plan at the quotation's price, from today. What was running
     * (Lite, or an older plan) ends yesterday; nothing of the business's data moves.
     */
    public static function start(PlanQuote $quote, Business $b, User $by): Subscription
    {
        return DB::transaction(function () use ($quote, $b, $by) {
            $q = PlanQuote::whereKey($quote->id)->lockForUpdate()->first();
            if ($q->status !== 'accepted') {
                throw new PlanQuoteException(__('plans.start_not_accepted'));
            }
            if ($q->subscription_id) {
                throw new PlanQuoteException(__('plans.start_done'));
            }
            $package = Package::create([
                'name' => 'Business Plus', 'level' => PlanLevel::PLUS, 'description' => $q->number, 'location_count' => $q->branches, 'user_count' => $q->users, 'product_count' => 0,
                'invoice_count' => 0, 'interval' => $q->interval, 'interval_count' => 1, 'trial_days' => 0, 'price' => $q->renewal, 'created_by' => $by->id, 'sort_order' => 0,
                // nothing to pay every year: nobody can renew it alone for 0
                'is_active' => $q->renewal > 0 ? 1 : 0, 'mark_package_as_popular' => 0, 'is_private' => 0, 'is_one_time' => 0, 'businesses' => json_encode([(string) $b->id]),
            ]);
            $yesterday = \Carbon::yesterday()->toDateString();
            foreach (Subscription::where('business_id', $b->id)->approved()->whereDate('end_date', '>=', \Carbon::today())->get() as $old) {
                $old->update($old->start_date && $old->start_date->gt(\Carbon::today()) ? ['status' => 'declined'] : ['end_date' => $yesterday]);
            }
            $start = \Carbon::today();
            $end = $q->interval === 'months' ? $start->copy()->addMonthNoOverflow() : $start->copy()->addYear();
            $s = Subscription::create([
                'business_id' => $b->id, 'package_id' => $package->id, 'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'trial_end_date' => null,
                'package_price' => $q->renewal, 'original_price' => $q->renewal, 'package_details' => PlanLevel::details($package), 'created_id' => $by->id, 'paid_via' => 'quotation',
                'payment_transaction_id' => $q->number, 'status' => 'approved',
            ]);
            // saving the subscription made the business Plus: now its features
            $b = Business::find($b->id);
            $b->enabled_modules = array_values(array_unique(array_merge((array) $b->enabled_modules, (array) $q->modules)));
            $b->save();
            PlanLevel::refreshSessions($b->id);
            $q->update(['package_id' => $package->id, 'subscription_id' => $s->id]);
            PlanRequest::whereKey($q->request_id)->update(['status' => 'live', 'business_id' => $b->id]);

            return $s;
        });
    }

    // ------------------------------------------------------------------ what waits for the administrator

    /** @return array{new:int, won:int} */
    public static function waiting(): array
    {
        return ['new' => PlanRequest::where('status', 'new')->count(), 'won' => PlanRequest::where('status', 'won')->count()];
    }
}
