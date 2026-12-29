<?php

namespace App\EdutrustPay\Trade;

use App\EdutrustPay\Models\Setting;
use App\EdutrustPay\Settings;
use EdutrustPay\Contract\Indicators;
use EdutrustPay\Contract\Signer;
use Illuminate\Support\Facades\Http;

/** Signed questions to the group console (contract 1.11). What is signed is "GET /path", so a captured request opens nothing else. */
class Console
{
    /** Places of a shop in the stock and the movements, and "received" after a withdrawal: only said to a console that knows them. */
    public const PLACES = '1.12';

    /** What a document says to a console that does not (never the package's own number: it may be ahead of the console). */
    public const BEFORE = '1.11';

    public static function speaks(int $bid, string $version = self::PLACES): bool
    {
        return version_compare((string) (Setting::where('business_id', $bid)->value('console_version') ?: '0'), $version, '>=');
    }

    /** Asked once an hour. A console that does not say keeps what it was. */
    public static function ask(int $bid): void
    {
        if (! \Illuminate\Support\Facades\Cache::add('edutrustpay_contract_'.$bid, 1, now()->addHour())) {
            return;
        }
        [$code, $body] = self::get($bid, '/api/v1/contract', 8);
        $v = $body['contract_version'] ?? null;
        if ($code === 200 && is_string($v) && preg_match('/^\d+\.\d+$/', $v)) {
            Setting::where('business_id', $bid)->update(['console_version' => $v]);
        }
    }

    /** @return array{0: int, 1: array} the status (0: nobody answered) and the body */
    public static function get(int $bid, string $path, int $timeout = 20): array
    {
        $s = Settings::resolve($bid);
        if (! $s) {
            return [0, []];
        }
        $ts = gmdate('Y-m-d\TH:i:s\Z');
        try {
            $r = Http::withHeaders([
                'Accept' => 'application/json',
                'X-Edutrust-Key-Id' => $s['key_id'],
                'X-Edutrust-Timestamp' => $ts,
                'X-Edutrust-Signature' => Signer::signRaw(Indicators::signedTarget('GET', $path), $ts, $s['secret']),
            ])->timeout($timeout)->connectTimeout(min(10, $timeout))->get($s['endpoint'].$path);
        } catch (\Throwable $e) {
            return [0, []];
        }

        return [$r->status(), (array) $r->json()];
    }
}
