<?php

namespace App\Http\Controllers;

use App\Business;
use App\Utils\Ai\AiSettings;
use App\Utils\Ai\BusinessAssistant;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: the AI assistant — the questions asked from the activity bubble and the "Explain with AI" buttons
 * (ask), and the superadmin's screen: on / off, the services (Gemini, Grok) with their keys, models and order,
 * the daily limits, a test of each service, and the usage; and each business with its own key.
 */
class AiAssistantController extends Controller
{
    const TABS = ['all', 'waiting', 'own', 'common', 'off'];

    public function ask(Request $request)
    {
        $bid = (int) $request->session()->get('user.business_id');
        $history = array_slice(array_values(array_filter(array_map(fn ($h) => is_array($h) ? ['q' => (string) ($h['q'] ?? ''), 'a' => (string) ($h['a'] ?? '')] : null,
            (array) $request->input('history', [])))), -3);
        $r = (new BusinessAssistant())->ask(auth()->user(), $bid, (string) $request->input('question'), mb_substr((string) $request->input('page'), 0, 80) ?: null,
            ['q' => (string) $request->input('prev_q'), 'a' => (string) $request->input('prev_a')], mb_substr((string) $request->input('url'), 0, 500) ?: null, $history);
        if (! $r['ok']) {
            $r['message'] = __('ai.err_' . ($r['error'] ?? 'busy'));
        }

        return response()->json($r);
    }

    // ------------------------------------------------------------------ superadmin

    public function settings(Request $request)
    {
        $s = AiSettings::all();
        $show = in_array($request->input('show'), self::TABS, true) ? $request->input('show') : 'all';
        $find = mb_substr(trim((string) $request->input('q')), 0, 80);
        $today = Carbon::today();
        $usage = [
            'today' => DB::table('ai_questions')->where('created_at', '>=', $today)->count(),
            'today_ok' => DB::table('ai_questions')->where('created_at', '>=', $today)->where('ok', 1)->count(),
            'month' => DB::table('ai_questions')->where('created_at', '>=', $today->copy()->startOfMonth())->count(),
            'by_business' => DB::table('ai_questions as q')->leftJoin('business as b', 'b.id', '=', 'q.business_id')
                ->where('q.created_at', '>=', $today->copy()->subDays(29))->groupBy('q.business_id', 'b.name')
                ->selectRaw('b.name, COUNT(*) n, SUM(q.ok) ok')->orderByDesc('n')->limit(10)->get(),
            'by_provider' => DB::table('ai_questions')->where('created_at', '>=', $today->copy()->subDays(29))->where('ok', 1)->groupBy('provider')
                ->selectRaw('provider, COUNT(*) n, ROUND(AVG(ms)) ms')->get(),
            'errors' => DB::table('ai_questions')->where('ok', 0)->orderByDesc('id')->limit(8)->get(['created_at', 'error']),
        ];

        return view('ai.settings', ['s' => $s, 'usage' => $usage, 'show' => $show, 'find' => $find, 'rows' => $this->businesses($show, $find), 'n_waiting' => AiSettings::waiting()->count(), 'policy' => AiSettings::policy()]);
    }

    /** The businesses with the state of their key; the newest first. */
    private function businesses($show, $find)
    {
        $policy = AiSettings::policy();
        $q = DB::table('business as b')->leftJoin('ai_business_keys as k', 'k.business_id', '=', 'b.id')
            ->select('b.id', 'b.name', 'b.plan_level', 'k.mode', 'k.gemini_key', 'k.grok_key', 'k.check_ok')
            ->selectSub(DB::table('ai_questions as q')->whereColumn('q.business_id', 'b.id')->where('q.created_at', '>=', Carbon::today()->subDays(29))->selectRaw('COUNT(*)'), 'used');
        if ($find !== '') {
            $q->where('b.name', 'like', '%'.addcslashes($find, '%_\\').'%');
        }
        if ($show === 'waiting') {
            $q->whereIn('b.id', AiSettings::waiting()->pluck('b.id'));
        } elseif ($show !== 'all') {
            $q->where(fn ($w) => $show === $policy ? $w->where('k.mode', $show)->orWhereNull('k.mode') : $w->where('k.mode', $show));
        }
        $common = AiSettings::ready();
        $rows = $q->orderByDesc('b.id')->paginate(20)->withQueryString();
        foreach ($rows as $b) {
            $b->state = self::state($b, $policy, $common);
            unset($b->gemini_key, $b->grok_key);
        }

        return $rows;
    }

    private static function state($k, $policy, $common_ready)
    {
        $mode = $k->mode ?? $policy;
        if ($mode !== 'own') {
            return $mode === 'off' ? 'off' : ($common_ready ? 'common' : 'common_none');
        }
        if (empty($k->gemini_key) && empty($k->grok_key)) {
            return 'waiting';
        }

        return (string) ($k->check_ok ?? '1') === '0' ? 'refused' : 'ready';
    }

    /** One business: its key, its limits, what it asked. */
    public function business($id)
    {
        $biz = Business::findOrFail($id);
        $row = AiSettings::row($biz->id);
        $platform = AiSettings::all();
        $today = Carbon::today();
        $asked = fn () => DB::table('ai_questions')->where('business_id', $biz->id);

        return view('ai.business', ['biz' => $biz, 'row' => $row, 'mode' => AiSettings::mode($biz->id), 's' => AiSettings::forBusiness($biz->id), 'platform' => $platform,
            'common' => collect($platform['providers'])->pluck('model', 'name'), 'common_ready' => AiSettings::ready(), 'biz_off' => BusinessAssistant::businessOff($biz->id),
            'state' => self::state($row ?: (object) ['mode' => null], AiSettings::policy(), AiSettings::ready()),
            'use' => ['today' => $asked()->where('created_at', '>=', $today)->count(), 'today_ok' => $asked()->where('created_at', '>=', $today)->where('ok', 1)->count(),
                'month' => $asked()->where('created_at', '>=', $today->copy()->startOfMonth())->count(), 'errors' => $asked()->where('ok', 0)->orderByDesc('id')->limit(5)->get(['created_at', 'error'])]]);
    }

    /** Saves what was decided and tries the key at once: the answer says whether the assistant works. */
    public function saveBusiness(Request $request, $id)
    {
        $biz = Business::findOrFail($id);
        $request->validate(['mode' => 'required|in:own,common,off', 'gemini_key' => 'nullable|string|max:300', 'grok_key' => 'nullable|string|max:300',
            'per_user_daily' => 'nullable|integer|min:1|max:500', 'per_business_daily' => 'nullable|integer|min:1|max:10000']);
        $v = ['mode' => $request->input('mode'), 'per_user_daily' => $request->input('per_user_daily') ?: null, 'per_business_daily' => $request->input('per_business_daily') ?: null];
        foreach (array_keys(AiSettings::PROVIDERS) as $name) {
            $v[$name . '_model'] = mb_substr(trim((string) $request->input($name . '_model')), 0, 60) ?: null;
            $key = trim((string) $request->input($name . '_key'));
            if ($key !== '') {
                $v[$name . '_key'] = $key;
            } elseif ($request->boolean($name . '_key_clear')) {
                $v[$name . '_key'] = '';
            }
        }
        AiSettings::saveBusiness($biz->id, $v + ['checked_at' => null, 'check_ok' => null, 'check_error' => null], auth()->id());

        $back = redirect()->action([self::class, 'business'], [$biz->id]);
        if ($v['mode'] !== 'own') {
            return $back->with('status', ['success' => 1, 'msg' => __('ai.b_done_' . $v['mode'], ['name' => $biz->name])]);
        }
        $keys = array_values(array_filter(AiSettings::forBusiness($biz->id)['providers'], fn ($p) => $p['key'] !== ''));
        if (! $keys) {
            return $back->with('status', ['success' => 1, 'msg' => __('ai.b_done_waiting', ['name' => $biz->name])]);
        }
        $ok = null;
        $bad = [];
        foreach ($keys as $p) {
            $r = AiSettings::check($p);
            if ($r['ok']) {
                $ok = $ok ?: $r['msg'];
            } else {
                $bad[] = $r['msg'];
            }
        }
        // one service that answers is enough; what the other said is kept
        AiSettings::saveBusiness($biz->id, ['checked_at' => now(), 'check_ok' => $ok ? 1 : 0, 'check_error' => $bad ? mb_substr(implode(' | ', $bad), 0, 255) : null], auth()->id());

        return $back->with('status', $ok ? ['success' => 1, 'msg' => __('ai.b_done_own', ['name' => $biz->name])] : ['success' => 0, 'msg' => __('ai.b_done_bad')]);
    }

    public function saveSettings(Request $request)
    {
        AiSettings::set('enabled', $request->boolean('enabled') ? 1 : 0);
        AiSettings::set('per_user_daily', max(1, min(500, (int) $request->input('per_user_daily', AiSettings::PER_USER_DAILY))));
        AiSettings::set('per_business_daily', max(5, min(10000, (int) $request->input('per_business_daily', AiSettings::PER_BUSINESS_DAILY))));
        $order = $request->input('first') === 'grok' ? 'grok,gemini' : 'gemini,grok';
        AiSettings::set('order', $order);
        if (in_array($request->input('new_businesses'), ['own', 'common'], true)) {
            AiSettings::set('new', $request->input('new_businesses'));
        }
        foreach (array_keys(AiSettings::PROVIDERS) as $name) {
            AiSettings::set($name . '_enabled', $request->boolean($name . '_enabled') ? 1 : 0);
            AiSettings::set($name . '_model', mb_substr(trim((string) $request->input($name . '_model')), 0, 60));
            $key = trim((string) $request->input($name . '_key'));
            if ($request->boolean($name . '_key_clear')) {
                AiSettings::setKey($name, '');
            } elseif ($key !== '') {
                AiSettings::setKey($name, $key);
            }
        }

        return redirect()->action([self::class, 'settings'])->with('status', ['success' => 1, 'msg' => __('ai.saved')]);
    }

    /** Ask one service to say OK: proves the key and the model. */
    public function test(Request $request)
    {
        $name = $request->input('provider') === 'grok' ? 'grok' : 'gemini';
        $p = collect(AiSettings::all()['providers'])->firstWhere('name', $name);

        return response()->json(AiSettings::check($p));
    }
}
