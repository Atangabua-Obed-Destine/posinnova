<?php

namespace App\EdutrustPay\Trade;

use App\EdutrustPay\Settings;
use EdutrustPay\Contract\Indicators;
use EdutrustPay\Contract\Signer;
use Illuminate\Support\Facades\Http;

/** Signed questions to the group console (contract 1.11). What is signed is "GET /path", so a captured request opens nothing else. */
class Console
{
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
