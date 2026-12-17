<?php

namespace App\Http\Controllers\Concerns;

use App\Utils\BloodBank;
use App\Utils\Registers;
use App\Utils\TheatreException;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** What the pages of the registers have in common (App\Utils\Registers). */
trait RegisterPages
{
    private function open($ok): int
    {
        $mods = session('business.enabled_modules', []);
        $business_id = (int) session('user.business_id');
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Registers::on($business_id), 404);
        abort_unless($ok, 403, 'Unauthorized action.');

        return $business_id;
    }

    /** The answer of every action: {success, msg, go} or what is refused ({errors}) or asked first ({ask, why, label}). */
    private function answer(callable $do, $go = null)
    {
        try {
            $msg = $do($go);
            $warn = is_array($msg);
            $msg = $warn ? $msg[0] : $msg;
            session()->flash('status', ['success' => ! $warn, 'msg' => $msg]);

            return response()->json(['success' => true, 'msg' => $msg, 'go' => $go]);
        } catch (TheatreException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage(), 'errors' => (object) $e->items, 'ask' => $e->ask, 'why' => $e->why, 'label' => $e->label]);
        } catch (\Illuminate\Database\QueryException $e) {
            $twice = str_contains($e->getMessage(), 'number_unique');
            if (! $twice) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            }

            return response()->json(['success' => false, 'msg' => __($twice ? 'reg.e_number_just' : 'messages.something_went_wrong'), 'errors' => (object) [], 'ask' => []]);
        }
    }

    private function language(Request $request): \App\Business
    {
        if (in_array($request->input('lang'), ['en', 'fr'], true)) {
            app()->setLocale($request->input('lang'));
        }

        return \App\Business::findOrFail(session('user.business_id'));
    }

    /** The days of a list: what was typed, or nothing. */
    private function between(Request $request): array
    {
        return array_filter(['from' => optional(BloodBank::date($request->input('from')))->toDateString(), 'to' => optional(BloodBank::date($request->input('to')))->toDateString()]);
    }

    /** The days of the numbers: this month when nothing is said, at most a year. @return Carbon[] */
    private function period(Request $request): array
    {
        $to = BloodBank::date($request->input('to')) ?: today();
        $from = BloodBank::date($request->input('from')) ?: today()->startOfMonth();
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from->max($to->copy()->subDays(366)), $to];
    }
}
