<?php

namespace App\Utils\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Google Gemini (generateContent), asked for a JSON answer — the same client as E-Ride's assistant.
 *
 * Free-tier traffic is the first Google turns away when a model is overloaded (503), so one busy model does not
 * silence the assistant: it tries the chosen model, then light stable models, inside one time budget. The model
 * that answered last goes first; a model that just failed rests for a minute.
 */
class GeminiClient implements ChatProvider
{
    const BACKUP_MODELS = ['gemini-3.5-flash-lite', 'gemini-2.5-flash-lite'];

    const BUDGET_SECONDS = 25;

    const TRY_SECONDS = 15;

    const GOOD = 'pi_ai_gemini_good';

    const REST = 'pi_ai_gemini_rest_';

    const REFUSED = 'pi_ai_gemini_refused_';

    public function complete(string $system, string $user, string $key, string $model): string
    {
        if ($key === '') {
            throw new ProviderUnavailable('Gemini: no API key', 1800);
        }
        $deadline = microtime(true) + self::BUDGET_SECONDS;
        $first = null;
        $models = $this->order($model);
        for ($pass = 0; $pass < 2 && $models; $pass++) {
            if ($pass > 0) {
                usleep(700000);
            }
            foreach ($models as $i => $m) {
                $left = (int) floor($deadline - microtime(true));
                if ($left < 4) {
                    break 2;
                }
                try {
                    $text = $this->once($system, $user, $key, $m, min(self::TRY_SECONDS, $left));
                    Cache::put(self::GOOD, $m, 600);

                    return $text;
                } catch (ProviderUnavailable $e) {
                    if (! $e->busy) {
                        // a refused backup (unknown model) is skipped; a refused key or quota stops here
                        if ($m !== $model && str_contains($e->getMessage(), 'request refused')) {
                            Cache::put(self::REFUSED . $m, true, 3600);
                            unset($models[$i]);

                            continue;
                        }
                        throw $e;
                    }
                    Cache::put(self::REST . $m, true, 60);
                    $first = $first ?: $e;
                }
            }
        }
        $e = new ProviderUnavailable($first ? $first->getMessage() : 'Gemini: all models resting', 8);
        $e->busy = true;
        throw $e;
    }

    protected function order(string $model): array
    {
        $models = array_values(array_unique(array_merge([$model], self::BACKUP_MODELS)));
        $models = array_values(array_filter($models, fn ($m) => $m === $model || ! Cache::has(self::REFUSED . $m)));
        $good = Cache::get(self::GOOD);
        if ($good && in_array($good, $models, true)) {
            $models = array_values(array_unique(array_merge([$good], $models)));
        }
        $awake = array_values(array_filter($models, fn ($m) => ! Cache::has(self::REST . $m)));
        $resting = array_values(array_filter($models, fn ($m) => Cache::has(self::REST . $m)));

        return array_merge($awake, $resting);
    }

    protected function once(string $system, string $user, string $key, string $model, int $timeout): string
    {
        $base = rtrim((string) config('services.pi_ai.gemini_url', 'https://generativelanguage.googleapis.com'), '/');
        try {
            $r = Http::timeout($timeout)->acceptJson()->post(
                $base . '/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . urlencode($key),
                [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
                    'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0.3, 'maxOutputTokens' => 1500],
                ]
            );
        } catch (ConnectionException $e) {
            throw self::busy('Gemini: unreachable (' . $model . ')', 60);
        }

        return $this->read($r, $model);
    }

    protected function read(Response $r, string $model): string
    {
        if ($r->successful()) {
            $text = data_get($r->json(), 'candidates.0.content.parts.0.text');
            if (! is_string($text) || trim($text) === '') {
                throw self::busy('Gemini: empty answer (' . $model . ')', 30);
            }

            return $text;
        }
        $message = (string) data_get($r->json(), 'error.message', $r->body());
        if ($r->status() === 429) {
            if (stripos($message, 'per day') !== false || stripos($message, 'PerDay') !== false || stripos($message, 'daily') !== false) {
                throw ProviderUnavailable::untilTomorrow('Gemini: daily quota used up');
            }
            throw new ProviderUnavailable('Gemini: rate limited', 120);
        }
        // Google answers 400 to a mistyped key: it says nothing about the model
        if (in_array($r->status(), [401, 403], true) || ($r->status() === 400 && stripos($message, 'api key') !== false)) {
            throw new ProviderUnavailable('Gemini: key refused (' . $r->status() . ')', 1800);
        }
        if ($r->status() === 400 || $r->status() === 404) {
            throw new ProviderUnavailable('Gemini: request refused (' . $model . '): ' . mb_substr($message, 0, 160), 1800);
        }
        throw self::busy('Gemini: error ' . $r->status() . ' (' . $model . ')', 60);
    }

    protected static function busy(string $message, int $retryAfter): ProviderUnavailable
    {
        $e = new ProviderUnavailable($message, $retryAfter);
        $e->busy = true;

        return $e;
    }
}
