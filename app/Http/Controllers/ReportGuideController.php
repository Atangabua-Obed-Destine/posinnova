<?php

namespace App\Http\Controllers;

use App\Utils\ReportGuide;

/**
 * PosInnova: Reports > How to use the reports — the routine (what to look at daily, weekly, monthly...),
 * "I want to know...", every report the person may open with how to read it, the warning signs and what to do,
 * and a glossary. Each report also has a "How to use this report" button (layouts/partials/report_help).
 */
class ReportGuideController extends Controller
{
    public function index()
    {
        $u = auth()->user();
        $groups = ReportGuide::byGroup($u);
        abort_if(empty($groups), 403, 'Unauthorized action.');

        return view('report_guide.index', [
            'groups' => $groups,
            'routine' => ReportGuide::routine($u),
            'questions' => ReportGuide::questions($u),
            'available' => ReportGuide::available($u),
        ]);
    }
}
