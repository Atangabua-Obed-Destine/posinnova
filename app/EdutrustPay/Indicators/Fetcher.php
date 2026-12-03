<?php

namespace App\EdutrustPay\Indicators;

use App\EdutrustPay\Settings;
use EdutrustPay\Contract\Indicators;
use EdutrustPay\Contract\Signer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Gets the list of indicators this hospital must report from its diocesan console
 * (signed GET /api/v1/indicators, contract 1.6). The last list received is kept, so
 * the hospital keeps working without Internet; a failure never removes it.
 */
class Fetcher
{
    /** What is signed for a GET: "GET /api/v1/indicators" instead of a body, so a captured request cannot be replayed elsewhere. */
    public static function signedBytes(): string
    {
        return Indicators::signedTarget('GET', Indicators::CATALOGUE_PATH);
    }

    /** @return array{ok: bool, message: string, changed?: bool} */
    public function fetch(int $bid): array
    {
        $s = Settings::resolve($bid);
        if (! $s) {
            return ['ok' => false, 'message' => __('hindicators.no_console')];
        }
        $ts = gmdate('Y-m-d\TH:i:s\Z');
        try {
            $resp = Http::withHeaders([
                'Accept' => 'application/json',
                'X-Edutrust-Key-Id' => $s['key_id'],
                'X-Edutrust-Timestamp' => $ts,
                'X-Edutrust-Signature' => Signer::signRaw(self::signedBytes(), $ts, $s['secret']),
            ])->timeout(20)->connectTimeout(10)->get($s['endpoint'].Indicators::CATALOGUE_PATH);
        } catch (\Throwable $e) {
            return $this->failed($bid, __('edutrustpay.why_network'));
        }
        if ($resp->status() === 404) {
            return $this->failed($bid, __('hindicators.console_too_old'));
        }
        if (! $resp->successful()) {
            $code = $resp->json('error') ?? $resp->json('code');

            return $this->failed($bid, 'HTTP '.$resp->status().(is_string($code) ? ' — '.$code : ''));
        }
        $body = $resp->json();
        if (! is_array($body) || ! array_key_exists('datasets', $body)) {
            return $this->failed($bid, __('hindicators.console_bad'));
        }
        // The stamp must be the hash of exactly what was served, and the shape must be the contract's.
        if (($body['catalogue_version'] ?? null) !== Indicators::catalogueVersion((array) $body['datasets']) || Indicators::catalogueErrors($body['datasets'])) {
            return $this->failed($bid, __('hindicators.console_bad'));
        }
        if (! $body['datasets']) {
            return $this->failed($bid, __('hindicators.console_empty'));
        }
        try {
            $old = Catalogue::forBusiness($bid);
            $cat = Catalogue::store($bid, $body, 'console');
        } catch (\InvalidArgumentException $e) {
            return $this->failed($bid, $e->getMessage());
        }

        return ['ok' => true, 'message' => '', 'changed' => ! $old || $old['catalogue_version'] !== $cat['catalogue_version']];
    }

    private function failed(int $bid, string $why): array
    {
        DB::table('health_indicator_catalogues')->where('business_id', $bid)->update(['last_fetch_error' => mb_substr($why, 0, 500)]);

        return ['ok' => false, 'message' => $why];
    }
}
