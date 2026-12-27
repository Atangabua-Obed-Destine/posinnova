<?php

namespace App\Http\Controllers;

use App\AnaesthesiaVisit;
use App\Consultation;
use App\Contact;
use App\Procedure;
use App\SurgeryAsk;
use App\TheatreBooking;
use App\Utils\ClinicAppointments;
use App\Utils\ClinicSettings;
use App\Utils\SurgeryPlan as Plan;
use App\Utils\TheatreCosts;
use App\Utils\TheatreException;
use App\Utils\TheatreSafety as Theatre;
use Illuminate\Http\Request;

/** PosInnova hospital: before an operation: the requests of the doctors, the anaesthetist's visit, the patient's sheet (App\Utils\SurgeryPlan). */
class SurgeryPlanController extends Controller
{
    private function open($ok): int
    {
        $mods = session('business.enabled_modules', []);
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Plan::on(session('user.business_id')), 404);
        abort_unless($ok, 403, 'Unauthorized action.');

        return (int) session('user.business_id');
    }

    /** As TheatreController::answer: {success, msg, go}, or what is refused / asked first. */
    private function answer(callable $do)
    {
        try {
            $r = $do();
            [$msg, $go] = is_array($r) ? $r : [$r, null];
            session()->flash('status', ['success' => true, 'msg' => $msg]);

            return response()->json(['success' => true, 'msg' => $msg, 'go' => $go]);
        } catch (TheatreException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage(), 'errors' => (object) $e->items, 'ask' => $e->ask, 'why' => $e->why]);
        } catch (\Illuminate\Database\QueryException $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return response()->json(['success' => false, 'msg' => __('messages.something_went_wrong'), 'errors' => (object) [], 'ask' => []]);
        }
    }

    private function booking($business_id, $id): TheatreBooking
    {
        return TheatreBooking::forBusiness($business_id)->with(array_merge(Theatre::WITH, ['anaesthesiaVisits.by', 'anaesthesiaVisits.condBy']))->findOrFail($id);
    }

    private function request($business_id, $id): SurgeryAsk
    {
        return SurgeryAsk::forBusiness($business_id)->with(['patient.patientDetails', 'by', 'anaesthesiaVisits.by', 'anaesthesiaVisits.condBy'])->findOrFail($id);
    }

    // ------------------------------------------------------------------ the page "Before surgery"

    public function board()
    {
        $business_id = $this->open(Theatre::mayPlan() || Plan::mayAsk());

        return view('theatre.before', ['bid' => $business_id, 'asks' => Plan::waitingList($business_id), 'see' => Plan::toSee($business_id),
            'closed' => SurgeryAsk::forBusiness($business_id)->where('status', 'dropped')->where('closed_at', '>=', now()->subDays(30))->with(['patient.patientDetails', 'by'])->orderByDesc('closed_at')->limit(40)->get()]);
    }

    public function settings(Request $request)
    {
        $business_id = $this->open(TheatreCosts::mayManage());

        return $this->answer(function () use ($business_id, $request) {
            $err = [];
            $out = [];
            if (! in_array($request->input('anv_need'), Plan::NEED, true)) {
                $err['anv_need'] = __('oppre.e_need');
            }
            foreach (['anv_days' => [1, 365], 'anv_food' => [2, 24], 'anv_water' => [0, 12], 'anv_arrive' => [0, 48]] as $k => [$min, $max]) {
                $v = trim((string) $request->input($k));
                if (! ctype_digit($v) || $v < $min || $v > $max) {
                    $err[$k] = __('oppre.e_between', ['min' => $min, 'max' => $max]);
                }
                $out[$k] = (int) $v;
            }
            if (! isset($err['anv_food']) && ! isset($err['anv_water']) && $out['anv_food'] < $out['anv_water']) {
                $err['anv_food'] = __('oppre.e_food_water');
            }
            $fee = trim((string) $request->input('anv_fee')) === '' ? 0.0 : (float) (new \App\Utils\Util())->num_uf($request->input('anv_fee'));
            if ($fee < 0 || $fee > 10000000) {
                $err['anv_fee'] = __('oppre.e_fee');
            }
            if ($err) {
                throw TheatreException::items($err);
            }
            ClinicSettings::put($business_id, $out + ['anv_need' => $request->input('anv_need'), 'anv_fee' => round($fee, 4), 'anv_words' => mb_substr(trim((string) $request->input('anv_words')), 0, 800)]);

            return __('oppre.settings_saved');
        });
    }

    // ------------------------------------------------------------------ asked by a doctor

    /** From the page of a consultation, or of a stay. */
    public function ask(Request $request)
    {
        $business_id = $this->open(Plan::mayAsk());

        return $this->answer(function () use ($business_id, $request) {
            $c = $request->filled('consultation_id') ? Consultation::forBusiness($business_id)->findOrFail((int) $request->input('consultation_id')) : null;
            $patient = Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->findOrFail($c ? $c->contact_id : (int) $request->input('contact_id'));
            [$err, $d] = Plan::readAsk($business_id, $request->all());
            if ($err) {
                throw TheatreException::items($err);
            }
            $a = Plan::ask($business_id, $patient, $d, auth()->id(), $c);

            return $request->boolean('day') && Theatre::mayBook() ? [__('oppre.asked'), url('theatre/create?ask='.$a->id)] : __('oppre.asked');
        });
    }

    public function waiting(Request $request, $id)
    {
        $a = $this->request($this->open(Plan::mayAsk() || Theatre::mayRun()), $id);

        return $this->answer(function () use ($a, $request) {
            Plan::waiting($a, $request->all());

            return __('oppre.waiting_saved');
        });
    }

    public function drop(Request $request, $id)
    {
        $a = $this->request($this->open(Plan::mayAsk()), $id);

        return $this->answer(function () use ($a, $request) {
            Plan::drop($a, $request->input('drop_reason'), $request->input('drop_note'), auth()->id());

            return __('oppre.dropped');
        });
    }

    public function reopen($id)
    {
        $a = $this->request($this->open(Plan::mayAsk()), $id);

        return $this->answer(function () use ($a) {
            Plan::reopen($a);

            return __('oppre.reopened');
        });
    }

    /** A cancelled operation that is still needed. */
    public function keep($id)
    {
        $b = $this->booking($this->open(Theatre::mayBook()), $id);

        return $this->answer(function () use ($b) {
            $a = Plan::keep($b, auth()->id());

            return [__('oppre.reopened'), url('theatre/before').'#ask'.$a->id];
        });
    }

    // ------------------------------------------------------------------ the anaesthetist's visit

    private function form($on, $url, $back)
    {
        $as = $on instanceof TheatreBooking ? $on : (new TheatreBooking(['business_id' => $on->business_id, 'contact_id' => $on->contact_id, 'status' => 'scheduled', 'scheduled_at' => now()]));

        return view('theatre.anaesthesia', ['on' => $on, 'b' => $on instanceof TheatreBooking ? $on : null, 'v' => $on->anaesthesiaVisits->first(), 'url' => $url, 'back' => $back, 'facts' => Theatre::facts($as),
            'known' => Plan::known($on->business_id, $on->contact_id), 'fee' => Plan::fee($on->business_id), 'charged' => $on->anaesthesiaVisits->whereNotNull('fee_transaction_id')->isNotEmpty()]);
    }

    public function visit($id)
    {
        $b = $this->booking($this->open(Plan::mayVisit()), $id);
        if (! Plan::before($b)) {
            return redirect('theatre/'.$b->id)->with('status', ['success' => false, 'msg' => __('theatre.e_started')]);
        }

        return $this->form($b, url('theatre/'.$b->id.'/anaesthesia'), url('theatre/'.$b->id));
    }

    public function saveVisit(Request $request, $id)
    {
        $b = $this->booking($this->open(Plan::mayVisit()), $id);

        return $this->answer(function () use ($b, $request) {
            $v = Plan::visit($b, $request->all(), auth()->id());

            return [__('oppre.saved_'.$v->decision), url('theatre/'.$b->id).'#th_anv'];
        });
    }

    public function visitOfAsk($id)
    {
        $a = $this->request($this->open(Plan::mayVisit()), $id);
        if ($a->status !== 'open') {
            return redirect($a->status === 'booked' && $a->theatre_booking_id ? 'theatre/'.$a->theatre_booking_id : 'theatre/before')->with('status', ['success' => false, 'msg' => __($a->status === 'booked' ? 'oppre.e_booked' : 'oppre.e_closed')]);
        }

        return $this->form($a, url('theatre/asks/'.$a->id.'/anaesthesia'), url('theatre/before').'#ask'.$a->id);
    }

    public function saveVisitOfAsk(Request $request, $id)
    {
        $a = $this->request($this->open(Plan::mayVisit()), $id);

        return $this->answer(function () use ($a, $request) {
            $v = Plan::visit($a, $request->all(), auth()->id());

            return [__('oppre.saved_'.$v->decision), url('theatre/before').'#ask'.$a->id];
        });
    }

    /** "Yes, when...": it is done now. */
    public function condition($id)
    {
        $business_id = $this->open(Theatre::mayPrepare());
        $v = AnaesthesiaVisit::forBusiness($business_id)->with('ask')->findOrFail($id);

        return $this->answer(function () use ($v) {
            Plan::condition($v, auth()->id());

            return __('oppre.cond_saved');
        });
    }

    // ------------------------------------------------------------------ on paper

    private function language(Request $request)
    {
        if (in_array($request->input('lang'), ['en', 'fr'], true)) {
            app()->setLocale($request->input('lang'));
        }
    }

    public function paperVisit(Request $request, $id)
    {
        $business_id = $this->open(Theatre::maySee());
        $v = AnaesthesiaVisit::forBusiness($business_id)->with(['patient.patientDetails', 'by', 'condBy', 'booking', 'ask'])->findOrFail($id);
        $this->language($request);

        return view('theatre.paper_anaesthesia', ['v' => $v, 'on' => $v->booking ?: $v->ask, 'business' => \App\Business::find($business_id)]);
    }

    /** What the patient does before the operation. */
    public function paperPatient(Request $request, $id)
    {
        $business_id = $this->open(Theatre::maySee());
        $b = $this->booking($business_id, $id);
        abort_unless($b->status === 'scheduled', 404);
        $this->language($request);

        return view('theatre.paper_before', ['b' => $b, 'lines' => Plan::advice($b), 'business' => \App\Business::find($business_id)]);
    }

    /** The same on the patient's telephone, in the patient's language: WhatsApp opens with the words ready. */
    public function sendPatient($id)
    {
        $business_id = $this->open(Theatre::maySee());
        $b = $this->booking($business_id, $id);
        abort_unless($b->status === 'scheduled', 404);
        $lang = optional(optional($b->patient)->patientDetails)->whatsapp_language;
        $this->language(new Request(['lang' => $lang]));
        $link = ClinicAppointments::whatsappLink($business_id, optional($b->patient)->mobile, Plan::message($b));

        return $link ? redirect()->away($link) : redirect('theatre/'.$b->id)->with('status', ['success' => false, 'msg' => __('oppre.e_phone')]);
    }
}
