<?php

namespace App\Http\Controllers;

use App\HospitalReferral;
use App\Http\Controllers\Concerns\RegisterPages;
use App\Utils\BloodBank;
use App\Utils\ClinicAppointments;
use App\Utils\ClinicDocuments;
use App\Utils\ClinicQueue;
use App\Utils\HospitalReferrals as Ref;
use Illuminate\Http\Request;

/** Patients sent to another hospital, and those other hospitals send here (App\Utils\HospitalReferrals). */
class HospitalReferralController extends Controller
{
    use RegisterPages;

    private function open($ok): int
    {
        $mods = session('business.enabled_modules', []);
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Ref::ready(), 404);
        abort_unless($ok, 403, 'Unauthorized action.');

        return (int) session('user.business_id');
    }

    public function index(Request $request)
    {
        $bid = $this->open(Ref::mayLook(auth()->user()));
        $in = $request->input('tab') !== 'out';
        if (! $request->filled('tab') && ! HospitalReferral::where('to_business_id', $bid)->exists()) {
            $in = false;
        }
        $list = HospitalReferral::where($in ? 'to_business_id' : 'business_id', $bid)->with(['appointment', 'patient', 'from', 'sender'])->orderByDesc('id')->paginate(30)->appends(['tab' => $in ? 'in' : 'out']);

        return view('referrals.index', compact('list', 'in'));
    }

    private function context(int $bid, Request $request): array
    {
        $ctx = ClinicDocuments::context($bid, $request->only(['contact_id', 'visit_id', 'consultation_id', 'admission_id']), auth()->id());
        abort_unless((bool) $ctx['contact'], 404);

        return $ctx;
    }

    public function create(Request $request)
    {
        $bid = $this->open(Ref::maySend(auth()->user()));
        $ctx = $this->context($bid, $request);
        $targets = Ref::targets($bid);
        $spec = array_diff_key(ClinicDocuments::spec('referral'), array_flip(['to_facility', 'to_department', 'urgency']));

        return view('referrals.new', ['ctx' => $ctx, 'p' => $ctx['contact'], 'targets' => $targets, 'services' => collect($targets)->pluck('name', 'skey')->sort(SORT_NATURAL | SORT_FLAG_CASE)->all(),
            'v' => Ref::defaults($ctx, $bid), 'spec' => $spec, 'gaps' => \App\Utils\PatientProfile::missing($bid, $ctx['contact']->id), 'ids' => array_filter($request->only(['contact_id', 'visit_id', 'consultation_id', 'admission_id']))]);
    }

    /** Free times of a doctor of another hospital, as on its public page. */
    public function times(Request $request)
    {
        $bid = $this->open(Ref::maySend(auth()->user()));
        $t = Ref::targets($bid)[(string) $request->input('to')] ?? null;

        return response()->json($t ? Ref::times($t, $request->input('date')) : ['days' => [], 'slots' => []]);
    }

    public function store(Request $request)
    {
        $bid = $this->open(Ref::maySend(auth()->user()));
        $ctx = $this->context($bid, $request);

        return $this->answer(function (&$go) use ($bid, $ctx, $request) {
            $r = Ref::send($bid, $ctx, $request->all(), auth()->user());
            $go = url('referrals/'.$r->id);

            return __($r->appointment_id ? 'refer.ok_sent_time' : ($r->to_business_id ? 'refer.ok_sent' : 'refer.ok_letter'), ['place' => $r->to_name]);
        });
    }

    public function show($id)
    {
        $u = auth()->user();
        $bid = $this->open(Ref::mayLook($u));
        $r = Ref::find($bid, $id);
        $mine = Ref::mine($r, $bid);
        if ($mine) {
            Ref::note($r, $u);
        }

        return view('referrals.show', ['r' => $r, 'mine' => $mine, 'st' => Ref::state($r), 'read' => Ref::mayRead($u), 'doctors' => $mine ? [] : ClinicQueue::doctors($bid), 'files' => $mine ? [] : Ref::files($r)]);
    }

    /** Free times here, to give one. */
    public function ownTimes(Request $request, $id)
    {
        $bid = $this->open(Ref::mayReceive(auth()->user()));
        $r = Ref::find($bid, $id);
        $doctor = (int) $request->input('doctor');
        if (Ref::mine($r, $bid) || ! isset(ClinicQueue::doctors($bid)[$doctor])) {
            return response()->json(['days' => [], 'slots' => []]);
        }
        $d = BloodBank::date($request->input('date'));
        $days = \App\Utils\VisitingDays::daysOf(\App\Utils\VisitingDays::hours($bid, $doctor), [], 12, 120);

        return response()->json(['days' => array_values(array_map(fn ($x) => ['date' => $x->toDateString(), 'label' => \App\Utils\VisitingDays::dayWords($x)], array_filter($days, fn ($x) => ! ClinicAppointments::isDayOff($bid, $doctor, $x)))),
            'slots' => $d && ! $d->lt(today()) ? collect(ClinicAppointments::slots($bid, $doctor, $d))->where('state', 'free')->pluck('start')->values() : []]);
    }

    public function act(Request $request, $id, $what)
    {
        $u = auth()->user();
        $bid = $this->open(Ref::mayLook($u));
        $r = Ref::find($bid, $id);
        $mine = Ref::mine($r, $bid);
        // the hospital that sends takes back; the other does the rest
        abort_unless($mine ? $what === 'cancel' && Ref::maySend($u) : $what !== 'cancel' && Ref::mayReceive($u), 403, 'Unauthorized action.');

        return $this->answer(function (&$go) use ($r, $what, $request, $u) {
            switch ($what) {
                case 'cancel':
                    Ref::cancel($r, $request->input('reason'), $u);

                    return __('refer.ok_cancelled');
                case 'received':
                    Ref::received($r, $u);

                    return __('refer.ok_received', ['place' => $r->from->name]);
                case 'decline':
                    Ref::decline($r, $request->input('reason'), $u);

                    return __('refer.ok_declined', ['place' => $r->from->name]);
                case 'time':
                    Ref::giveTime($r, $request->all(), $u);

                    return __('refer.ok_time', ['place' => $r->from->name]);
                case 'file':
                    $c = Ref::file($r, $u, $request->input('patient'));
                    if ($r->urgency === 'emergency' && ($u->can('emergency.register') || $u->can('visit.receive_patients'))) {
                        $go = url('clinic/emergency/create?contact_id='.$c->id);
                    } elseif ($u->can('visit.create')) {
                        $go = url('visits/create?contact_id='.$c->id);
                    }

                    return __('refer.ok_file', ['name' => $c->name]);
            }
        });
    }
}
