<?php

namespace App\Utils;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova (safety checks, step 2): "this looks unusual - have you checked?".
 *
 * An action works out its warnings on the server: [code, text, serious]. Until they are acknowledged it does
 * nothing and sends the user back (Unusual::ask) to a dialog listing them (layouts/partials/unusual_ask, using
 * PosConfirm): the user ticks "I have checked", gives a short reason when one is serious, and the same form is
 * sent again with unusual_ack (the warnings' token) and unusual_reason. The action then goes ahead and keeps a
 * record (Unusual::record). The token changes when the warnings change, so an old tick never covers new ones.
 */
class Unusual
{
    const REASON_MIN = 3;

    public static function warning(string $code, string $text, bool $serious = false): array
    {
        return ['code' => $code, 'text' => $text, 'serious' => $serious];
    }

    public static function token(array $warnings): string
    {
        return sha1(json_encode(array_map(fn ($w) => [$w['code'], $w['text'], (bool) $w['serious']], array_values($warnings))));
    }

    public static function anySerious(array $warnings): bool
    {
        foreach ($warnings as $w) {
            if (! empty($w['serious'])) {
                return true;
            }
        }

        return false;
    }

    /** No warnings, or these very warnings were acknowledged (and, for a serious one, a reason given). */
    public static function cleared(Request $request, array $warnings): bool
    {
        if (! $warnings) {
            return true;
        }
        if (! hash_equals(self::token($warnings), (string) $request->input('unusual_ack'))) {
            return false;
        }

        return ! self::anySerious($warnings) || mb_strlen(trim((string) $request->input('unusual_reason'))) >= self::REASON_MIN;
    }

    /** The warnings as a page receives them (asked before sending, or in a refusal): the dialog needs no more. */
    public static function payload(array $warnings): array
    {
        return ['warnings' => array_values($warnings), 'token' => $warnings ? self::token($warnings) : '', 'serious' => self::anySerious($warnings)];
    }

    /** Keeps what was gone ahead with despite the warnings. */
    public static function record(int $bid, string $area, string $subject, array $warnings, ?string $reason): void
    {
        if (! $warnings) {
            return;
        }
        AuditSweep::warned($warnings, $reason);
        DB::table('unusual_confirmations')->insert([
            'business_id' => $bid, 'user_id' => auth()->id(), 'area' => mb_substr($area, 0, 40), 'subject' => mb_substr($subject, 0, 120),
            'warnings' => json_encode(array_values($warnings), JSON_UNESCAPED_UNICODE), 'serious' => self::anySerious($warnings),
            'reason' => self::anySerious($warnings) ? mb_substr(trim((string) $reason), 0, 1000) : (trim((string) $reason) !== '' ? mb_substr(trim((string) $reason), 0, 1000) : null),
            'created_at' => now(),
        ]);
    }

    /**
     * Back to the page, which opens the dialog. $form: the selector of the form to send again; $fields: hidden
     * fields to set on it first (e.g. then=confirm).
     *
     * The warnings wait in the session under a short code carried in the address (?unusual=code), not as a
     * one-request "flash": a background request of the page (the activity bubble...) could use a flash up before
     * the page is shown. What was typed travels with them too, and the dialog puts it back before sending again.
     */
    public static function ask(array $warnings, string $form, array $fields = [], ?string $title = null, ?string $intro = null, ?string $to = null)
    {
        $code = \Illuminate\Support\Str::random(12);
        $input = [];
        foreach (request()->except(['_token', '_method', 'unusual_ack', 'unusual_reason']) as $k => $v) {
            if (is_scalar($v) || $v === null) {
                $input[$k] = (string) $v; // the plain fields; lists (a report's lines) are read again from what was saved
            }
        }
        $pending = (array) session('unusual_pending', []);
        $pending = array_slice($pending, -4, null, true); // a few at most (pages left without answering)
        $pending[$code] = [
            'warnings' => array_values($warnings),
            'token' => self::token($warnings),
            'serious' => self::anySerious($warnings),
            'form' => $form,
            'fields' => $fields,
            'input' => $input,
            'title' => $title,
            'intro' => $intro,
        ];
        session()->put('unusual_pending', $pending);
        $url = $to ?: url()->previous();
        $url = preg_replace('/([?&])unusual=[A-Za-z0-9]+&?/', '$1', $url);
        $url = rtrim($url, '?&').(str_contains($url, '?') ? '&' : '?').'unusual='.$code;

        return redirect()->to($url)->withInput();
    }

    /** The warnings waiting for this page (taken: shown once). */
    public static function pending(?string $code): ?array
    {
        if (! $code || ! preg_match('/^[A-Za-z0-9]{12}$/', $code)) {
            return null;
        }
        $pending = (array) session('unusual_pending', []);
        $u = $pending[$code] ?? null;
        unset($pending[$code]);
        session()->put('unusual_pending', $pending);

        return $u;
    }

    /** The last record for a subject (shown next to what was confirmed). */
    public static function last(int $bid, string $area, string $subject): ?object
    {
        return DB::table('unusual_confirmations')->where('business_id', $bid)->where('area', $area)->where('subject', $subject)
            ->orderByDesc('id')->first();
    }
}
