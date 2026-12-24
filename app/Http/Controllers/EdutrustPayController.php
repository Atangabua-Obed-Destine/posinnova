<?php

namespace App\Http\Controllers;

use App\EdutrustPay\Filer;
use App\EdutrustPay\Models\Outbox;
use App\EdutrustPay\Models\Setting;
use App\EdutrustPay\OutboxService;
use App\EdutrustPay\SchedulerPulse;
use App\EdutrustPay\Settings;
use App\EdutrustPay\Trade\Sender;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Settings, Diocesan console: this business's connection to its body's
 * EdutrustPay console (address, institution reference, key id, secret), a
 * test, "send now", and what was sent. Business Admins only.
 */
class EdutrustPayController extends Controller
{
    public static function allowed(): bool
    {
        $u = auth()->user();
        if (! $u) {
            return false;
        }

        return $u->can('superadmin') || $u->can('edutrustpay.manage')
            || $u->hasRole('Admin#'.request()->session()->get('user.business_id'));
    }

    /** A shop reports to its owner, not to a diocese: until its console says it does not follow shops (contract 1.11), the page speaks to an owner. */
    public static function forOwner(int $bid): bool
    {
        try {
            return Sender::isShop($bid) && Setting::forBusiness($bid)->group_state !== 'unsupported';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** The page's words, for an owner or for a diocese. */
    public static function word(int $bid, string $key, array $with = []): string
    {
        return __('edutrustpay.'.(self::forOwner($bid) && trans()->has('edutrustpay.shop_'.$key) ? 'shop_' : '').$key, $with);
    }

    private function bid(): int
    {
        abort_unless(self::allowed(), 403, __('messages.unauthorized_action'));

        return (int) request()->session()->get('user.business_id');
    }

    public function index()
    {
        $bid = $this->bid();
        $setting = Setting::forBusiness($bid);
        $hasLedger = DB::table('chart_of_accounts')->where('business_id', $bid)->exists();
        $items = Outbox::where('business_id', $bid)->orderByDesc('id')->limit(30)->get();
        $failed = Outbox::where('business_id', $bid)->where('status', Outbox::FAILED)->count();
        $pending = Outbox::where('business_id', $bid)->where('status', Outbox::PENDING)->count();

        return view('edutrustpay.index', [
            'setting' => $setting,
            'hasLedger' => $hasLedger,
            'items' => $items,
            'failed' => $failed,
            'pending' => $pending,
            'scheduler' => SchedulerPulse::state(),
            'schedulerSeen' => SchedulerPulse::lastSeen(),
            'defaultEndpoint' => config('edutrustpay.default_endpoint'),
            'months' => self::sendMonths($bid),
            'owner' => self::forOwner($bid),
            'w' => fn (string $key, array $with = []) => self::word($bid, $key, $with),
        ]);
    }

    public function update(Request $request)
    {
        $bid = $this->bid();
        $data = $request->validate([
            'endpoint' => ['required', 'url', 'max:191'],
            'institution_ref' => ['required', 'string', 'max:64', 'regex:/^[0-9a-fA-F-]{36}$/'],
            'key_id' => ['required', 'string', 'max:120'],
            'secret' => ['nullable', 'string', 'min:16', 'max:500'],
        ], [
            'institution_ref.regex' => __('edutrustpay.ref_format'),
        ]);
        $setting = Setting::forBusiness($bid);
        if (! $setting->hasSecret() && blank($data['secret'] ?? null)) {
            return back()->withInput()->withErrors(['secret' => __('edutrustpay.secret_required')]);
        }
        $setting->fill([
            'endpoint' => rtrim(trim($data['endpoint']), '/'),
            'institution_ref' => strtolower(trim($data['institution_ref'])),
            'key_id' => trim($data['key_id']),
            'enabled' => $request->boolean('enabled'),
            'updated_by' => auth()->id(),
        ]);
        if (filled($data['secret'] ?? null)) {
            $setting->secret_ciphertext = trim($data['secret']);
        }
        if ($setting->isDirty(['endpoint', 'institution_ref'])) { // another console, or another place on it: everything is asked and sent afresh
            $setting->forceFill(['group_state' => null, 'group_checked_at' => null, 'sisters' => null, 'trade_hash' => null, 'trade_sent_at' => null, 'trade_full_on' => null, 'trade_backfilled_on' => null, 'stock_hash' => null, 'stock_sent_at' => null]);
        }
        $setting->save();

        return redirect()->action([self::class, 'index'])->with('status', ['success' => 1, 'msg' => self::word($bid, 'saved')]);
    }

    /** Sends a signed heartbeat: proves the address, the key and the clock in one go. */
    public function test(Filer $filer, OutboxService $outbox)
    {
        $bid = $this->bid();
        $setting = Setting::forBusiness($bid);
        if (! $setting->isConfigured()) {
            return back()->with('status', ['success' => 0, 'msg' => __('edutrustpay.not_configured')]);
        }
        $item = $filer->heartbeat($bid);
        $outcome = $outbox->deliver($item);
        $item->refresh();
        $ok = $outcome === 'delivered';
        $message = $ok ? __('edutrustpay.test_ok') : __('edutrustpay.test_failed', ['why' => $this->why($item)]);
        $setting->forceFill(['last_tested_at' => now(), 'last_test_ok' => $ok, 'last_test_message' => mb_substr($message, 0, 500)])->save();

        return back()->with('status', ['success' => $ok ? 1 : 0, 'msg' => $message]);
    }

    /** Files the last three months now and delivers them. */
    public function sendNow(\Illuminate\Http\Request $request, Filer $filer, OutboxService $outbox)
    {
        $bid = $this->bid();
        if (! Settings::isReporting($bid)) {
            return back()->with('status', ['success' => 0, 'msg' => self::word($bid, 'not_on')]);
        }
        // a shop: its days, its stock and the news from the other shops, whatever its accounts
        $shop = Sender::isShop($bid) ? (app(Sender::class)->run($bid, true)['sent'] ?? null) : null;
        if (! DB::table('chart_of_accounts')->where('business_id', $bid)->exists()) {
            if ($shop) {
                return back()->with('status', ['success' => $shop['failed'] ? 0 : 1, 'msg' => __('edutrustpay.sent_summary', ['delivered' => $shop['delivered'], 'waiting' => $shop['deferred'], 'failed' => $shop['failed']])]);
            }
            return back()->with('status', ['success' => 0, 'msg' => __('edutrustpay.no_ledger')]);
        }
        // PosInnova (safety step 2): a finished month whose health reports nobody confirmed goes without them
        $warnings = self::unconfirmedReports($bid);
        if (! \App\Utils\Unusual::cleared($request, $warnings)) {
            return \App\Utils\Unusual::ask($warnings, '#etp_send_form', [], __('edutrustpay.w_title'), __('edutrustpay.w_intro'), action([self::class, 'index']));
        }
        \App\Utils\Unusual::record($bid, 'console_send', implode(' ', self::sendMonths($bid)), $warnings, $request->input('unusual_reason'));
        $problems = [];
        foreach (self::sendMonths($bid) as $period) {
            foreach ($filer->file($bid, $period) as $kind => $r) {
                if (in_array($r['status'], ['error', 'invalid'], true)) {
                    $problems[] = $period.' '.__('edutrustpay.kind_'.$kind).': '.($r['note'] ?? $r['status']);
                }
            }
        }
        $res = $outbox->flush($bid);
        foreach ($shop ?? [] as $k => $n) {
            $res[$k] += $n;
        }
        $msg = __('edutrustpay.sent_summary', ['delivered' => $res['delivered'], 'waiting' => $res['deferred'], 'failed' => $res['failed']]);
        if ($problems) {
            $msg .= ' '.implode(' · ', array_slice($problems, 0, 3));
        }

        return back()->with('status', ['success' => ($problems || $res['failed']) ? 0 : 1, 'msg' => $msg]);
    }

    /**
     * PosInnova (safety step 2): the finished months about to be sent whose health reports (lists served by the
     * console) were not confirmed: they are left out of the report, and the diocese sees "not reported".
     */
    public static function unconfirmedReports(int $bid): array
    {
        $cat = \App\EdutrustPay\Indicators\Catalogue::forBusiness($bid);
        if (! $cat || ! str_starts_with((string) ($cat['catalogue_version'] ?? ''), 'sha256:')) {
            return [];
        }
        $out = [];
        foreach (self::sendMonths($bid) as $period) {
            if ($period >= now()->format('Y-m')) {
                continue; // the month under way is provisional
            }
            $done = DB::table('health_indicator_confirmations')->where('business_id', $bid)->where('period', $period)->pluck('dataset')->all();
            $missing = array_values(array_diff(array_column($cat['datasets'], 'code'), $done));
            if ($missing) {
                $month = \Carbon\Carbon::createFromFormat('!Y-m', $period)->translatedFormat('F Y');
                $out[] = \App\Utils\Unusual::warning('unconfirmed:'.$period.':'.implode(',', $missing), __('edutrustpay.w_unconfirmed', ['month' => $month, 'lists' => implode(', ', $missing)]));
            }
        }

        return $out;
    }

    /**
     * What "Send now" sends: the last three complete months and the month under way
     * (provisional), leaving out months before the business started.
     */
    public static function sendMonths(int $bid): array
    {
        $first = app(Filer::class)->firstMonth($bid);

        return array_values(array_filter(array_merge(Filer::lastMonths(3), [now()->format('Y-m')]), fn ($m) => $m >= $first));
    }

    /** Puts failed items back in the queue (after the cause is fixed). */
    public function retry(OutboxService $outbox)
    {
        $bid = $this->bid();
        Outbox::where('business_id', $bid)->where('status', Outbox::FAILED)
            ->update(['status' => Outbox::PENDING, 'attempts' => 0, 'next_attempt_at' => null]);
        $res = $outbox->flush($bid);

        return back()->with('status', ['success' => $res['failed'] ? 0 : 1, 'msg' => __('edutrustpay.sent_summary', ['delivered' => $res['delivered'], 'waiting' => $res['deferred'], 'failed' => $res['failed']])]);
    }

    /** A plain reason from the console's answer. */
    public function why(Outbox $item): string
    {
        if ($item->last_status_code === null) {
            return __('edutrustpay.why_network');
        }
        $body = json_decode((string) $item->last_response, true);
        $code = is_array($body) ? ($body['error'] ?? $body['code'] ?? $body['message'] ?? null) : null;
        $known = ['missing_credentials', 'stale_timestamp', 'invalid_signature', 'institution_inactive', 'institution_mismatch', 'sequence_conflict', 'unsupported_contract_version', 'invalid_payload'];
        if (is_string($code) && in_array($code, $known, true)) {
            return __('edutrustpay.why_'.$code);
        }

        return 'HTTP '.$item->last_status_code.($code && is_string($code) ? ' — '.mb_substr($code, 0, 120) : '');
    }
}
