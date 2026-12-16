<?php

namespace App\Http\Controllers;

use App\Utils\Activity;

/**
 * The floating activity widget's list (GET activity, polled every few seconds by
 * layouts/partials/activity_widget): E-Ride orders and hotel requests, booking
 * requests, patients waiting, consultations not finished — whatever applies to
 * the signed-in user (App\Utils\Activity).
 */
class ClinicActivityController extends Controller
{
    /** PosInnova: an urgent alert opened from the bubble: seen, then the page it speaks of. */
    public function open($key)
    {
        $user = auth()->user();
        $bid = session('user.business_id');
        $to = \App\Utils\ClinicQueue::isDoctor($user, $bid) ? \App\Utils\WardCare::open($bid, $user, $key) : null;

        return $to ? redirect($to) : redirect('home');
    }

    public function index()
    {
        $data = Activity::build(auth()->user(), session('user.business_id'));

        // nothing live for this user (only "Add a product" in the bubble): ask again in a minute
        return response()->json($data ? ['on' => true] + $data : ['on' => false, 'poll' => 60])
            ->header('Cache-Control', 'no-store');
    }
}
