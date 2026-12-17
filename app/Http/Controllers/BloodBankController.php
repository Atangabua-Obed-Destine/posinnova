<?php

namespace App\Http\Controllers;

use App\BloodBag;
use App\BloodDonation;
use App\BloodDonor;
use App\BloodIssue;
use App\BloodReading;
use App\BloodRequest;
use App\Contact;
use App\Utils\BloodBank as Bank;
use App\Utils\BloodCare as Care;
use App\Utils\TheatreException;
use App\Utils\WardCare;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** The blood bank (App\Utils\BloodBank) and the blood of a patient (App\Utils\BloodCare). */
class BloodBankController extends Controller
{
    private function open($ok): int
    {
        $mods = session('business.enabled_modules', []);
        $business_id = (int) session('user.business_id');
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Bank::on($business_id), 404);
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
            $twice = str_contains($e->getMessage(), 'blood_bags_business_id_number_unique');
            if (! $twice) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            }

            return response()->json(['success' => false, 'msg' => __($twice ? 'blood.e_number_just' : 'messages.something_went_wrong'), 'errors' => (object) [], 'ask' => []]);
        }
    }

    private function day(Request $request, $key, Carbon $default): Carbon
    {
        return Bank::date($request->input($key)) ?: $default;
    }

    // ------------------------------------------------------------------ the blood bank

    public function index()
    {
        $business_id = $this->open(Bank::mayLook());

        return view('blood.index', ['b' => Bank::board($business_id), 'work' => Bank::mayWork()]);
    }

    /** Patients by name, phone or file number (the laboratory has no access to the patients' files). */
    public function findPatient(Request $request)
    {
        $business_id = $this->open(Bank::mayWork() || Care::mayAsk());
        $q = trim((string) $request->input('q'));
        $l = Contact::leftjoin('patient_details as pd', 'contacts.id', '=', 'pd.contact_id')->where('contacts.business_id', $business_id)->onlyPatients()->whereNull('pd.deceased_at')
            ->where(fn ($w) => $w->where('contacts.name', 'like', "%$q%")->orWhere('contacts.mobile', 'like', "%$q%")->orWhere('pd.file_number', 'like', "%$q%"))
            ->select('contacts.id', 'contacts.name', 'pd.file_number')->orderBy('contacts.name')->limit(20)->get();

        return response()->json(['results' => $l->map(fn ($p) => ['id' => $p->id, 'text' => $p->name.($p->file_number ? ' ('.$p->file_number.')' : '')])]);
    }

    // ------------------------------------------------------------------ the donors

    public function donors(Request $request)
    {
        $business_id = $this->open(Bank::mayWork());
        $q = trim((string) $request->input('q'));
        $groups = array_values(array_intersect(Bank::GROUPS, explode(',', (string) $request->input('group'))));
        $ready = $request->boolean('ready');
        if ($ready) {
            $list = Bank::callable($business_id, $groups ?: Bank::GROUPS, 200);
        } else {
            $list = BloodDonor::forBusiness($business_id)->when($groups, fn ($w) => $w->whereIn('blood_group', $groups))
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%$q%")->orWhere('phone', 'like', "%$q%")->orWhere('id_number', 'like', "%$q%")))
                ->orderByDesc('id')->paginate(50)->appends($request->only('q', 'group'));
        }

        return view('blood.donors', ['list' => $list, 'q' => $q, 'groups' => $groups, 'ready' => $ready]);
    }

    /** For the list to search in, when somebody comes to give. */
    public function findDonor(Request $request)
    {
        $business_id = $this->open(Bank::mayWork());
        $q = trim((string) $request->input('q'));
        $l = BloodDonor::forBusiness($business_id)->where(fn ($w) => $w->where('name', 'like', "%$q%")->orWhere('phone', 'like', "%$q%"))->orderBy('name')->limit(20)->get();

        return response()->json(['results' => $l->map(function ($d) {
            [$can, $from] = Bank::canGive($d);

            return ['id' => $d->id, 'text' => implode(' · ', array_filter([$d->name, $d->phone, $d->blood_group])), 'sex' => $d->sex, 'age' => $d->age, 'phone' => $d->phone, 'can' => $can,
                'say' => $can === 'ok' ? null : ($can === 'never' ? __('blood.fit_never') : __('blood.from_day', ['date' => $from->format('d/m/Y')]))];
        })]);
    }

    public function donateForm(Request $request)
    {
        $business_id = $this->open(Bank::mayWork());
        $donor = $request->filled('donor_id') ? BloodDonor::forBusiness($business_id)->find($request->input('donor_id')) : null;
        $patient = $request->filled('for') ? Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->find($request->input('for')) : null;

        return view('blood.donate', ['donor' => $donor, 'patient' => $patient]);
    }

    public function donate(Request $request)
    {
        $business_id = $this->open(Bank::mayWork());

        return $this->answer(function (&$go) use ($business_id, $request) {
            $d = Bank::donate($business_id, $request->all(), auth()->id(), $request->boolean('sure'));
            if ($d->outcome === 'given') {
                $bag = $d->bags()->first();
                $go = url('blood-bank/bags/'.$bag->id);

                return __('blood.given_saved', ['n' => $bag->number]);
            }
            $go = url('blood-bank/donors/'.$d->donor_id);

            return __('blood.refused_saved');
        });
    }

    public function donor($id)
    {
        $business_id = $this->open(Bank::mayWork());
        $d = BloodDonor::forBusiness($business_id)->with(['donations.bags', 'donations.patient', 'donations.by', 'donations.teller'])->findOrFail($id);

        return view('blood.donor', ['d' => $d, 'can' => Bank::canGive($d)]);
    }

    public function changeDonor(Request $request, $id)
    {
        $business_id = $this->open(Bank::mayWork());
        $d = BloodDonor::forBusiness($business_id)->findOrFail($id);

        return $this->answer(function () use ($d, $request) {
            Bank::changeDonor($d, $request->all(), auth()->id());

            return __('blood.saved');
        });
    }

    public function told($id)
    {
        $business_id = $this->open(Bank::mayWork());
        $d = BloodDonation::forBusiness($business_id)->findOrFail($id);

        return $this->answer(function () use ($d) {
            Bank::told($d, auth()->id());

            return __('blood.told_saved');
        });
    }

    // ------------------------------------------------------------------ the bags

    public function bags(Request $request)
    {
        $business_id = $this->open(Bank::mayWork());
        $status = in_array($request->input('status'), ['to_test', 'free', 'held', 'out', 'used', 'thrown', 'sent', 'all'], true) ? $request->input('status') : 'free';
        $q = trim((string) $request->input('q'));
        $group = in_array($request->input('group'), Bank::GROUPS, true) ? $request->input('group') : null;
        $list = BloodBag::forBusiness($business_id)->with(['issue.patient', 'donation'])->when($q !== '', fn ($w) => $w->where('number', 'like', "%$q%"))->when($group, fn ($w) => $w->where('blood_group', $group))
            ->when($q === '' && $status !== 'all', fn ($w) => $w->where('status', $status))
            ->when(in_array($status, Bank::HERE, true), fn ($w) => $w->orderBy('expires_on'), fn ($w) => $w->orderByDesc('updated_at'))->orderBy('id')->paginate(50)->appends($request->only('status', 'q', 'group'));
        $n = BloodBag::forBusiness($business_id)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('blood.bags', ['list' => $list, 'status' => $q !== '' ? 'all' : $status, 'q' => $q, 'group' => $group, 'n' => $n]);
    }

    private function bag($business_id, $id): BloodBag
    {
        return BloodBag::forBusiness($business_id)->with(['donation.donor', 'donation.patient', 'patient', 'parent', 'parts', 'issues.patient', 'issues.request', 'tester', 'thrower', 'by'])->findOrFail($id);
    }

    public function showBag($id)
    {
        $business_id = $this->open(Bank::mayWork());

        return view('blood.bag', ['g' => $this->bag($business_id, $id)]);
    }

    public function receiveForm(Request $request)
    {
        $business_id = $this->open(Bank::mayWork());
        $patient = $request->filled('for') ? Contact::where('business_id', $business_id)->onlyPatients()->find($request->input('for')) : null;
        $places = BloodBag::forBusiness($business_id)->whereNotNull('facility')->distinct()->orderBy('facility')->limit(40)->pluck('facility');

        return view('blood.receive', ['patient' => $patient, 'places' => $places, 'request_id' => (int) $request->input('request')]);
    }

    public function receive(Request $request)
    {
        $business_id = $this->open(Bank::mayWork());

        return $this->answer(function (&$go) use ($business_id, $request) {
            $l = Bank::receive($business_id, $request->all(), auth()->id());
            $back = $request->input('request_id') ? BloodRequest::forBusiness($business_id)->find($request->input('request_id')) : null;
            $go = $l[0]->status === 'to_test' && count($l) === 1 ? url('blood-bank/bags/'.$l[0]->id) : ($back ? url('blood-bank/requests/'.$back->id) : url('blood-bank/bags?status='.$l[0]->status));

            return trans_choice('blood.received_saved', count($l), ['n' => count($l)]);
        });
    }

    public function testBag(Request $request, $id)
    {
        $g = $this->bag($this->open(Bank::mayWork()), $id);

        return $this->answer(function () use ($g, $request) {
            $x = Bank::test($g, $request->all(), auth()->id(), $request->boolean('sure'));

            return __(['free' => 'blood.tested_free', 'thrown' => 'blood.tested_thrown'][$x->status] ?? 'blood.tested_part', ['n' => $x->number]);
        });
    }

    public function throwBag(Request $request, $id)
    {
        $g = $this->bag($this->open(Bank::mayWork()), $id);

        return $this->answer(function () use ($g, $request) {
            Bank::throwAway($g, $request->input('reason'), $request->input('note'), auth()->id());

            return __('blood.thrown_saved', ['n' => $g->number]);
        });
    }

    public function throwPast()
    {
        $business_id = $this->open(Bank::mayWork());

        return $this->answer(function () use ($business_id) {
            $n = Bank::throwPast($business_id, auth()->id());

            return trans_choice('blood.past_saved', $n, ['n' => $n]);
        });
    }

    public function sendBag(Request $request, $id)
    {
        $g = $this->bag($this->open(Bank::mayWork()), $id);

        return $this->answer(function () use ($g, $request) {
            Bank::send($g, $request->input('facility'), auth()->id());

            return __('blood.sent_saved', ['n' => $g->number]);
        });
    }

    public function splitBag(Request $request, $id)
    {
        $g = $this->bag($this->open(Bank::mayWork()), $id);

        return $this->answer(function () use ($g, $request) {
            $l = Bank::split($g, $request->all(), auth()->id());

            return __('blood.split_saved', ['l' => implode(', ', array_map(fn ($x) => $x->number, $l))]);
        });
    }

    // ------------------------------------------------------------------ blood for a patient

    public function requestList(Request $request)
    {
        $business_id = $this->open(Bank::mayLook());
        $status = in_array($request->input('status'), ['open', 'done', 'cancelled'], true) ? $request->input('status') : null;
        $q = trim((string) $request->input('q'));
        $list = BloodRequest::forBusiness($business_id)->with(['patient.patientDetails', 'issues', 'admission.ward', 'by'])->when($status, fn ($w) => $w->where('status', $status))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('ref_no', 'like', "%$q%")->orWhereHas('patient', fn ($p) => $p->where('name', 'like', "%$q%"))))
            ->orderByDesc('id')->paginate(40)->appends($request->only('status', 'q'));

        return view('blood.requests', ['list' => $list, 'status' => $status, 'q' => $q]);
    }

    public function askForm(Request $request)
    {
        $business_id = $this->open(Care::mayAsk());
        $op = $request->filled('operation') ? \App\TheatreBooking::forBusiness($business_id)->with('patient.patientDetails')->find($request->input('operation')) : null;
        $patient = $op ? $op->patient : ($request->filled('contact_id') ? Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->find($request->input('contact_id')) : null);

        return view('blood.ask', ['patient' => $patient, 'op' => $op, 'facts' => $patient ? Care::facts($business_id, $patient) : null, 'stock' => Bank::stock($business_id)]);
    }

    public function ask(Request $request)
    {
        $business_id = $this->open(Care::mayAsk());

        return $this->answer(function (&$go) use ($business_id, $request) {
            $r = Care::ask($business_id, $request->all(), auth()->id(), $request->boolean('sure'));
            $go = url('blood-bank/requests/'.$r->id);

            return __('blood.asked_saved');
        });
    }

    private function request($id, $ok): BloodRequest
    {
        return BloodRequest::forBusiness($this->open($ok))->with(Care::WITH)->findOrFail($id);
    }

    public function show($id)
    {
        $r = $this->request($id, Care::maySee());
        $work = Bank::mayWork();

        return view('blood.request', ['r' => $r, 'c' => Care::count($r), 'facts' => Care::facts($r->business_id, $r->patient), 'work' => $work, 'give' => Care::mayGive(), 'ask' => Care::mayAsk(),
            'choices' => $work && $r->status === 'open' ? Care::choices($r) : [], 'staff' => Care::mayGive() ? WardCare::staffOptions($r->business_id) : []]);
    }

    public function units(Request $request, $id)
    {
        $r = $this->request($id, Care::mayAsk() || Bank::mayWork());

        return $this->answer(function () use ($r, $request) {
            Care::changeUnits($r, $request->input('units'), auth()->id());

            return __('blood.saved');
        });
    }

    public function cancel(Request $request, $id)
    {
        $r = $this->request($id, Care::mayAsk() || Bank::mayWork());

        return $this->answer(function () use ($r, $request) {
            Care::cancel($r, $request->input('reason'), $request->input('note'), auth()->id());

            return __('blood.cancelled_saved');
        });
    }

    public function group(Request $request, $id)
    {
        $r = $this->request($id, Bank::mayWork());

        return $this->answer(function () use ($r, $request) {
            Care::group($r, $request->all(), auth()->id(), $request->boolean('sure'));

            return __('blood.group_saved', ['g' => $r->patient_group]);
        });
    }

    public function match(Request $request, $id)
    {
        $r = $this->request($id, Bank::mayWork());

        return $this->answer(function () use ($r, $request) {
            $i = Care::match($r, $request->all(), auth()->id(), $request->boolean('sure'));

            return __($i->status === 'bad' ? 'blood.bad_saved' : 'blood.held_saved', ['n' => $i->bag->number]);
        });
    }

    private function issue($id, $ok): BloodIssue
    {
        return BloodIssue::forBusiness($this->open($ok))->with(['bag', 'request', 'readings'])->findOrFail($id);
    }

    public function letGo($id)
    {
        $i = $this->issue($id, Bank::mayWork());

        return $this->answer(function () use ($i) {
            Care::letGo($i, auth()->id());

            return __('blood.let_go_saved', ['n' => $i->bag->number]);
        });
    }

    public function giveOut(Request $request, $id)
    {
        $i = $this->issue($id, Bank::mayWork());

        return $this->answer(function () use ($i, $request) {
            Care::giveOut($i, $request->all(), auth()->id(), $request->boolean('sure'));

            return __('blood.out_saved', ['n' => $i->bag->number]);
        });
    }

    public function takeBack(Request $request, $id)
    {
        $i = $this->issue($id, Bank::mayWork());

        return $this->answer(function () use ($i, $request) {
            $money = Care::takeBack($i, $request->all(), auth()->id());

            return $money ? [__('blood.back_saved', ['n' => $i->bag->number]).' '.$money] : __('blood.back_saved', ['n' => $i->bag->number]);
        });
    }

    public function start(Request $request, $id)
    {
        $i = $this->issue($id, Care::mayGive());

        return $this->answer(function () use ($i, $request) {
            $i = Care::start($i, $request->all(), auth()->id(), $request->boolean('sure'));

            return __('blood.start_saved', ['time' => $i->started_at->copy()->addMinutes(Care::FIRST)->format('H:i')]);
        });
    }

    public function reading(Request $request, $id)
    {
        $i = $this->issue($id, Care::mayGive());

        return $this->answer(function () use ($i, $request) {
            $warn = Care::reading($i, $request->all(), auth()->id());

            return $warn ? [$warn] : __('blood.reading_saved');
        });
    }

    /** Signs written wrongly: whoever wrote them, the same day. */
    public function removeReading($id)
    {
        $business_id = $this->open(Care::mayGive());
        $x = BloodReading::where('business_id', $business_id)->findOrFail($id);

        return $this->answer(function () use ($x) {
            if ((int) $x->recorded_by !== (int) auth()->id() || $x->created_at->lt(now()->subDay())) {
                throw new TheatreException(__('theatre.e_reading_mine'));
            }
            $stay = WardCare::activeAdmission($x->business_id, $x->issue->contact_id);
            if ($stay) {
                \App\NursingVital::where('admission_id', $stay->id)->where('observed_at', $x->taken_at)->where('notes', 'like', '%'.$x->issue->bag->number)->get()->each->delete();
            }
            $x->delete();

            return __('blood.reading_removed');
        });
    }

    public function end(Request $request, $id)
    {
        $i = $this->issue($id, Care::mayGive());

        return $this->answer(function () use ($i, $request) {
            Care::end($i, $request->all(), auth()->id(), $request->boolean('sure'));

            return __('blood.end_saved');
        });
    }

    public function reaction(Request $request, $id)
    {
        $i = $this->issue($id, Care::mayGive() || Bank::mayWork());

        return $this->answer(function () use ($i, $request) {
            Care::reaction($i, $request->all(), auth()->id());

            return __('blood.reaction_saved');
        });
    }

    public function finding(Request $request, $id)
    {
        $i = $this->issue($id, Bank::mayWork());

        return $this->answer(function () use ($i, $request) {
            Care::finding($i, $request->input('finding'), auth()->id());

            return __('blood.saved');
        });
    }

    // ------------------------------------------------------------------ the follow-up, the papers

    public function followUp(Request $request)
    {
        $business_id = $this->open(Bank::mayFollow());
        $to = $this->day($request, 'to', today());
        $from = $this->day($request, 'from', today()->subDays(29));
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $from = $from->max($to->copy()->subDays(366));

        return view('blood.follow', ['r' => Bank::followUp($business_id, $from, $to)]);
    }

    private function language(Request $request): \App\Business
    {
        if (in_array($request->input('lang'), ['en', 'fr'], true)) {
            app()->setLocale($request->input('lang'));
        }

        return \App\Business::findOrFail(session('user.business_id'));
    }

    /** slip: to go with the tube, or to look for blood in another hospital; sheet: the bedside, on paper. */
    public function paper(Request $request, $id, $what)
    {
        abort_unless(in_array($what, ['slip', 'sheet'], true), 404);
        $r = $this->request($id, Care::maySee());

        return view('blood.paper_'.$what, ['business' => $this->language($request), 'r' => $r, 'facts' => Care::facts($r->business_id, $r->patient)]);
    }

    public function label(Request $request, $id)
    {
        $g = $this->bag($this->open(Bank::mayWork()), $id);

        return view('blood.paper_label', ['business' => $this->language($request), 'g' => $g]);
    }

    public function card(Request $request, $id)
    {
        $business_id = $this->open(Bank::mayWork());

        return view('blood.paper_card', ['business' => $this->language($request), 'd' => BloodDonor::forBusiness($business_id)->with('given')->findOrFail($id)]);
    }
}
