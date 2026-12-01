<?php

namespace App\Http\Controllers;

use App\HospitalService;
use App\Utils\ClinicServices;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;

/**
 * PosInnova hospital: the stay services catalogue (injections, dressings, oxygen...), charged on a patient's
 * stay from the admission page (AdmissionController::addService). Each service is backed by a non-stock
 * service product (ClinicServices::forHospitalService), so a charge is a real invoice line.
 */
class HospitalServiceController extends Controller
{
    protected $moduleUtil;

    public function __construct(ModuleUtil $moduleUtil)
    {
        $this->moduleUtil = $moduleUtil;
    }

    private function guard()
    {
        if (! auth()->user()->can('hospital_service.manage')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');
        if (! in_array('hospital', (array) (request()->session()->get('business.enabled_modules') ?: []), true)) {
            abort(404);
        }

        return $business_id;
    }

    public function index()
    {
        $business_id = $this->guard();
        $services = HospitalService::forBusiness($business_id)->orderBy('is_active', 'desc')->orderBy('category')->orderBy('name')->get();

        return view('clinic.hospital_services')->with(compact('services'));
    }

    public function store(Request $request)
    {
        $business_id = $this->guard();
        $data = $this->validated($request);
        $service = HospitalService::create($data + ['business_id' => $business_id, 'is_active' => 1, 'created_by' => auth()->id()]);
        ClinicServices::forHospitalService($service, auth()->id());

        return redirect()->action([self::class, 'index'])->with('status', ['success' => true, 'msg' => __('inpatient.svc_saved')]);
    }

    public function update(Request $request, $id)
    {
        $business_id = $this->guard();
        $service = HospitalService::forBusiness($business_id)->findOrFail($id);
        $service->fill($this->validated($request) + ['is_active' => $request->boolean('is_active') ? 1 : 0]);
        $service->save();
        ClinicServices::forHospitalService($service, auth()->id());

        return redirect()->action([self::class, 'index'])->with('status', ['success' => true, 'msg' => __('inpatient.svc_saved')]);
    }

    private function validated(Request $request)
    {
        $request->validate(['name' => 'required|string|max:191', 'price' => 'required']);
        $cat = in_array($request->input('category'), ['nursing', 'procedure', 'other'], true) ? $request->input('category') : 'nursing';

        return [
            'name' => trim($request->input('name')),
            'category' => $cat,
            'price' => max(0, (float) $this->moduleUtil->num_uf($request->input('price'))),
        ];
    }
}
