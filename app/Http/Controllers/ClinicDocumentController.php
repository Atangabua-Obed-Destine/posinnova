<?php

namespace App\Http\Controllers;

use App\ClinicDocument;
use App\Utils\ClinicDocuments;
use Illuminate\Http\Request;

/**
 * PosInnova hospital: medical and legal documents (App\Utils\ClinicDocuments): a form filled in from where the
 * document is issued, the issued document (numbered, printable), and cancelling it with a reason.
 */
class ClinicDocumentController extends Controller
{
    const SOURCE_KEYS = ['contact_id', 'visit_id', 'consultation_id', 'admission_id', 'delivery_id', 'morgue_record_id'];

    private function hospital()
    {
        if (! in_array('hospital', (array) (request()->session()->get('business.enabled_modules') ?: []), true)) {
            abort(404);
        }

        return request()->session()->get('user.business_id');
    }

    private function canView()
    {
        $u = auth()->user();

        return $u->can('clinic_document.issue') || $u->can('patient.view') || $u->can('clinic_document.void');
    }

    /** GET clinic/documents/create?type=..&consultation_id=..|visit_id=..|delivery_id=..|morgue_record_id=..|admission_id=..|contact_id=.. */
    public function create(Request $request)
    {
        $business_id = $this->hospital();
        if (! auth()->user()->can('clinic_document.issue')) {
            abort(403, 'Unauthorized action.');
        }
        $type = $request->input('type');
        if (! in_array($type, ClinicDocuments::TYPES, true)) {
            abort(404);
        }
        $ids = $request->only(array_merge(self::SOURCE_KEYS, ['referral_id']));   // referral_id: the answer to a hospital that sent the patient
        $ctx = ClinicDocuments::context($business_id, $ids, auth()->id());
        if (! $ctx['contact']) {
            abort(404);
        }
        if (in_array($type, ClinicDocuments::OWN_FORM, true)) {   // the register of accidents and violence
            $had = \App\InjuryCase::forBusiness($business_id)->valid()->where('contact_id', $ctx['contact']->id)->where('created_at', '>=', now()->subDays($type === 'healing_certificate' ? 400 : 60))->orderByDesc('id')->first();

            return redirect($had ? url('registers/accidents/' . $had->id . '/certificate?type=' . $type)
                : url('registers/accidents/new?' . http_build_query(array_filter(['contact_id' => $ctx['contact']->id, 'visit_id' => optional($ctx['visit'])->id, 'admission_id' => optional($ctx['admission'])->id, 'paper' => $type]))));
        }
        if ($type === 'birth_declaration' && ! $ctx['delivery']) {
            return redirect()->back()->with('status', ['success' => false, 'msg' => __('hdocs.err_source', ['source' => __('hdocs.src_delivery')])]);
        }
        $values = ClinicDocuments::defaults($type, $ctx, $business_id);
        if ($type === 'counter_referral' && $request->filled('referral_id') && \App\Utils\HospitalReferrals::ready()) {
            $values = array_merge($values, \App\Utils\HospitalReferrals::answerDefaults($business_id, $request->input('referral_id'), $ctx));
        }
        $values = array_merge($values, (array) $request->old());
        $spec = ClinicDocuments::spec($type);

        return view('clinic.documents.form')->with(compact('type', 'ids', 'ctx', 'values', 'spec'));
    }

    public function store(Request $request)
    {
        $business_id = $this->hospital();
        if (! auth()->user()->can('clinic_document.issue')) {
            abort(403, 'Unauthorized action.');
        }
        $type = $request->input('type');
        if (! in_array($type, ClinicDocuments::TYPES, true) || in_array($type, ClinicDocuments::OWN_FORM, true)) {
            abort(404);
        }
        $ctx = ClinicDocuments::context($business_id, $request->only(self::SOURCE_KEYS), auth()->id());
        if (! $ctx['contact'] || ($type === 'birth_declaration' && ! $ctx['delivery'])) {
            abort(404);
        }
        [$data, $error] = ClinicDocuments::clean($type, (array) $request->input('f', []));
        if ($error) {
            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $error]);
        }
        $doc = ClinicDocuments::issue($business_id, $type, $ctx, $data, auth()->id());
        if ($back = \App\Utils\HospitalReferrals::answered($doc, $request->input('referral_id'))) {
            return redirect('referrals/'.$back->id)->with('status', ['success' => true, 'msg' => __('refer.ok_answered', ['place' => $back->from->name])]);
        }

        return redirect()->action([self::class, 'show'], [$doc->id])->with('status', ['success' => true, 'msg' => __('hdocs.saved', ['no' => $doc->number])]);
    }

    /** The document as printed (each opening for print counts a copy). */
    public function show(Request $request, $id)
    {
        $business_id = $this->hospital();
        if (! $this->canView()) {
            abort(403, 'Unauthorized action.');
        }
        $doc = ClinicDocument::where('business_id', $business_id)->with(['patient', 'issuer'])->findOrFail($id);
        if (in_array($doc->type, ClinicDocuments::OWN_FORM, true) && ! \App\Utils\Registers::may('injury') && ! auth()->user()->can('clinic_document.void')) {
            abort(403, 'Unauthorized action.');   // what was done to somebody is not for everybody who sees the patients
        }
        if (in_array($request->input('lang'), ['en', 'fr'], true)) {
            app()->setLocale($request->input('lang'));
        }
        if ($request->boolean('print')) {
            ClinicDocument::where('id', $doc->id)->increment('prints');
        }
        $business = \App\Business::find($business_id);
        $location = \App\BusinessLocation::where('business_id', $business_id)->orderBy('id')->first();
        $pd = \App\PatientDetail::where('contact_id', $doc->contact_id)->first();

        return view('clinic.documents.print')->with(compact('doc', 'business', 'location', 'pd'));
    }

    /** POST clinic/documents/{id}/void: reason. Never deleted. */
    public function void(Request $request, $id)
    {
        $business_id = $this->hospital();
        if (! auth()->user()->can('clinic_document.void')) {
            abort(403, 'Unauthorized action.');
        }
        $doc = ClinicDocument::where('business_id', $business_id)->whereNull('voided_at')->findOrFail($id);
        $reason = trim((string) $request->input('reason'));
        if ($reason === '') {
            return redirect()->back()->with('status', ['success' => false, 'msg' => __('hdocs.err_reason')]);
        }
        $doc->voided_at = now();
        $doc->voided_by = auth()->id();
        $doc->void_reason = mb_substr($reason, 0, 250);
        $doc->save();

        return redirect()->action([self::class, 'show'], [$doc->id])->with('status', ['success' => true, 'msg' => __('hdocs.void_done', ['no' => $doc->number])]);
    }
}
