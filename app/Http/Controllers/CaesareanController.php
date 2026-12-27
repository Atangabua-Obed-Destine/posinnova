<?php

namespace App\Http\Controllers;

use App\AntenatalRecord;
use App\Caesarean;
use App\Contact;
use App\LabourWatch;
use App\TheatreBooking;
use App\Utils\CaesareanCare as Care;
use App\Utils\TheatreException;
use App\Utils\TheatreSafety as Theatre;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** PosInnova maternity: caesareans: the decision, its reasons, the month (App\Utils\CaesareanCare). */
class CaesareanController extends Controller
{
    private function open($ok): int
    {
        $mods = session('business.enabled_modules', []);
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Care::on(session('user.business_id')), 404);
        abort_unless($ok, 403, 'Unauthorized action.');

        return (int) session('user.business_id');
    }

    /** As TheatreController::answer: {success, msg, go}, or what is refused. */
    private function answer(callable $do)
    {
        try {
            [$msg, $go] = $do();
            session()->flash('status', ['success' => true, 'msg' => $msg]);

            return response()->json(['success' => true, 'msg' => $msg, 'go' => $go]);
        } catch (TheatreException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage(), 'errors' => (object) $e->items, 'ask' => $e->ask, 'why' => $e->why]);
        } catch (\Illuminate\Database\QueryException $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return response()->json(['success' => false, 'msg' => __('messages.something_went_wrong'), 'errors' => (object) [], 'ask' => []]);
        }
    }

    /** The month, what waits, the births to write. */
    public function index(Request $request)
    {
        $business_id = $this->open(Care::maySee());
        $month = today()->startOfMonth();
        if (preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', (string) $request->input('month'))) {
            $m = Carbon::createFromFormat('Y-m-d', $request->input('month').'-01')->startOfDay();
            $month = $m->lte(today()) ? $m : $month;
        }

        return view('maternity.caesarean.index', ['month' => $month, 'm' => Care::month($business_id, $month), 'waiting' => Care::waiting($business_id), 'missing' => Care::missing($business_id)]);
    }

    /** "A caesarean is needed": from a labour, a pregnancy, or for a woman chosen here. */
    public function create(Request $request)
    {
        $business_id = $this->open(Care::mayDecide());
        $w = $request->filled('labour_watch_id') ? LabourWatch::where('business_id', $business_id)->where('status', 'open')->find((int) $request->input('labour_watch_id')) : null;
        $anc = ! $w && $request->filled('antenatal_record_id') ? AntenatalRecord::forBusiness($business_id)->find((int) $request->input('antenatal_record_id')) : null;
        $id = $w ? $w->contact_id : ($anc ? $anc->contact_id : (int) $request->input('contact_id'));
        $mother = $id ? Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->find($id) : null;

        return view('maternity.caesarean.new', ['w' => $w, 'anc' => $anc, 'mother' => $mother, 'c' => $mother ? Care::live($business_id, $mother->id) : null, 'list' => Care::procedures($business_id),
            'back' => $w ? url('labour/'.$w->id) : ($anc ? url('antenatal/'.$anc->id) : url('caesareans'))]);
    }

    public function store(Request $request)
    {
        $business_id = $this->open(Care::mayDecide());

        return $this->answer(function () use ($business_id, $request) {
            $mother = Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->find((int) $request->input('contact_id'));
            if (! $mother) {
                throw TheatreException::items(['contact_id' => __('theatre.e_patient')]);
            }
            $w = $request->filled('labour_watch_id') ? LabourWatch::where('business_id', $business_id)->where('contact_id', $mother->id)->where('status', 'open')->find((int) $request->input('labour_watch_id')) : null;
            $c = Care::decide($business_id, $mother, $request->all(), auth()->user(), $w);
            $c->load(['booking', 'ask']);
            $home = $c->labour_watch_id && \App\Utils\Partograph::mayView(auth()->user()) ? url('labour/'.$c->labour_watch_id) : (Care::maySee() ? url('caesareans') : url('home'));
            $b = $c->booking && $c->booking->status === 'scheduled' ? $c->booking : null;
            if ($b) {
                $go = Theatre::maySee() ? url('theatre/'.$b->id) : $home;
                if ($c->urgency !== 'emergency' || ! Theatre::mayBook()) {
                    return [__('caesar.saved_day', ['name' => $mother->name, 'date' => $b->scheduled_at->format('d/m/Y H:i')]), $go];
                }
                // she goes before the others: the room or the people may be taken; said, never in the way
                $busy = Theatre::clashes($business_id, $mother->id, $b->scheduled_at, ['est_minutes' => $b->est_minutes, 'surgeon_id' => $b->surgeon_id, 'anaesthetist_id' => $b->anaesthetist_id, 'room' => $b->room], $b->id);

                return [__('caesar.saved_booked', ['name' => $mother->name]).($busy ? ' '.__('caesar.room_busy', ['what' => implode(' ', $busy)]) : ''), $go];
            }
            if (Theatre::mayBook() && $c->ask && $c->ask->procedure_id) {
                return [__('caesar.saved_choose'), url('theatre/create?ask='.$c->ask->id)];
            }

            return [__($c->urgency === 'planned' ? 'caesar.saved_asked' : 'caesar.saved_called'), $home];
        });
    }

    public function back(Request $request, $id)
    {
        $business_id = $this->open(Care::mayDecide());
        $c = Caesarean::forBusiness($business_id)->with(['ask', 'booking'])->findOrFail($id);

        return $this->answer(function () use ($c, $request) {
            Care::takeBack($c, $request->input('note'), auth()->user());

            return [__('caesar.back_ok'), null];
        });
    }

    /** On the page of the operation: why, and when it was decided. */
    public function explain(Request $request, $id)
    {
        $business_id = $this->open(Theatre::mayRun() || Theatre::mayBook() || Care::mayWriteBirth());
        $b = TheatreBooking::forBusiness($business_id)->with('procedure')->findOrFail($id);

        return $this->answer(function () use ($b, $request) {
            Care::explain($b, $request->all(), auth()->id());

            return [__('caesar.reasons_saved'), null];
        });
    }
}
