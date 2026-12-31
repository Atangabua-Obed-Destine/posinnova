<?php

namespace App\Http\Controllers;

use App\SpecialistGuide;
use App\Utils\SpecialistGuides as G;
use Illuminate\Http\Request;

/** The guide of specialists as anybody sees it, and as a poster (App\Utils\SpecialistGuides). */
class SpecialistGuidePublicController extends Controller
{
    /** Published, or opened by who keeps it. */
    private function guide(Request $request, string $slug): SpecialistGuide
    {
        abort_unless(G::ready(), 404);
        $g = SpecialistGuide::where('slug', $slug)->first();
        abort_unless($g && ($g->is_public || G::mayKeep(auth()->user(), $g)), 404);
        $ok = ['en', 'fr'];
        $lang = in_array($request->input('lang'), $ok, true) ? $request->input('lang') : (session('site_lang') ?: $request->getPreferredLanguage($ok));
        session(['site_lang' => $lang]);
        app()->setLocale($lang);

        return $g;
    }

    public function show(Request $request, $slug)
    {
        $g = $this->guide($request, $slug);
        $services = G::page($g);
        $towns = collect($services)->pluck('rows')->flatten(1)->pluck('town')->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return view('specialist_guides.public', compact('g', 'services', 'towns'));
    }

    public function poster(Request $request, $slug)
    {
        $g = $this->guide($request, $slug);

        return view('specialist_guides.poster', ['g' => $g, 'services' => G::page($g)]);
    }
}
