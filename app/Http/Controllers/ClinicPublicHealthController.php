<?php

namespace App\Http\Controllers;

use App\PatientDetail;
use App\Utils\ClinicAllergies;
use App\Utils\ClinicIcd10;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital step 3: the ICD-10 code search of the consultation form, allergies recorded from the
 * consultation, and "the district was told" for a notifiable case. Reports: App\Utils\ClinicReports (minsante, mape).
 */
class ClinicPublicHealthController extends Controller
{
    private function businessId()
    {
        if (! in_array('hospital', (array) (request()->session()->get('business.enabled_modules') ?: []), true)) {
            abort(404);
        }

        return (int) request()->session()->get('user.business_id');
    }

    /** GET clinic/icd10/search?q=&contact_id=&consultation_id=&limit= */
    public function icdSearch(Request $request)
    {
        $business_id = $this->businessId();
        $u = auth()->user();
        if (! $u->can('consultation.create') && ! $u->can('consultation.view_own') && ! $u->can('consultation.view_all')) {
            abort(403, 'Unauthorized action.');
        }
        $limit = max(1, min(20, (int) $request->input('limit', 15)));
        $rows = ClinicIcd10::search($business_id, (string) $request->input('q'), $limit);
        // new case or follow-up, for this patient
        $contact_id = (int) $request->input('contact_id');
        if ($contact_id && DB::table('contacts')->where('business_id', $business_id)->where('id', $contact_id)->exists()) {
            $except = (int) $request->input('consultation_id') ?: null;
            foreach ($rows as &$r) {
                $r['new_case'] = ClinicIcd10::isNewCase($business_id, $contact_id, $r['code'], $r['group'], now(), $except) ? 1 : 0;
            }
            unset($r);
        }

        return response()->json($rows);
    }

    /** POST patients/{id}/allergies: status=none | status=known&add=text. */
    public function allergies(Request $request, $id)
    {
        $business_id = $this->businessId();
        $u = auth()->user();
        if (! $u->can('patient.update') && ! $u->can('consultation.create')) {
            abort(403, 'Unauthorized action.');
        }
        $contact = \App\Contact::where('business_id', $business_id)->onlyPatients()->findOrFail($id);
        $pd = PatientDetail::firstOrNew(['contact_id' => $contact->id], ['business_id' => $business_id]);
        $status = $request->input('status') === 'none' ? 'none' : 'known';
        $add = trim((string) $request->input('add'));
        if ($status === 'known' && ! count(ClinicAllergies::parse($add))) {
            return ['success' => false, 'msg' => __('phealth.alg_type_one')];
        }
        $sum = ClinicAllergies::record($pd, $status, $add, $u->id);

        return ['success' => true, 'summary' => [
            'status' => $sum['status'], 'list' => $sum['list'], 'text' => $sum['text'],
            'date' => $sum['checked_at'] ? \Carbon::parse($sum['checked_at'])->format('d/m/Y') : '',
            'rules' => ClinicAllergies::rulesFromText($sum['text']),
        ]];
    }

    /** POST clinic/diagnoses/{id}/notified: the district surveillance officer was told (who and when are kept). */
    public function notified(Request $request, $id)
    {
        $business_id = $this->businessId();
        if (! ClinicIcd10::canPublicHealth(auth()->user()) && ! auth()->user()->can('consultation.create')) {
            abort(403, 'Unauthorized action.');
        }
        $d = DB::table('consultation_diagnoses')->where('business_id', $business_id)->whereNotNull('mape')->where('id', $id)->first();
        if (! $d) {
            abort(404);
        }
        if (! $d->notified_at) {
            DB::table('consultation_diagnoses')->where('id', $d->id)->update(['notified_at' => now(), 'notified_by' => auth()->id(), 'updated_at' => now()]);
        }
        $msg = ['success' => true, 'msg' => __('phealth.mape_marked')];
        if ($request->ajax() || $request->wantsJson()) {
            return $msg;
        }

        return redirect()->back()->with('status', $msg);
    }
}
