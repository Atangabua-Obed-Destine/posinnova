<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RegisterPages;
use App\SpecialistGuide;
use App\SpecialistGuideLine;
use App\SpecialistGuidePlace;
use App\Utils\SpecialistGuides as G;
use Illuminate\Http\Request;

/** The guides of specialists: made by the superadmin, kept by the accounts named, joined by hospitals (App\Utils\SpecialistGuides). */
class SpecialistGuideController extends Controller
{
    use RegisterPages;

    private function guide($id): SpecialistGuide
    {
        abort_unless(G::ready(), 404);
        $g = SpecialistGuide::findOrFail($id);
        abort_unless(G::mayKeep(auth()->user(), $g), 403, 'Unauthorized action.');

        return $g;
    }

    private function place($id, $pid): SpecialistGuidePlace
    {
        return SpecialistGuidePlace::where('guide_id', $this->guide($id)->id)->findOrFail($pid);
    }

    public function index()
    {
        abort_unless(G::ready(), 404);
        $u = auth()->user();
        $kept = G::kept($u);
        $kept->loadCount(['places', 'lines']);
        $bid = (int) session('user.business_id');
        $join = G::mayJoin($u, $bid);
        $super = $u->can('superadmin');
        abort_unless($super || $join || $kept->isNotEmpty(), 403, 'Unauthorized action.');

        return view('specialist_guides.index', ['kept' => $kept, 'super' => $super, 'join' => $join, 'shows' => $join && G::shows($bid),
            'in' => $join ? SpecialistGuidePlace::where('business_id', $bid)->with('guide')->get() : collect()]);
    }

    public function store(Request $request)
    {
        abort_unless(G::ready() && auth()->user()->can('superadmin'), 403, 'Unauthorized action.');

        return $this->answer(function (&$go) use ($request) {
            $g = G::save($request->except('logo'), auth()->user(), null, $request->file('logo'));
            $go = url('specialist-guides/'.$g->id);

            return __('sguide.ok_made');
        });
    }

    public function show($id)
    {
        $g = $this->guide($id);
        $places = $g->places()->with(['lines', 'business:id,name'])->get();
        $names = \App\User::whereIn('id', (array) $g->managers)->pluck('username')->implode(', ');

        return view('specialist_guides.show', ['g' => $g, 'places' => $places, 'names' => $names, 'super' => auth()->user()->can('superadmin'),
            'live' => $places->whereNotNull('business_id')->mapWithKeys(fn ($p) => [$p->id => G::live($p->business_id)])->all()]);
    }

    public function update(Request $request, $id)
    {
        $g = $this->guide($id);

        return $this->answer(function () use ($g, $request) {
            G::save($request->except('logo'), auth()->user(), $g, $request->file('logo'));

            return __('sguide.ok_saved');
        });
    }

    public function destroy($id)
    {
        $g = $this->guide($id);
        abort_unless(auth()->user()->can('superadmin'), 403, 'Unauthorized action.');

        return $this->answer(function () use ($g) {
            if ($g->places()->exists()) {
                throw new \App\Utils\TheatreException(__('sguide.e_not_empty'));
            }
            $g->delete();

            return __('sguide.ok_gone');
        });
    }

    public function import(Request $request, $id)
    {
        $g = $this->guide($id);

        return $this->answer(function () use ($g, $request) {
            [$n, $h, $old] = G::import($g, (string) $request->input('table'));

            return __('sguide.ok_import', ['n' => $n, 'h' => $h, 'old' => $old]);
        });
    }

    public function storePlace(Request $request, $id)
    {
        $g = $this->guide($id);

        return $this->answer(function (&$go) use ($g, $request) {
            $p = G::savePlace($g, $request->all());
            $go = url('specialist-guides/'.$g->id.'/places/'.$p->id.'/line');

            return __('sguide.ok_place', ['name' => $p->name]);
        });
    }

    public function updatePlace(Request $request, $id, $pid)
    {
        $p = $this->place($id, $pid);

        return $this->answer(function () use ($p, $request) {
            G::savePlace($p->guide, $request->all(), $p);

            return __('sguide.ok_saved');
        });
    }

    public function placeAct($id, $pid, $what)
    {
        $p = $this->place($id, $pid);

        return $this->answer(function () use ($p, $what) {
            if ($what === 'checked') {
                $p->update(['checked_on' => today()]);

                return __('sguide.ok_checked');
            }
            if ($what === 'part') {
                G::leave($p);

                return __('sguide.ok_left');
            }
            G::removePlace($p);

            return __('sguide.ok_gone');
        });
    }

    public function line($id, $pid, $lid = null)
    {
        $p = $this->place($id, $pid);

        return view('specialist_guides.line', ['p' => $p, 'g' => $p->guide, 'l' => $lid ? $p->lines()->findOrFail($lid) : new SpecialistGuideLine(['kind' => 'week']), 'services' => G::services()]);
    }

    public function saveLine(Request $request, $id, $pid, $lid = null)
    {
        $p = $this->place($id, $pid);
        $l = $lid ? $p->lines()->findOrFail($lid) : null;

        return $this->answer(function (&$go) use ($p, $l, $request) {
            G::saveLine($p, $request->all(), $l);
            $go = url('specialist-guides/'.$p->guide_id.($request->input('again') ? '/places/'.$p->id.'/line' : '')).($request->input('again') ? '' : '#p'.$p->id);

            return __('sguide.ok_saved');
        });
    }

    public function removeLine($id, $pid, $lid)
    {
        $l = $this->place($id, $pid)->lines()->findOrFail($lid);

        return $this->answer(function () use ($l) {
            $l->delete();

            return __('sguide.ok_gone');
        });
    }

    /* ---------------- the hospital's side ---------------- */

    public function join(Request $request)
    {
        $bid = (int) session('user.business_id');
        abort_unless(G::ready() && G::mayJoin(auth()->user(), $bid), 403, 'Unauthorized action.');

        return $this->answer(fn () => __('sguide.ok_joined', ['name' => G::join($bid, $request->input('code'), auth()->user())->guide->name]));
    }

    public function leave($pid)
    {
        $bid = (int) session('user.business_id');
        abort_unless(G::ready() && G::mayJoin(auth()->user(), $bid), 403, 'Unauthorized action.');
        $p = SpecialistGuidePlace::where('business_id', $bid)->findOrFail($pid);

        return $this->answer(function () use ($p) {
            G::leave($p);

            return __('sguide.ok_left');
        });
    }
}
