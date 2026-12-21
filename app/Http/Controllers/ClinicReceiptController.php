<?php

namespace App\Http\Controllers;

use App\Contact;
use App\Utils\PatientReceipt;
use App\Visit;
use Illuminate\Http\Request;

/**
 * PosInnova: one receipt for all of a patient's bills: of one visit (visit page, consultation, visits list, Sales
 * list) or the bills ticked on the patient's account. "Each on its own paper" prints every invoice in the
 * clinic's own layout, one after the other, in one go. Only reads.
 */
class ClinicReceiptController extends Controller
{
    private function guard()
    {
        $enabled = request()->session()->get('business.enabled_modules', []);
        if (! is_array($enabled) || ! in_array('hospital', $enabled)) {
            abort(404);
        }
        if (! PatientReceipt::canPrint()) {
            abort(403, 'Unauthorized action.');
        }

        return (int) request()->session()->get('user.business_id');
    }

    /** every bill of one visit */
    public function visit(Request $request, $id)
    {
        $business_id = $this->guard();
        $visit = Visit::forBusiness($business_id)->with(['doctor', 'location'])->findOrFail($id);
        $patient = Contact::where('business_id', $business_id)->with('patientDetails')->findOrFail($visit->contact_id);
        $ids = PatientReceipt::visitBillIds($business_id, $visit);

        return $this->paper($request, $business_id, $patient, $ids, $visit);
    }

    /** the bills ticked on the patient's account */
    public function patient(Request $request, $contact_id)
    {
        $business_id = $this->guard();
        $patient = Contact::where('business_id', $business_id)->where('is_patient', 1)->with('patientDetails')->findOrFail($contact_id);
        $ids = PatientReceipt::patientBillIds($business_id, $patient->id, $request->input('ids', []));

        return $this->paper($request, $business_id, $patient, $ids, null);
    }

    private function paper(Request $request, $business_id, Contact $patient, array $ids, ?Visit $visit)
    {
        // the paper in the patient's language when asked (a French clinic, an English-speaking patient)
        $was = app()->getLocale();
        $lang = in_array($request->input('lang'), ['en', 'fr'], true) ? $request->input('lang') : null;
        if ($lang) {
            app()->setLocale($lang);
        }
        try {
            $data = PatientReceipt::build($business_id, $patient, $ids, $visit);
            $each = $request->boolean('each');
            $data['each'] = $each ? PatientReceipt::eachAsPrinted($business_id, $data['ids']) : null;
            $paper = in_array($request->input('paper'), ['small', 'a4'], true) ? $request->input('paper') : ($data['small_default'] ? 'small' : 'a4');
            $data['paper'] = $paper;
            $data['lang'] = app()->getLocale();
            $data['self'] = $request->url();
            $data['query'] = $visit ? [] : ['ids' => implode(',', $data['ids'])];

            return response()->view('clinic.receipts.print', $data);
        } finally {
            app()->setLocale($was);
        }
    }
}
