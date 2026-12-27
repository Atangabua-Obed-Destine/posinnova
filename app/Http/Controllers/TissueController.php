<?php

namespace App\Http\Controllers;

use App\TheatreBooking;
use App\TissueSample;
use App\Utils\ClinicSettings;
use App\Utils\TheatreCosts;
use App\Utils\TheatreException;
use App\Utils\TheatreSafety as Theatre;
use App\Utils\TissueCare as Care;
use Illuminate\Http\Request;

/** PosInnova theatre: the pieces taken in an operation, until the patient knows the result (App\Utils\TissueCare). */
class TissueController extends Controller
{
    private function open($ok): int
    {
        $mods = session('business.enabled_modules', []);
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Care::on(session('user.business_id')), 404);
        abort_unless($ok, 403, 'Unauthorized action.');

        return (int) session('user.business_id');
    }

    /** As TheatreController::answer: {success, msg}, or what is refused / asked first. */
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
        return TheatreBooking::forBusiness($business_id)->with(['patient.patientDetails', 'checks'])->findOrFail($id);
    }

    private function sample($business_id, $id): TissueSample
    {
        return TissueSample::forBusiness($business_id)->with(Care::WITH)->findOrFail($id);
    }

    public function board()
    {
        $business_id = $this->open(Care::maySee());

        return view('theatre.samples.board', ['bid' => $business_id, 'live' => Care::live($business_id), 'missing' => Care::toWrite($business_id), 'fig' => Care::figures($business_id),
            'over' => TissueSample::forBusiness($business_id)->where('taken_at', '>=', today()->subDays(180))->with(Care::WITH)->orderByDesc('id')->limit(300)->get()
                ->filter(fn ($s) => in_array(Care::state($s), ['done', 'closed'], true))->take(100)->values()]);
    }

    public function settings(Request $request)
    {
        $business_id = $this->open(TheatreCosts::mayManage());

        return $this->answer(function () use ($business_id, $request) {
            $v = trim((string) $request->input('tissue_days'));
            if (! ctype_digit($v) || (int) $v < 1 || (int) $v > 180) {
                throw TheatreException::items(['tissue_days' => __('oppre.e_between', ['min' => 1, 'max' => 180])]);
            }
            ClinicSettings::put($business_id, ['tissue_days' => (int) $v]);

            return __('oppre.settings_saved');
        });
    }

    public function store(Request $request, $id)
    {
        $business_id = $this->open(Care::mayWrite());
        $b = $this->booking($business_id, $id);

        return $this->answer(function () use ($b, $request) {
            $s = Care::write($b, $request->all(), auth()->user(), $request->boolean('sure'));

            return __('tissue.saved', ['ref' => $s->ref_no]);
        });
    }

    public function send(Request $request, $id)
    {
        $business_id = $this->open(Care::mayWrite());
        $b = $this->booking($business_id, $id);

        return $this->answer(function () use ($b, $request) {
            $n = Care::send($b, $request->all(), auth()->user())->count();

            return trans_choice($request->input('place') === 'here' ? 'tissue.sent_here_ok' : 'tissue.sent_ok', $n, ['n' => $n]);
        });
    }

    /** One step of a piece: corrected, handed over, taken back, another day, closed, opened again; read, told (a doctor). */
    public function step(Request $request, $id, $what)
    {
        $doctor = in_array($what, ['read', 'tell'], true);
        $business_id = $this->open($doctor ? Care::mayRead() : Care::mayWrite() || Care::mayRead());
        $s = $this->sample($business_id, $id);

        return $this->answer(function () use ($s, $what, $request) {
            $u = auth()->user();
            switch ($what) {
                case 'fix':
                    Care::fix($s, $request->all(), $request->boolean('sure'));
                    break;
                case 'given':
                    Care::give($s, $request->input('given_to'), $u);
                    break;
                case 'unsend':
                    Care::unsend($s, $request->input('why'), $u);
                    break;
                case 'expect':
                    Care::expect($s, $request->input('expected_on'));
                    break;
                case 'close':
                    Care::close($s, $request->input('close_reason'), $request->input('close_note'), $u);
                    break;
                case 'reopen':
                    Care::reopen($s);
                    break;
                case 'read':
                    Care::read($s, $request->all(), $u);
                    break;
                case 'tell':
                    Care::tell($s, $request->all(), $u);
                    break;
            }

            return __('tissue.ok_'.$what);
        });
    }

    /** A label for each pot: of one piece (?piece=), or of all those of the operation. */
    public function labels(Request $request, $id)
    {
        $business_id = $this->open(Care::maySee());
        $b = $this->booking($business_id, $id);
        $list = Care::of($b)->filter(fn ($s) => ! $s->closed_at && $s->plan === 'lab' && (! $request->filled('piece') || (int) $request->input('piece') === (int) $s->id))->values();
        abort_if($list->isEmpty(), 404);

        return view('theatre.samples.labels', ['b' => $b, 'list' => $list, 'business' => \App\Business::find($business_id)]);
    }
}
