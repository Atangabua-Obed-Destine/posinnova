<?php

namespace App\Http\Controllers;

use App\Utils\Ai\AiSettings;
use App\Utils\Ai\BusinessAssistant;
use App\Utils\Ai\ProviderUnavailable;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: the AI assistant — the questions asked from the activity bubble and the "Explain with AI" buttons
 * (ask), and the superadmin's screen: on / off, the services (Gemini, Grok) with their keys, models and order,
 * the daily limits, a test of each service, and the usage.
 */
class AiAssistantController extends Controller
{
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

    public function settings()
    {
        $s = AiSettings::all();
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

        return view('ai.settings', ['s' => $s, 'usage' => $usage]);
    }

    public function saveSettings(Request $request)
    {
        AiSettings::set('enabled', $request->boolean('enabled') ? 1 : 0);
        AiSettings::set('per_user_daily', max(1, min(500, (int) $request->input('per_user_daily', AiSettings::PER_USER_DAILY))));
        AiSettings::set('per_business_daily', max(5, min(10000, (int) $request->input('per_business_daily', AiSettings::PER_BUSINESS_DAILY))));
        $order = $request->input('first') === 'grok' ? 'grok,gemini' : 'gemini,grok';
        AiSettings::set('order', $order);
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
        $t = microtime(true);
        try {
            $text = AiSettings::client($name)->complete('Reply with JSON only: {"answer": "OK"}', 'Say OK.', $p['key'], $p['model']);
            $out = BusinessAssistant::parse($text);

            return response()->json(['ok' => true, 'msg' => __('ai.test_ok', ['service' => $p['label'], 'ms' => (int) ((microtime(true) - $t) * 1000), 'answer' => mb_substr($out['answer'], 0, 40)])]);
        } catch (ProviderUnavailable $e) {
            return response()->json(['ok' => false, 'msg' => $e->getMessage()]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'msg' => mb_substr($e->getMessage(), 0, 200)]);
        }
    }
}
