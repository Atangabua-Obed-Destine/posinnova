<?php

namespace App\Http\Middleware;

use App\Utils\AuditSweep;
use App\Utils\AuditTrail;
use Closure;
use Illuminate\Http\Request;

/**
 * PosInnova: Reports > Activity log misses nothing. Follows what a request saves (App\Utils\AuditSweep), and writes
 * a line when somebody who never signed out comes back: with "remember me", the installed app or a page left open,
 * nobody passes by the sign-in form, so the log showed no sign-in at all. Never stops a page.
 */
class RecordActivity
{
    public function handle(Request $request, Closure $next)
    {
        AuditSweep::start(! $request->isMethod('GET') && ! $request->isMethod('HEAD'));
        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            AuditSweep::stop();
            throw $e;
        }
        AuditSweep::finish($request, $response);
        try {
            $this->presence($request, $response);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('audit presence: ' . $e->getMessage());
        }

        return $response;
    }

    /** The first page opened on a day (or in a new session) without passing by the sign-in form. */
    protected function presence(Request $request, $response): void
    {
        if (! $request->isMethod('GET') || $request->ajax() || ! $request->hasSession() || $response->getStatusCode() !== 200
            || ! session('user.business_id') || ! auth()->check() || session('audit_day') === date('Y-m-d')) {
            return;
        }
        session(['audit_day' => date('Y-m-d')]);
        AuditTrail::signedIn(auth()->user(), 'open');
    }
}
