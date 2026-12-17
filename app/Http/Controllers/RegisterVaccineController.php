<?php

namespace App\Http\Controllers;

use App\Contact;
use App\Http\Controllers\Concerns\RegisterPages;
use App\Utils\Registers as R;
use App\Utils\Vaccines;
use App\Vaccination;
use App\VaccineBatch;
use App\VaccineFile;
use Illuminate\Http\Request;

/** Vaccination (App\Utils\Vaccines): the day, the card of a person, the batches. */
class RegisterVaccineController extends Controller
{
    use RegisterPages;

    public function index()
    {
        $business_id = $this->open(R::may('vaccine'));

        return view('registers.vaccine.board', ['b' => Vaccines::board($business_id)]);
    }

    public function late()
    {
        $business_id = $this->open(R::may('vaccine'));
        $list = Vaccines::late($business_id)->with('patient.patientDetails')->paginate(50);

        return view('registers.vaccine.late', ['list' => $list, 'lines' => $list->getCollection()->map(fn ($f) => Vaccines::line($f))->filter(fn ($x) => $x['due'])]);
    }

    public function all(Request $request)
    {
        $business_id = $this->open(R::may('vaccine'));
        $q = trim((string) $request->input('q'));
        $list = VaccineFile::forBusiness($business_id)->with('patient.patientDetails')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('card_no', 'like', "%$q%")->orWhere('guardian', 'like', "%$q%")->orWhereHas('patient', fn ($c) => $c->where('name', 'like', "%$q%")->orWhere('mobile', 'like', "%$q%"))))
            ->orderByDesc('id')->paginate(50)->appends(['q' => $q]);

        return view('registers.vaccine.list', ['list' => $list, 'q' => $q]);
    }

    public function newPerson(Request $request)
    {
        $business_id = $this->open(R::may('vaccine'));

        return $this->answer(function (&$go) use ($business_id, $request) {
            $c = Vaccines::newPerson($business_id, $request->all(), auth()->id());
            $go = url('registers/vaccines/card/'.$c->id);

            return __('reg.ok_person', ['name' => $c->name]);
        });
    }

    private function person($id): Contact
    {
        return R::patient($this->open(R::may('vaccine')), $id) ?: abort(404);
    }

    public function card($id)
    {
        $c = $this->person($id);
        $file = VaccineFile::forBusiness($c->business_id)->where('contact_id', $c->id)->first() ?: new VaccineFile(['business_id' => $c->business_id, 'contact_id' => $c->id]);
        $given = Vaccines::given($c->business_id, $c->id);
        $plan = Vaccines::plan($c, $file, $given);
        if ($file->exists) {
            Vaccines::refresh($file, $c);
        }

        return view('registers.vaccine.card', ['c' => $c, 'file' => $file, 'plan' => $plan, 'given' => $given, 'batches' => Vaccines::batches($c->business_id), 'phone' => Vaccines::phone($file->setRelation('patient', $c)), 'pregnant' => R::sex($c) === 'F' && Vaccines::pregnant($c->business_id, $c->id)]);
    }

    public function give(Request $request, $id)
    {
        $c = $this->person($id);

        return $this->answer(function () use ($c, $request) {
            $l = Vaccines::give($c->business_id, $c, $request->all(), auth()->id());
            $f = VaccineFile::forBusiness($c->business_id)->where('contact_id', $c->id)->first();

            return trans_choice('reg.ok_given', count($l), ['n' => count($l), 'what' => implode(', ', array_map(fn ($x) => Vaccines::name($x->vaccine, $x->dose), $l))]).($f && $f->next_on ? ' '.__('reg.next_is', ['date' => $f->next_on->format('d/m/Y')]) : '');
        });
    }

    public function elsewhere(Request $request, $id)
    {
        $c = $this->person($id);

        return $this->answer(function () use ($c, $request) {
            $n = Vaccines::elsewhere($c->business_id, $c, $request->all(), auth()->id());

            return $n ? trans_choice('reg.ok_copied', $n, ['n' => $n]) : __('reg.ok_saved');
        });
    }

    public function course(Request $request, $id)
    {
        $c = $this->person($id);

        return $this->answer(function () use ($c, $request) {
            $f = Vaccines::file($c->business_id, $c->id, auth()->id());
            $request->filled('undo') ? Vaccines::unbegin($f, $request->input('undo')) : Vaccines::begin($f, $request->all());

            return __('reg.ok_saved');
        });
    }

    public function close(Request $request, $id)
    {
        $c = $this->person($id);

        return $this->answer(function () use ($c, $request) {
            Vaccines::close(Vaccines::file($c->business_id, $c->id, auth()->id()), $request->all());

            return __('reg.ok_saved');
        });
    }

    private function dose($id): Vaccination
    {
        return Vaccination::forBusiness($this->open(R::may('vaccine')))->valid()->findOrFail($id);
    }

    public function after(Request $request, $id)
    {
        $x = $this->dose($id);

        return $this->answer(function () use ($x, $request) {
            Vaccines::after($x, $request->all());

            return $x->after_serious ? [__('reg.ok_after_serious')] : __('reg.ok_saved');
        });
    }

    public function void(Request $request, $id)
    {
        $x = $this->dose($id);

        return $this->answer(function () use ($x, $request) {
            $money = Vaccines::void($x, $request->all(), auth()->id());

            return $money ? [__('reg.ok_void').' '.$money] : __('reg.ok_void');
        });
    }

    public function paper(Request $request, $id)
    {
        $c = $this->person($id);
        $file = VaccineFile::forBusiness($c->business_id)->where('contact_id', $c->id)->first();

        return view('registers.vaccine.paper_card', ['business' => $this->language($request), 'c' => $c, 'file' => $file, 'plan' => Vaccines::plan($c, $file)]);
    }

    // ------------------------------------------------------------------ the batches

    public function stock(Request $request)
    {
        $business_id = $this->open(R::may('vaccine'));
        $old = $request->boolean('old');
        $l = VaccineBatch::forBusiness($business_id)->withCount('given')->with('by')->when($old, fn ($q) => $q->whereNotNull('finished_on')->orderByDesc('finished_on')->limit(200), fn ($q) => $q->whereNull('finished_on')->orderBy('expires_on'))->get();

        return view('registers.vaccine.stock', ['list' => $l->each(fn ($b) => $b->left = $b->doses - $b->thrown - $b->given_count)->groupBy('vaccine'), 'old' => $old]);
    }

    public function receive(Request $request)
    {
        $business_id = $this->open(R::may('vaccine'));

        return $this->answer(function () use ($business_id, $request) {
            $b = Vaccines::receive($business_id, $request->all(), auth()->id());

            return __('reg.ok_batch', ['no' => $b->number, 'what' => Vaccines::name($b->vaccine)]);
        });
    }

    public function batch(Request $request, $id, $what)
    {
        $b = VaccineBatch::forBusiness($this->open(R::may('vaccine')))->findOrFail($id);
        abort_unless(in_array($what, ['throw', 'finish'], true), 404);

        return $this->answer(function () use ($b, $what, $request) {
            $what === 'throw' ? Vaccines::throwDoses($b, $request->all()) : Vaccines::finish($b);

            return __('reg.ok_saved');
        });
    }
}
