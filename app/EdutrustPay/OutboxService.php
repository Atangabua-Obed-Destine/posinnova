<?php

namespace App\EdutrustPay;

use App\EdutrustPay\Models\Outbox;
use EdutrustPay\Contract\Canonical;
use EdutrustPay\Contract\Signer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Write first, send separately. A report is stored as the exact canonical bytes
 * that are signed and posted, so a retry sends the same thing; a hospital that is
 * offline for a day loses nothing. Ported from paxhitestbed's client, per business.
 */
class OutboxService
{
    /** A document that carries no month of its own (contract 1.11: trade, stock, move) is given its place in the queue: one waiting there is replaced. */
    public function enqueue(int $businessId, array $payload, string $kind = 'report', ?string $period = null, ?int $sequence = null): Outbox
    {
        $json = Canonical::encode($payload);

        return Outbox::updateOrCreate(
            ['business_id' => $businessId, 'kind' => $kind, 'period' => $period ?? $payload['period'] ?? null, 'sequence' => $sequence ?? $payload['sequence'] ?? 1],
            [
                'payload' => $json,
                'payload_hash' => hash('sha256', $json),
                'status' => Outbox::PENDING,
                'attempts' => 0,
                'next_attempt_at' => null,
                'last_status_code' => null,
                'last_response' => null,
            ]
        );
    }

    public function latest(int $businessId, string $kind, string $period): ?Outbox
    {
        return Outbox::where('business_id', $businessId)->where('kind', $kind)->where('period', $period)
            ->orderByDesc('sequence')->first();
    }

    /** Send what is due, business by business, a bounded number each (only these kinds, when given). */
    public function flush(?int $businessId = null, ?array $kinds = null): array
    {
        $result = ['attempted' => 0, 'delivered' => 0, 'deferred' => 0, 'failed' => 0];
        $per = (int) config('edutrustpay.max_sends_per_business_per_run', 40);
        $businesses = $businessId ? [$businessId]
            : Outbox::due()->when($kinds, fn ($q) => $q->whereIn('kind', $kinds))->distinct()->pluck('business_id')->map(fn ($b) => (int) $b)->all();

        foreach ($businesses as $bid) {
            $due = Outbox::due()->where('business_id', $bid)->when($kinds, fn ($q) => $q->whereIn('kind', $kinds))->limit($per)->get();
            foreach ($due as $item) {
                $result['attempted']++;
                $outcome = $this->deliver($item);
                $result[$outcome]++;
                // No network at all: the rest of this business's items would fail the same way.
                if ($outcome === 'deferred' && $item->last_status_code === null) {
                    break;
                }
            }
        }

        return $result;
    }

    public function deliver(Outbox $item): string
    {
        $settings = Settings::resolve($item->business_id);
        if ($settings === null) {
            $item->forceFill(['status' => Outbox::FAILED, 'last_response' => 'No diocesan console connection is configured for this business.'])->save();

            return 'failed';
        }

        $path = [
            'heartbeat' => '/api/v1/heartbeat',
            'daybook' => '/api/v1/daybook',
            'budget_sheet' => '/api/v1/budget-sheet',
            // contract 1.11, a shop among several of one owner (App\EdutrustPay\Trade)
            'trade' => '/api/v1/trade',
            'stock' => '/api/v1/stock',
            'move' => '/api/v1/moves',
        ][$item->kind] ?? '/api/v1/reports';

        $timestamp = gmdate('Y-m-d\TH:i:s\Z');
        $signature = Signer::signRaw($item->payload, $timestamp, $settings['secret']);
        $item->increment('attempts');

        try {
            $response = Http::withHeaders([
                'X-Edutrust-Key-Id' => $settings['key_id'],
                'X-Edutrust-Timestamp' => $timestamp,
                'X-Edutrust-Signature' => $signature,
                'Accept' => 'application/json',
            ])->withBody($item->payload, 'application/json')
                ->timeout((int) config('edutrustpay.timeout', 30))
                ->post($settings['endpoint'].$path);
        } catch (\Throwable $e) {
            return $this->defer($item, null, $e->getMessage());
        }

        $status = $response->status();
        $body = (string) $response->body();

        if (in_array($status, [200, 202], true)) {
            $item->forceFill([
                'status' => Outbox::DELIVERED, 'delivered_at' => now(),
                'last_status_code' => $status, 'last_response' => mb_substr($body, 0, 2000),
            ])->save();
            $this->afterDelivery($item, $body);

            return 'delivered';
        }

        // 4xx: the console refused this exact document; retrying the same bytes cannot help.
        if ($status >= 400 && $status < 500 && $status !== 429) {
            $item->forceFill([
                'status' => Outbox::FAILED, 'last_status_code' => $status, 'last_response' => mb_substr($body, 0, 2000),
            ])->save();
            Log::warning('EdutrustPay refused a push.', ['business_id' => $item->business_id, 'outbox_id' => $item->id, 'period' => $item->period, 'status' => $status, 'response' => mb_substr($body, 0, 500)]);
            if ($item->kind === 'move') {
                app(Trade\Moves::class)->refused($item, $status, (array) json_decode($body, true));
            }
            if ($status === 409 && ($next = $this->refileAfterConflict($item, $body))) {
                return $this->deliver($next);
            }

            return 'failed';
        }

        return $this->defer($item, $status, $body); // 5xx or 429: try again later
    }

    private function afterDelivery(Outbox $item, string $body): void
    {
        if ($item->kind === 'move') {
            app(Trade\Moves::class)->delivered($item, (array) json_decode($body, true));
        } elseif ($item->period === 'now' && in_array($item->kind, ['trade', 'stock'], true)) {
            Models\Setting::where('business_id', $item->business_id)->update([$item->kind.'_sent_at' => now()]);
        }
    }

    /** The console already holds another version of this month: send ours as the next one. */
    private function refileAfterConflict(Outbox $item, string $body): ?Outbox
    {
        $current = json_decode($body, true)['current_sequence'] ?? null;
        if (! in_array($item->kind, ['report', 'daybook', 'budget_sheet'], true) || ! is_int($current) || $current < $item->sequence - 1) {
            return null;
        }
        try {
            $bid = $item->business_id;
            if ($item->kind === 'budget_sheet') {
                $doc = app(BudgetSheetExporter::class)->document($bid, $item->period, $current + 1);

                return $doc ? $this->enqueue($bid, $doc, 'budget_sheet') : null;
            }
            if ($item->kind === 'daybook') {
                return $this->enqueue($bid, app(DaybookExporter::class)->document($bid, $item->period, $current + 1), 'daybook');
            }

            return $this->enqueue($bid, app(PeriodReportBuilder::class)->build($bid, $item->period, $current + 1));
        } catch (\Throwable $e) {
            Log::error('EdutrustPay could not refile a month after a conflict.', ['business_id' => $item->business_id, 'period' => $item->period, 'error' => $e->getMessage()]);

            return null;
        }
    }

    private function defer(Outbox $item, ?int $status, string $message): string
    {
        $max = (int) config('edutrustpay.max_attempts', 12);
        // goods on the road between two shops: never given up, however long the Internet is away
        if ($item->attempts >= $max && $item->kind !== 'move') {
            $item->forceFill(['status' => Outbox::FAILED, 'last_status_code' => $status, 'last_response' => mb_substr($message, 0, 2000)])->save();
            Log::error('EdutrustPay push gave up after repeated failures.', ['business_id' => $item->business_id, 'outbox_id' => $item->id, 'period' => $item->period]);

            return 'failed';
        }
        $schedule = (array) config('edutrustpay.backoff_minutes', [1, 5, 15, 60, 240, 720]);
        $minutes = $schedule[min($item->attempts - 1, count($schedule) - 1)] ?? end($schedule);
        $item->forceFill([
            'next_attempt_at' => now()->addMinutes($minutes),
            'last_status_code' => $status,
            'last_response' => mb_substr($message, 0, 2000),
        ])->save();

        return 'deferred';
    }
}
