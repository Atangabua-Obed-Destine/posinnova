<?php

namespace App\Http\Controllers;

use App\InstrumentSet;
use App\SterileLoad;
use App\SterilePack;
use App\Steriliser;
use App\TheatreBooking;
use App\Utils\ClinicSettings;
use App\Utils\SterileCare as Care;
use App\Utils\TheatreCosts;
use App\Utils\TheatreException;
use Illuminate\Http\Request;

/** PosInnova theatre: the sets of instruments, sterilised and followed to the patient (App\Utils\SterileCare). */
class SterileController extends Controller
{
    private function open($ok): int
    {
        $mods = session('business.enabled_modules', []);
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Care::on(session('user.business_id')), 404);
        abort_unless($ok, 403, 'Unauthorized action.');

        return (int) session('user.business_id');
    }

    /** As TheatreController::answer: {success, msg, go}, or what is refused / asked first. */
    private function answer(callable $do, $go = null)
    {
        try {
            $msg = $do();
            session()->flash('status', ['success' => true, 'msg' => $msg]);

            return response()->json(['success' => true, 'msg' => $msg, 'go' => $go]);
        } catch (TheatreException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage(), 'errors' => (object) $e->items, 'ask' => $e->ask, 'why' => $e->why]);
        } catch (\Illuminate\Database\QueryException $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return response()->json(['success' => false, 'msg' => __('messages.something_went_wrong'), 'errors' => (object) [], 'ask' => []]);
        }
    }

    public function board()
    {
        $bid = $this->open(Care::maySee());

        return view('theatre.instruments.board', ['bid' => $bid, 'sets' => Care::sets($bid)->groupBy(fn ($s) => Care::state($s->last)), 'check' => Care::toCheck($bid), 'running' => Care::running($bid), 'needs' => Care::needs($bid),
            'unsaid' => Care::unsaid($bid), 'fig' => Care::figures($bid), 'machines' => Steriliser::forBusiness($bid)->orderBy('name')->get(),
            'loads' => SterileLoad::forBusiness($bid)->where(fn ($q) => $q->whereNotNull('done_at')->orWhereNotNull('failed_at'))->with(Care::LOAD_WITH)->orderByDesc('started_at')->limit(40)->get()]);
    }

    public function create(Request $request)
    {
        $bid = $this->open(Care::mayWork());

        return view('theatre.instruments.load', ['bid' => $bid, 'sets' => Care::sets($bid), 'machines' => Steriliser::forBusiness($bid)->where('is_active', 1)->orderBy('id')->get(), 'pick' => array_map('intval', (array) $request->input('sets', []))]);
    }

    public function begin(Request $request)
    {
        $bid = $this->open(Care::mayWork());

        return $this->answer(function () use ($bid, $request) {
            $l = Care::begin($bid, $request->all(), auth()->user(), $request->boolean('sure'));

            return __('sterile.ok_begin', ['ref' => $l->ref_no]);
        }, url('theatre/instruments').'#st_running');
    }

    /** A load: its end, found bad later, that taken back, written by mistake. */
    public function load(Request $request, $id, $what)
    {
        $bid = $this->open(Care::mayWork());
        $l = SterileLoad::forBusiness($bid)->with(Care::LOAD_WITH)->findOrFail($id);

        return $this->answer(function () use ($l, $what, $request) {
            switch ($what) {
                case 'finish':
                    $l = Care::finish($l, $request->all(), auth()->user());

                    return $l->failed_at ? __('sterile.ok_finish_bad') : __('sterile.ok_finish');
                case 'fail':
                    [$n, $people] = Care::fail($l, $request->all(), auth()->user());

                    return trans_choice('sterile.ok_fail', $n, ['n' => $n]).' '.($people ? trans_choice('sterile.ok_fail_p', $people, ['n' => $people]) : __('sterile.ok_fail_0'));
                case 'restore':
                    Care::restore($l);

                    return __('sterile.ok_restore');
            }
            Care::drop($l);

            return __('sterile.ok_drop');
        });
    }

    public function labels($id)
    {
        $bid = $this->open(Care::maySee());
        $l = SterileLoad::forBusiness($bid)->whereNull('failed_at')->with(Care::LOAD_WITH)->findOrFail($id);

        return view('theatre.instruments.labels', ['l' => $l, 'business' => \App\Business::find($bid)]);
    }

    /** The sets and the machines of the hospital. */
    public function lists()
    {
        $bid = $this->open(Care::mayKeep());

        return view('theatre.instruments.lists', ['bid' => $bid, 'sets' => Care::sets($bid, true), 'machines' => Steriliser::forBusiness($bid)->orderBy('name')->get(),
            'procedures' => \App\Procedure::forBusiness($bid)->where('is_active', 1)->orderBy('name')->get(['id', 'name'])]);
    }

    public function machine(Request $request, $id = null)
    {
        $bid = $this->open(Care::mayKeep());
        $m = $id ? Steriliser::forBusiness($bid)->findOrFail($id) : null;

        return $this->answer(function () use ($bid, $m, $request) {
            Care::saveMachine($bid, $request->all(), $m, $request->boolean('sure'));

            return __('sterile.ok_saved');
        });
    }

    public function set(Request $request, $id = null)
    {
        $bid = $this->open(Care::mayKeep());
        $s = $id ? InstrumentSet::forBusiness($bid)->findOrFail($id) : null;

        return $this->answer(function () use ($bid, $s, $request) {
            Care::saveSet($bid, $request->all(), auth()->user(), $s);

            return __('sterile.ok_saved');
        });
    }

    /** One set: spoiled, opened for something else; off the list, back. */
    public function step(Request $request, $id, $what)
    {
        $bid = $this->open(in_array($what, ['off', 'on'], true) ? Care::mayKeep() : Care::mayWork());
        $s = InstrumentSet::forBusiness($bid)->with('last.batch.machine')->findOrFail($id);

        return $this->answer(function () use ($s, $what, $request) {
            if ($what === 'spoil') {
                Care::spoil($s, $request->input('spoiled'), auth()->user());
            } elseif ($what === 'open') {
                Care::useElse($s, $request->all(), auth()->user());
            } else {
                Care::keepSet($s, $what === 'on');
            }

            return __('sterile.ok_'.$what);
        });
    }

    public function history($id)
    {
        $bid = $this->open(Care::maySee());
        $s = InstrumentSet::forBusiness($bid)->with(['last.batch.machine', 'last.booking.patient'])->findOrFail($id);

        return view('theatre.instruments.history', ['s' => $s, 'packs' => SterilePack::forBusiness($bid)->where('instrument_set_id', $s->id)->with(['batch.machine', 'batch.starter', 'booking.patient', 'patient', 'user', 'checker'])->orderByDesc('id')->paginate(50)]);
    }

    /** A pack: the patient was checked; it was not opened after all. */
    public function pack(Request $request, $id, $what)
    {
        $bid = $this->open($what === 'check' ? Care::mayCheck() : Care::mayWork());
        $p = SterilePack::forBusiness($bid)->findOrFail($id);

        return $this->answer(function () use ($p, $what, $request) {
            $what === 'check' ? Care::check($p, $request->input('checked_words'), auth()->user()) : Care::notOpened($p);

            return __($what === 'check' ? 'sterile.ok_check' : 'sterile.ok_not_opened');
        });
    }

    /** The sets opened for an operation. */
    public function uses(Request $request, $id)
    {
        $bid = $this->open(Care::mayWork());
        $b = TheatreBooking::forBusiness($bid)->findOrFail($id);

        return $this->answer(function () use ($b, $request) {
            $n = Care::useFor($b, $request->all(), auth()->user());

            return trans_choice('sterile.ok_use', $n, ['n' => $n]);
        });
    }

    public function settings(Request $request)
    {
        $bid = $this->open(TheatreCosts::mayManage());

        return $this->answer(function () use ($bid, $request) {
            $v = trim((string) $request->input('sterile_days'));
            if (! ctype_digit($v) || (int) $v < 1 || (int) $v > 365) {
                throw TheatreException::items(['sterile_days' => __('oppre.e_between', ['min' => 1, 'max' => 365])]);
            }
            ClinicSettings::put($bid, ['sterile_days' => (int) $v]);

            return __('oppre.settings_saved');
        });
    }
}
