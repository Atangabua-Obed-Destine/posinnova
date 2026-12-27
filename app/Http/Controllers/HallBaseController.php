<?php

namespace App\Http\Controllers;

use App\HallBooking;
use App\Utils\HallException;
use App\Utils\Halls;
use App\Utils\HotelException;
use App\Utils\Util;

/**
 * PosInnova halls: what every page of the halls shares. The module must be switched on for the business
 * (Settings › Modules › Halls); each action names the permission it needs (Admins have all).
 */
abstract class HallBaseController extends Controller
{
    protected function biz()
    {
        return (int) request()->session()->get('user.business_id');
    }

    protected function guard(...$perms)
    {
        if (! Halls::enabled($this->biz())) {
            abort(404);
        }
        foreach ($perms as $p) {
            if (auth()->user()->can($p)) {
                return;
            }
        }
        abort(403, __('messages.unauthorized_action'));
    }

    protected function manage(): bool
    {
        return auth()->user()->can('halls.manage');
    }

    protected function booking($id): HallBooking
    {
        return HallBooking::where('business_id', $this->biz())->with(['hall', 'contact', 'times'])->findOrFail($id);
    }

    /** A number as it is typed here ("150,000", "150 000"); null when the box is empty. */
    protected function num($v)
    {
        $v = trim((string) $v);

        return $v === '' ? null : (float) (new Util())->num_uf(preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $v));
    }

    protected function attempt(callable $fn, $success, $back = null)
    {
        try {
            $r = $fn();
        } catch (HallException|HotelException $e) {
            return redirect()->back()->withInput()->with('status', ['success' => 0, 'msg' => $e->getMessage()]);
        }
        $to = is_callable($back) ? $back($r) : redirect()->back();

        return $to->with('status', ['success' => 1, 'msg' => is_callable($success) ? $success($r) : $success]);
    }
}
