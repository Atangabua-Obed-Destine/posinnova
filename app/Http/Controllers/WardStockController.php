<?php

namespace App\Http\Controllers;

use App\Admission;
use App\BusinessLocation;
use App\Utils\WardStock;
use App\Utils\WardStockException;
use App\Ward;
use App\WardStockMove;
use App\WardStockRequest;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: the ward cupboard (stock of the ward) and the wards' requests to the pharmacy.
 * The rules are in App\Utils\WardStock.
 */
class WardStockController extends Controller
{
    private function open(): int
    {
        $business_id = (int) session('user.business_id');
        if (! WardStock::on($business_id)) {
            abort(404);
        }
        if (! WardStock::maySee()) {
            abort(403, 'Unauthorized action.');
        }

        return $business_id;
    }

    private function need($ok): void
    {
        if (! $ok) {
            abort(403, 'Unauthorized action.');
        }
    }

    private function wardOf($business_id, $id): Ward
    {
        return Ward::forBusiness($business_id)->active()->findOrFail($id);
    }

    /** The answer of a window: {success, msg} (+ ask: a question to answer first). */
    private function answer(callable $do)
    {
        try {
            $msg = $do();
            session()->flash('status', ['success' => true, 'msg' => $msg]);

            return response()->json(['success' => true, 'msg' => $msg]);
        } catch (WardStockException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage(), 'ask' => $e->ask ?: null]);
        } catch (\App\Exceptions\PurchaseSellMismatch $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage()]);
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_contains($e->getMessage(), 'token')) { // pressed twice: the first one is written
                return response()->json(['success' => false, 'msg' => __('wardstock.just_written')]);
            }
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return response()->json(['success' => false, 'msg' => __('messages.something_went_wrong')]);
        } catch (\Exception $e) {
            if (str_contains(get_class($e), 'InventoryCount')) { // the pharmacy's count is paused
                return response()->json(['success' => false, 'msg' => $e->getMessage()]);
            }
            throw $e;
        }
    }

    /** A page form: back to it with the message, what was typed kept when refused. */
    private function page(callable $do, $to = null)
    {
        try {
            $msg = $do();

            return redirect($to ?: url()->previous())->with('status', ['success' => true, 'msg' => $msg]);
        } catch (WardStockException|\App\Exceptions\PurchaseSellMismatch $e) {
            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $e->getMessage()]);
        } catch (\Exception $e) {
            if (str_contains(get_class($e), 'InventoryCount')) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $e->getMessage()]);
            }
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }
    }

    /** The ward chosen (kept for this person, the same as the medicine round). */
    private function chosen(Request $request, $business_id): ?Ward
    {
        $u = auth()->user();
        if ($request->has('ward')) {
            $id = (int) $request->input('ward') ?: null;
            if ($id && ! Ward::forBusiness($business_id)->active()->where('id', $id)->exists()) {
                $id = null;
            }
            if ((int) $u->clinic_ward_id !== (int) $id) {
                DB::table('users')->where('id', $u->id)->update(['clinic_ward_id' => $id]);
                $u->clinic_ward_id = $id;
            }
        }

        return $u->clinic_ward_id ? Ward::forBusiness($business_id)->active()->find($u->clinic_ward_id) : null;
    }

    // ------------------------------------------------------------------ the cupboard

    public function index(Request $request)
    {
        $business_id = $this->open();
        $w = $this->chosen($request, $business_id);
        $data = ['w' => $w, 'wards' => Ward::forDropdown($business_id, true), 'ward_id' => optional($w)->id, 'on' => 'wardstock'];
        if ($w) {
            $rows = WardStock::cupboard($w);
            $last = WardStockMove::valid()->where('ward_id', $w->id)->where('kind', 'count')->orderByDesc('done_at')->with('doneBy')->first();
            $data += [
                'rows' => $rows, 'suggest' => WardStock::suggest($rows), 'open' => WardStock::open($business_id, $w->id), 'loans' => WardStock::loans($business_id, $w->id),
                'patients' => WardStock::patientsOf($w), 'other_wards' => WardStock::wards($business_id)->where('id', '!=', $w->id), 'last_count' => $last,
            ];
        }

        return view('ward_stock.index', $data);
    }

    public function patients(Request $request)
    {
        $business_id = $this->open();

        return response()->json(WardStock::findPatients($business_id, $request->input('q')));
    }

    public function useFor(Request $request, $ward_id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayUse());
        $w = $this->wardOf($business_id, $ward_id);

        return $this->answer(function () use ($w, $request) {
            $r = WardStock::useFor($w, (int) $request->input('contact_id'), (array) $request->input('lines', []), $request->input('note'), $request->input('why'),
                auth()->id(), $request->input('token'), $request->filled('ago') && (int) $request->input('ago') > 0 ? now()->subMinutes(min(2160, (int) $request->input('ago')))->format('Y-m-d H:i:s') : $request->input('at'));

            return $r['invoice'] ? __('wardstock.saved_use', ['total' => WardStock::money($w->business_id, $r['total'])]) : __('wardstock.saved_use_nobill');
        });
    }

    public function ask(Request $request, $ward_id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayUse());
        $w = $this->wardOf($business_id, $ward_id);

        return $this->answer(fn () => __('wardstock.saved_ask', ['ref' => WardStock::ask($w, (array) $request->input('qty', []), $request->boolean('urgent'),
            $request->input('note'), auth()->id(), $request->input('token'))->ref_no]));
    }

    public function send(Request $request, $ward_id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayUse());
        $w = $this->wardOf($business_id, $ward_id);

        return $this->answer(function () use ($w, $request, $business_id) {
            $to = Ward::forBusiness($business_id)->active()->find((int) $request->input('to'));
            if (! $to) {
                throw new WardStockException(__('wardstock.which_ward'));
            }
            WardStock::sendTo($w, $to, (array) $request->input('qty', []), $request->input('note'), auth()->id(), $request->input('token'));

            return __('wardstock.saved_send', ['ward' => $to->name]);
        });
    }

    public function sendBack(Request $request, $ward_id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayUse());
        $w = $this->wardOf($business_id, $ward_id);

        return $this->answer(fn () => __('wardstock.saved_back', ['ref' => WardStock::sendBack($w, (array) $request->input('lines', []), (string) $request->input('why'),
            $request->input('note'), auth()->id(), $request->input('token'))->ref_no]));
    }

    public function takeOut(Request $request, $ward_id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayUse());
        $w = $this->wardOf($business_id, $ward_id);

        return $this->answer(function () use ($w, $request) {
            WardStock::takeOut($w, (int) $request->input('v'), $request->input('qty'), (string) $request->input('reason'), $request->input('note'), $request->input('batch'), auth()->id());

            return __('wardstock.saved_take_out');
        });
    }

    public function countPage(Request $request, $ward_id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayUse());
        $w = $this->wardOf($business_id, $ward_id);
        $staff = \App\User::where('business_id', $business_id)->where('id', '!=', auth()->id())->where('status', 'active')->whereNull('deleted_at')
            ->orderBy('first_name')->get()->filter(fn ($u) => WardStock::mayUse($u))->mapWithKeys(fn ($u) => [$u->id => trim($u->user_full_name)]);

        return view('ward_stock.count', ['w' => $w, 'rows' => WardStock::cupboard($w), 'staff' => $staff]);
    }

    public function count(Request $request, $ward_id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayUse());
        $w = $this->wardOf($business_id, $ward_id);

        return $this->page(function () use ($w, $request) {
            $r = WardStock::count($w, (array) $request->input('c', []), $request->input('checked_by'), auth()->id(), $request->input('token'));

            return __('wardstock.saved_count', ['n' => count($r['diffs'])]);
        }, url('ward-stock?ward='.$w->id));
    }

    // ------------------------------------------------------------------ what the ward keeps

    public function listPage(Request $request, $ward_id)
    {
        $business_id = $this->open();
        $w = $this->wardOf($business_id, $ward_id);

        return view('ward_stock.list', ['w' => $w, 'rows' => WardStock::cupboard($w), 'may' => WardStock::mayManage(),
            'other_wards' => WardStock::wards($business_id)->where('id', '!=', $w->id)]);
    }

    public function products(Request $request)
    {
        $business_id = $this->open();
        $q = trim((string) $request->input('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $vs = \App\Variation::join('products as p', 'p.id', '=', 'variations.product_id')
            ->where('p.business_id', $business_id)->where('p.is_inactive', 0)->where('p.sku', 'not like', 'SVC-%')
            ->where(fn ($x) => $x->where('p.name', 'like', '%'.$q.'%')->orWhere('variations.sub_sku', 'like', $q.'%')->orWhere('p.sku', 'like', $q.'%'))
            ->whereNull('variations.deleted_at')->orderBy('p.name')->limit(15)->get(['variations.id', 'variations.name as vname', 'p.name', 'p.type', 'variations.sell_price_inc_tax']);

        return response()->json($vs->map(fn ($v) => ['id' => $v->id, 'name' => $v->type === 'variable' && $v->vname !== 'DUMMY' ? $v->name.' - '.$v->vname : $v->name,
            'price' => (float) $v->sell_price_inc_tax])->values());
    }

    public function setItem(Request $request, $ward_id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayManage());
        $w = $this->wardOf($business_id, $ward_id);

        return $this->answer(function () use ($w, $request) {
            WardStock::setItem($w, (int) $request->input('v'), $request->input('keep'), $request->input('ask_at'), $request->boolean('bill'), auth()->id());

            return __('wardstock.saved_item');
        });
    }

    public function unlist(Request $request, $ward_id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayManage());
        $w = $this->wardOf($business_id, $ward_id);

        return $this->answer(function () use ($w, $request) {
            WardStock::unlist($w, (int) $request->input('v'));

            return __('wardstock.saved_item');
        });
    }

    public function copyList(Request $request, $ward_id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayManage());
        $w = $this->wardOf($business_id, $ward_id);
        $from = $this->wardOf($business_id, (int) $request->input('from'));

        return $this->page(fn () => __('wardstock.saved_copy', ['n' => WardStock::copyList($from, $w, auth()->id())]));
    }

    // ------------------------------------------------------------------ the pharmacy

    public function requests(Request $request)
    {
        $business_id = $this->open();
        $recent = WardStockRequest::where('business_id', $business_id)->whereIn('status', ['received', 'cancelled'])->where('updated_at', '>=', now()->subDays(7))
            ->with(['ward', 'askedBy', 'issuedBy', 'receivedBy', 'lines'])->orderByDesc('updated_at')->limit(50)->get();

        return view('ward_stock.requests', ['open' => WardStock::open($business_id), 'recent' => $recent]);
    }

    public function showRequest(Request $request, $id)
    {
        $business_id = $this->open();
        $r = WardStockRequest::where('business_id', $business_id)->with(['lines.variation.product.unit', 'ward', 'askedBy', 'issuedBy', 'receivedBy', 'location'])->findOrFail($id);
        $locations = BusinessLocation::forDropdown($business_id, false, false, false, true);
        $loc = (int) old('location_id', $request->input('location_id', $r->location_id && $locations->has($r->location_id) ? $r->location_id : $locations->keys()->first()));
        $has = [];
        foreach ($r->lines as $l) {
            $has[$l->id] = WardStock::atPharmacy($loc, $l->variation_id);
        }

        return view('ward_stock.request', ['r' => $r, 'locations' => $locations, 'loc' => $loc, 'has' => $has]);
    }

    public function issue(Request $request, $id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayIssue());
        $r = WardStockRequest::where('business_id', $business_id)->findOrFail($id);

        return $this->page(fn () => __('wardstock.saved_issue', ['ref' => WardStock::issue($r, (array) $request->input('qty', []), $request->input('location_id'),
            $request->input('note'), auth()->id())->ref_no]), url('ward-stock/requests/'.$r->id));
    }

    public function receive(Request $request, $id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayUse());
        $r = WardStockRequest::where('business_id', $business_id)->findOrFail($id);

        return $this->page(function () use ($r, $request) {
            $res = WardStock::receive($r, (array) $request->input('qty', []), $request->input('note'), auth()->id());

            return $res['short'] ? __('wardstock.saved_receive_short', ['items' => implode(', ', $res['short'])]) : __('wardstock.saved_receive');
        }, url('ward-stock?ward='.$r->ward_id));
    }

    public function takeBack(Request $request, $id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayIssue());
        $r = WardStockRequest::where('business_id', $business_id)->findOrFail($id);

        return $this->page(fn () => WardStock::takeBack($r, (array) $request->input('l', []), $request->input('location_id'), $request->input('note'), auth()->id())
            ? __('wardstock.saved_take_back') : '', url('ward-stock/requests/'.$r->id));
    }

    public function cancel(Request $request, $id)
    {
        $business_id = $this->open();
        $r = WardStockRequest::where('business_id', $business_id)->findOrFail($id);
        $this->need(WardStock::mayUse() || WardStock::mayIssue());

        return $this->page(function () use ($r, $request) {
            WardStock::cancel($r, $request->input('why'), auth()->id());

            return __('wardstock.saved_cancel');
        });
    }

    public function printRequest($id)
    {
        $business_id = $this->open();
        $r = WardStockRequest::where('business_id', $business_id)->with(['lines.variation.product.unit', 'ward', 'askedBy', 'issuedBy', 'receivedBy', 'location'])->findOrFail($id);

        return view('ward_stock.print', ['r' => $r, 'business' => \App\Business::find($business_id)]);
    }

    // ------------------------------------------------------------------ loans, crossing out

    public function loanBack(Request $request, $id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayUse());
        $m = WardStockMove::where('business_id', $business_id)->where('kind', 'lend')->findOrFail($id);

        return $this->answer(function () use ($m, $request) {
            WardStock::back($m, $request->input('qty'), $request->input('expiry'), auth()->id());

            return __('wardstock.saved_loan_back');
        });
    }

    public function loanBill(Request $request, $id)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayUse());
        $m = WardStockMove::where('business_id', $business_id)->where('kind', 'lend')->findOrFail($id);

        return $this->answer(function () use ($m, $request) {
            WardStock::billLoan($m, $request->input('qty'), auth()->id());

            return __('wardstock.saved_loan_bill');
        });
    }

    public function billStayLoans(Request $request, $admission_id)
    {
        // the doctor discharging may not use the cupboard: "may discharge" is enough here
        $business_id = (int) session('user.business_id');
        if (! WardStock::on($business_id)) {
            abort(404);
        }
        $this->need(WardStock::mayUse() || auth()->user()->can('admission.discharge'));
        $a = Admission::forBusiness($business_id)->findOrFail($admission_id);

        return $this->page(fn () => __('wardstock.billed_all', ['n' => WardStock::billAllLoans($a, auth()->id())]));
    }

    public function void(Request $request, $id)
    {
        $business_id = $this->open();
        $m = WardStockMove::where('business_id', $business_id)->findOrFail($id);
        $this->need(WardStock::mayVoid($m));

        return $this->answer(function () use ($m, $request) {
            WardStock::void($m, $request->input('why'), auth()->id());

            return __('wardstock.saved_void');
        });
    }

    // ------------------------------------------------------------------ history, report

    public function history(Request $request)
    {
        $business_id = $this->open();
        $w = $this->chosen($request, $business_id);
        [$from, $to] = $this->period($request, 7);
        $kind = in_array($request->input('kind'), ['in', 'use', 'lend', 'back', 'bill', 'out', 'send', 'get', 'count', 'loss'], true) ? $request->input('kind') : null;
        $moves = $w ? WardStockMove::where('ward_id', $w->id)->whereBetween('done_at', [$from, $to])->when($kind, fn ($q) => $q->where('kind', $kind))
            ->with(['variation.product.unit', 'patient.patientDetails', 'doneBy', 'checkedBy', 'otherWard'])->orderByDesc('done_at')->orderByDesc('id')->paginate(60)->withQueryString() : null;

        return view('ward_stock.history', ['w' => $w, 'wards' => Ward::forDropdown($business_id, true), 'moves' => $moves, 'from' => $from, 'to' => $to, 'kind' => $kind]);
    }

    public function report(Request $request)
    {
        $business_id = $this->open();
        $this->need(WardStock::mayManage() || auth()->user()->can('hospital_report.ward'));
        [$from, $to] = $this->period($request, 'month');
        $w = $request->filled('ward') ? Ward::forBusiness($business_id)->find((int) $request->input('ward')) : null;

        return view('ward_stock.report', ['rows' => WardStock::report($business_id, $from, $to), 'w' => $w, 'items' => $w ? WardStock::itemReport($w, $from, $to) : null,
            'from' => $from, 'to' => $to, 'wards' => Ward::forDropdown($business_id, true)]);
    }

    private function period(Request $request, $default): array
    {
        try {
            $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : ($default === 'month' ? now()->startOfMonth() : now()->subDays($default)->startOfDay());
            $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();
        } catch (\Exception $e) {
            $from = now()->startOfMonth();
            $to = now()->endOfDay();
        }

        return [$from, $to->max($from)];
    }
}
