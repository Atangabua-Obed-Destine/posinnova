<?php

namespace App\Http\Middleware;

use App\Utils\PatientAccessLog;
use Closure;
use Illuminate\Http\Request;

/**
 * PosInnova: who opened which patient's file (Cameroon law 2024-017 on personal data; the director's audit).
 * After a staff page of a patient's medical information is shown (GET, 200), one line is kept: who, which patient,
 * what was opened, when, from where. Never stops a page. See App\Utils\PatientAccessLog.
 */
class LogPatientAccess
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        try {
            if ($request->isMethod('GET') && auth()->check() && $response->getStatusCode() === 200 && ($route = $request->route())) {
                $area = PatientAccessLog::ROUTES[$route->uri()] ?? null;
                if ($area) {
                    $params = array_values($route->parameters());
                    PatientAccessLog::record($area, $params[0] ?? null, $request);
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('Patient access log: '.$e->getMessage());
        }

        return $response;
    }
}
