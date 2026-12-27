<?php

namespace App\Http\Controllers;

use App\TheatreBooking;
use App\Utils\ClinicSettings;
use App\Utils\OutsideTests;
use App\Utils\TheatreCosts;
use App\Utils\TheatreException;
use App\Utils\WoundCare as Care;
use App\WoundCheck;
use Illuminate\Http\Request;

/** PosInnova theatre: the wound after an operation: asked about, seen by a doctor, the infections counted (App\Utils\WoundCare). */
class WoundController extends Controller
{
    private function open($ok, $even_off = false): int
    {
        $mods = session('business.enabled_modules', []);
        $bid = session('user.business_id');
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Care::ready() && ClinicSettings::sectionOn($bid, 'theatre') && ($even_off || Care::on($bid)), 404);
        abort_unless($ok, 403, 'Unauthorized action.');

        return (int) $bid;
    }

    /** As TheatreController::answer: {success, msg, go}, or what is refused / asked first. */
    private function answer(callable $do)
    {
        try {
            $msg = $do();
            session()->flash('status', ['success' => true, 'msg' => $msg]);

            return response()->json(['success' => true, 'msg' => $msg, 'go' => null]);
        } catch (TheatreException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage(), 'errors' => (object) $e->items, 'ask' => $e->ask, 'why' => $e->why]);
        } catch (\Illuminate\Database\QueryException $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return response()->json(['success' => false, 'msg' => __('messages.something_went_wrong'), 'errors' => (object) [], 'ask' => []]);
        }
    }

    private function booking($business_id, $id): TheatreBooking
    {
        return TheatreBooking::forBusiness($business_id)->with(Care::WITH)->findOrFail($id);
    }

    public function board()
    {
        $manage = TheatreCosts::mayManage(); // (switched off: the settings only)
        $bid = $this->open(Care::maySee() || $manage, $manage);
        $list = Care::live($bid);

        return view('theatre.wounds.board', ['bid' => $bid, 'on' => Care::on($bid), 'groups' => $list->groupBy(fn ($x) => Care::section($x['s'])), 'beds' => Care::inBed($bid, $list->map(fn ($x) => $x['b']->contact_id))]);
    }

    /** The infections of a period: six months, when no dates are asked. */
    public function figures(Request $request)
    {
        $bid = $this->open(Care::maySee());
        $to = OutsideTests::date($request->input('to')) ?: today();
        $from = OutsideTests::date($request->input('from')) ?: $to->copy()->startOfMonth()->subMonths(5);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return view('theatre.wounds.figures', ['r' => Care::figures($bid, $from, $to->min(today()), TheatreCosts::mayManage())]);
    }

    /** What is done about one wound. */
    public function step(Request $request, $id, $what)
    {
        $bid = $this->open(Care::mayWrite());
        $b = $this->booking($bid, $id);

        return $this->answer(function () use ($b, $what, $request) {
            $u = auth()->user();
            switch ($what) {
                case 'look':
                    $c = Care::look($b, $request->all(), $u, $request->boolean('sure'));

                    return $c->judged_at ? __('wound.ok_judge') : __('wound.ok_look_'.$c->level);
                case 'tried':
                    Care::tried($b, $u);
                    break;
                case 'kind':
                    Care::kind($b, $request->all(), $u);
                    break;
                case 'stitches':
                    Care::stitchesOut($b, $u);
                    break;
                case 'close':
                    Care::close($b, $request->all(), $u);
                    break;
                case 'reopen':
                    Care::reopen($b);
                    break;
            }

            return __('wound.ok_'.$what);
        });
    }

    /** One answer: what the doctor says of it; or taken away, written on the wrong patient. */
    public function check(Request $request, $id, $what)
    {
        $bid = $this->open($what === 'judge' ? Care::mayJudge() : Care::mayWrite());
        $c = WoundCheck::forBusiness($bid)->findOrFail($id);

        return $this->answer(function () use ($c, $what, $request) {
            if ($what === 'judge') {
                Care::judge($c, $request->all(), auth()->user(), $request->boolean('sure'));
            } else {
                Care::remove($c, auth()->user());
            }

            return __('wound.ok_'.$what);
        });
    }

    /** For the patient going home. */
    public function paper(Request $request, $id)
    {
        $bid = $this->open(Care::maySee());
        $b = $this->booking($bid, $id);
        abort_unless(Care::follows($b), 404);
        if (in_array($request->input('lang'), ['en', 'fr'], true)) {
            app()->setLocale($request->input('lang')); // the language of the patient
        }

        return view('theatre.wounds.paper', ['b' => $b, 'f' => Care::of($b), 'days' => Care::callDays($b), 'words' => preg_split('/\R/u', trim((string) ClinicSettings::get($bid, 'wound_words')), -1, PREG_SPLIT_NO_EMPTY), 'business' => \App\Business::find($bid)]);
    }

    public function settings(Request $request)
    {
        $bid = $this->open(TheatreCosts::mayManage(), true);

        return $this->answer(function () use ($bid, $request) {
            ClinicSettings::put($bid, ['wound_on' => $request->boolean('wound_on') ? 1 : 0, 'wound_14' => $request->boolean('wound_14') ? 1 : 0, 'wound_words' => mb_substr(trim((string) $request->input('wound_words')), 0, 800)]);

            return __('oppre.settings_saved');
        });
    }
}
