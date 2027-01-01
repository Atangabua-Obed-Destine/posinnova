<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RegisterPages;
use App\MindFile;
use App\Utils\AuditSweep;
use App\Utils\MindCare as Mind;
use App\Utils\Registers as R;
use Illuminate\Http\Request;

/** Mental health: only for the people named in Clinic settings; a doctor may ask for somebody (App\Utils\MindCare). */
class RegisterMindController extends Controller
{
    use RegisterPages;

    private function enter(): int
    {
        abort_unless(Mind::ready(), 404);

        return $this->open(Mind::may());
    }

    private function file($id): MindFile
    {
        $f = Mind::find($this->enter(), $id);
        if ($f->number) {
            AuditSweep::openedQuietly($f->business_id, $f->number);
        }

        return $f;
    }

    public function index()
    {
        $bid = $this->enter();

        return view('registers.mind.index', ['asked' => Mind::asked($bid), 'today' => Mind::today($bid), 'late' => Mind::late($bid), 'clinic' => session('business.name')]);
    }

    public function all(Request $request)
    {
        $bid = $this->enter();
        $f = ['status' => in_array($request->input('status'), ['open', 'ended', 'all'], true) ? $request->input('status') : 'open', 'q' => is_scalar($request->input('q')) ? (string) $request->input('q') : ''];

        return view('registers.mind.list', ['list' => Mind::page($bid, $f)->paginate(50)->appends($f), 'f' => $f]);
    }

    public function create(Request $request)
    {
        $bid = $this->enter();
        $p = R::patient($bid, $request->input('contact_id'));
        $had = $p ? MindFile::forBusiness($bid)->where('contact_id', $p->id)->whereIn('status', ['open', 'asked'])->first() : null;
        if ($had) {
            return redirect(url('registers/mind/'.$had->id.($had->status === 'asked' ? '/edit' : '')));
        }

        return view('registers.mind.form', ['f' => null, 'p' => $p]);
    }

    public function store(Request $request)
    {
        $bid = $this->enter();

        return $this->answer(function (&$go) use ($bid, $request) {
            $f = Mind::save($bid, $request->all(), auth()->user());
            $go = url('registers/mind/'.$f->id);

            return __('mind.ok_open', ['n' => $f->number]);
        });
    }

    public function show($id)
    {
        $f = $this->file($id);
        if ($f->status === 'asked') {
            return redirect(url('registers/mind/'.$f->id.'/edit'));
        }

        return view('registers.mind.show', ['f' => $f, 'p' => $f->patient, 'work' => $f->status === 'open' && ! R::dead($f->patient), 'due' => Mind::due($f), 'clinic' => session('business.name')]);
    }

    public function edit($id)
    {
        $f = $this->file($id);
        abort_if($f->status === 'ended', 404);

        return view('registers.mind.form', ['f' => $f, 'p' => $f->patient]);
    }

    public function update(Request $request, $id)
    {
        $f = Mind::find($bid = $this->enter(), $id);

        return $this->answer(function (&$go) use ($bid, $f, $request) {
            $f = Mind::save($bid, $request->all(), auth()->user(), $f);
            $go = url('registers/mind/'.$f->id);

            return __('sickle.ok_save');
        });
    }

    /** talk | plan | next | strike | end | again */
    public function act(Request $request, $id, $what)
    {
        $f = Mind::find($this->enter(), $id);
        $u = auth()->user();
        $in = $request->all();

        return $this->answer(function () use ($f, $u, $in, $what) {
            switch ($what) {
                case 'talk':
                    $t = Mind::talk($f, $in, $u);

                    return $t->risk === 'now' ? [__('mind.ok_talk_now')] : __('mind.ok_talk');
                case 'plan':
                    Mind::plan($f, $in);

                    return __('sickle.ok_save');
                case 'next':
                    Mind::next($f, $in);

                    return __('dental.ok_next');
                case 'strike':
                    Mind::strike($f, $in['talk'] ?? 0, $in, $u);

                    return __('dental.ok_strike');
                case 'end':
                    Mind::end($f, $in, $u);

                    return __('sickle.ok_end');
                case 'again':
                    Mind::again($f);

                    return __('sickle.ok_save');
            }
        });
    }

    /** The person's own plan for hard days, to take home: it does not say what it is about. */
    public function paper(Request $request, $id)
    {
        $f = $this->file($id);
        abort_unless($f->plan, 404);

        return view('registers.mind.paper', ['f' => $f, 'p' => $f->patient, 'business' => $this->language($request)]);
    }

    // ------------------------------------------------------------------ a doctor asks

    public function askForm(Request $request)
    {
        $bid = $this->open(Mind::mayAsk());

        return view('registers.mind.ask', ['p' => R::patient($bid, $request->input('contact_id'))]);
    }

    public function askSend(Request $request)
    {
        $bid = $this->open(Mind::mayAsk());

        return $this->answer(function (&$go) use ($bid, $request) {
            Mind::ask($bid, $request->all(), auth()->user());
            $go = url('patients/'.(int) $request->input('contact_id'));

            return __('mind.ok_ask');
        });
    }
}
