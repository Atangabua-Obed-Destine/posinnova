<?php

namespace App\Http\Middleware;

use App\Utils\CustomerWhatsApp;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * PosInnova: after a sale or a payment, the screen says the customer's WhatsApp message went, or shows
 * "Send on WhatsApp" (App\Utils\CustomerWhatsApp). A JSON answer carries it as `pi_wa`; a page that
 * redirects leaves it for the next page (layouts/partials/customer_wa).
 */
class AttachCustomerWhatsApp
{
    public function handle($request, Closure $next)
    {
        $response = $next($request);
        if (! CustomerWhatsApp::hasPending()) {
            return $response;
        }
        try {
            $items = CustomerWhatsApp::forScreen();
            if (! $items) {
                return $response;
            }
            if ($response instanceof JsonResponse) {
                $data = $response->getData(true);
                if (is_array($data) && ! array_is_list($data)) {
                    $data['pi_wa'] = $items;
                    $response->setData($data);
                }
            } elseif ($response instanceof RedirectResponse && $request->hasSession()) {
                $request->session()->flash('pi_wa', $items);
            }
        } catch (\Throwable $e) {
            \Log::warning('Customer WhatsApp screen: '.$e->getMessage());
        }

        return $response;
    }
}
