<?php

namespace App\Http\Controllers;

use App\PriceRequest;
use App\PriceRequestSupplier;
use App\Utils\PriceRequests as PR;
use App\Utils\PurchaseAssistant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: price requests (requests for quotation) — staff side. The rules live in App\Utils\PriceRequests;
 * the suppliers answer on PriceRequestPublicController (/q/{token}).
 */
class PriceRequestController extends Controller
{
    protected function bid()
    {
        return (int) request()->session()->get('user.business_id');
    }

    protected function guard($make = false)
    {
        $user = auth()->user();
        if (! PR::enabled($this->bid())) {
            abort(404);
        }
        if (! PR::canSee($user) || ($make && ! PR::canMake($user))) {
            abort(403, 'Unauthorized action.');
        }

        return $user;
    }

    protected function load($id)
    {
        $pr = PR::find(auth()->user(), $this->bid(), $id);
        if (! $pr) {
            abort(404);
        }

        return $pr;
    }

    protected function back(PriceRequest $pr, $res, $okMsg, $anchor = '')
    {
        $to = redirect()->to(url('price-requests/'.$pr->id).$anchor);
        if (empty($res['ok'])) {
            return $to->with('status', ['success' => 0, 'msg' => implode(' ', $res['errors'] ?? [__('messages.something_went_wrong')])])->withInput();
        }

        return $to->with('status', ['success' => 1, 'msg' => $okMsg]);
    }

    public function index(Request $request)
    {
        $user = $this->guard();
        $tab = in_array($request->input('tab'), ['open', 'done', 'all'], true) ? $request->input('tab') : 'open';
        $q = PR::scopeFor($user, $this->bid())->with(['location', 'creator'])->withCount(['lines', 'suppliers'])
            ->withCount(['suppliers as answered_count' => fn ($w) => $w->where('status', 'answered')]);
        if ($tab === 'open') {
            $q->whereIn('status', ['draft', 'waiting', 'open']);
        } elseif ($tab === 'done') {
            $q->whereIn('status', ['ordered', 'cancelled']);
        }
        $list = $q->orderByDesc('id')->paginate(30)->withQueryString();
        $waiting = PR::canApprove($user) ? PR::scopeFor($user, $this->bid())->where('status', 'waiting')->count() : 0;

        return view('price_request.index', compact('list', 'tab', 'waiting'));
    }

    protected function formData($user, ?PriceRequest $pr = null)
    {
        $bid = $this->bid();
        $locations = \App\BusinessLocation::forDropdown($bid, false, false, false, true);
        $requisitions = \App\Transaction::where('business_id', $bid)->where('type', 'purchase_requisition')->whereIn('status', ['ordered', 'partial'])
            ->orderByDesc('id')->limit(40)->get(['id', 'ref_no', 'transaction_date', 'location_id']);
        $settings = PR::settings($bid);

        return compact('locations', 'requisitions', 'settings') + ['pr' => $pr, 'approval' => PR::approvalOn($bid), 'can_approve' => PR::canApprove($user)];
    }

    public function create(Request $request)
    {
        $user = $this->guard(true);
        $data = $this->formData($user);
        $data['prefill'] = null;
        if ($request->filled('requisition')) {
            $data['prefill'] = PR::fromRequisition($this->bid(), $request->input('requisition'));
        }

        return view('price_request.form', $data);
    }

    public function store(Request $request)
    {
        $user = $this->guard(true);
        $res = PR::save($user, $this->bid(), $request->all());
        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('status', ['success' => 0, 'msg' => implode(' ', $res['errors'])]);
        }
        $pr = $res['request'];
        if ($request->input('then') === 'send') {
            $s = PR::send($user, $pr);
            if (! $s['ok']) {
                return $this->back($pr, $s, '');
            }

            return $this->back($pr, $s, $s['waiting'] ? __('rfq.sent_for_approval') : __($pr->open_link && ! $pr->suppliers()->exists() ? 'rfq.opened_now_link' : 'rfq.opened_now'), '#suppliers');
        }

        return $this->back($pr, $res, __('rfq.saved'));
    }

    public function edit($id)
    {
        $user = $this->guard(true);
        $pr = $this->load($id);
        if (! in_array($pr->status, ['draft', 'waiting'], true)) {
            return redirect()->to(url('price-requests/'.$pr->id));
        }
        $data = $this->formData($user, $pr->load(['lines', 'suppliers']));
        $data['prefill'] = null;

        return view('price_request.form', $data);
    }

    public function update(Request $request, $id)
    {
        $user = $this->guard(true);
        $pr = $this->load($id);
        $res = PR::save($user, $this->bid(), $request->all(), $pr);
        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('status', ['success' => 0, 'msg' => implode(' ', $res['errors'])]);
        }
        if ($request->input('then') === 'send') {
            $s = PR::send($user, $pr->fresh());

            return $this->back($pr, $s, ! empty($s['waiting']) ? __('rfq.sent_for_approval') : __($pr->fresh()->open_link && ! $pr->suppliers()->exists() ? 'rfq.opened_now_link' : 'rfq.opened_now'), '#suppliers');
        }

        return $this->back($pr, $res, __('rfq.saved'));
    }

    public function show($id)
    {
        $user = $this->guard();
        $pr = $this->load($id);
        $pr->load(['lines', 'suppliers.answers', 'location', 'creator']);
        $cmp = PR::compare($pr);
        $plan = PR::canChoose($pr) || $pr->status === 'ordered' ? PR::plan($pr) : null;
        $orders = $pr->suppliers->whereNotNull('purchase_order_id')->map(fn ($s) => ['s' => $s, 't' => \App\Transaction::find($s->purchase_order_id)])->filter(fn ($x) => $x['t']);
        $can_make = PR::canMake($user);
        $can_approve = PR::canApprove($user);
        $add_product = \App\Utils\ProductAssistant::available($user, $this->bid());
        PR::markSeen($pr);

        return view('price_request.show', compact('pr', 'cmp', 'plan', 'orders', 'can_make', 'can_approve', 'add_product'));
    }

    public function send($id)
    {
        $user = $this->guard(true);
        $pr = $this->load($id);
        $res = PR::send($user, $pr);

        return $this->back($pr, $res, ! empty($res['waiting']) ? __('rfq.sent_for_approval') : __($pr->open_link && ! $pr->suppliers()->exists() ? 'rfq.opened_now_link' : 'rfq.opened_now'), '#suppliers');
    }

    public function approve($id)
    {
        $user = $this->guard();
        if (! PR::canApprove($user)) {
            abort(403, 'Unauthorized action.');
        }
        $pr = $this->load($id);
        if ($pr->status !== 'waiting') {
            return $this->back($pr, ['ok' => false, 'errors' => [__('rfq.e_not_waiting')]], '');
        }
        $res = PR::send($user, $pr);

        return $this->back($pr, $res, __('rfq.approved'), '#suppliers');
    }

    public function refuse($id)
    {
        $user = $this->guard();
        $pr = $this->load($id);

        return $this->back($pr, PR::refuse($user, $pr), __('rfq.refused'));
    }

    public function close($id)
    {
        $this->guard(true);
        $pr = $this->load($id);

        return $this->back($pr, PR::close($pr), __('rfq.closed_now'), '#compare');
    }

    public function reopen(Request $request, $id)
    {
        $this->guard(true);
        $pr = $this->load($id);

        return $this->back($pr, PR::reopen($pr, $request->input('deadline')), __('rfq.reopened'), '#suppliers');
    }

    public function cancel($id)
    {
        $this->guard(true);
        $pr = $this->load($id);

        return $this->back($pr, PR::cancel($pr), __('rfq.cancelled_now'));
    }

    public function addSuppliers(Request $request, $id)
    {
        $user = $this->guard(true);
        $pr = $this->load($id);
        $res = PR::addSuppliers($user, $pr, (array) $request->input('suppliers', []));

        return $this->back($pr, $res, __('rfq.suppliers_added'), '#suppliers');
    }

    public function removeSupplier($id, $sid)
    {
        $this->guard(true);
        $pr = $this->load($id);
        $s = $pr->suppliers()->where('id', (int) $sid)->firstOrFail();

        return $this->back($pr, PR::removeSupplier($pr, $s), __('rfq.supplier_removed'), '#suppliers');
    }

    /** Stamp "sent" (or "reminded") and go to WhatsApp / the mail program with the supplier's link in the text. */
    public function sendTo(Request $request, $id, $sid, $via)
    {
        $this->guard(true);
        $pr = $this->load($id);
        $s = $pr->suppliers()->where('id', (int) $sid)->firstOrFail();
        if (! $pr->takesAnswers()) {
            return $this->back($pr, ['ok' => false, 'errors' => [__('rfq.e_not_open')]], '');
        }
        $remind = $request->boolean('remind');
        $url = PR::sendUrl($s, $via, $remind);
        if (! $url) {
            return $this->back($pr, ['ok' => false, 'errors' => [__('rfq.e_no_email', ['name' => $s->name])]], '', '#suppliers');
        }
        PR::markSent($s, $remind);

        return redirect()->away($url);
    }

    /** The link was copied (or shared another way): stamp it as sent. */
    public function copied(Request $request, $id, $sid)
    {
        $this->guard(true);
        $pr = $this->load($id);
        $s = $pr->suppliers()->where('id', (int) $sid)->firstOrFail();
        PR::markSent($s, $request->boolean('remind'));

        return response()->json(['ok' => true, 'text' => $request->boolean('remind') ? PR::reminder($s) : PR::message($s)]);
    }

    public function choose(Request $request, $id)
    {
        $this->guard(true);
        $pr = $this->load($id);
        $pick = (array) $request->input('pick', []);
        $qty = (array) $request->input('qty', []);
        foreach ((array) $request->input('lqty', []) as $lid => $q) {   // the quantity typed on a line goes to the answer picked there
            if (! empty($pick[$lid])) {
                $qty[(int) $pick[$lid]] = $q;
            }
        }
        $res = PR::choose($pr, $pick, $qty, (array) $request->input('extra', []));

        return $this->back($pr, $res, __('rfq.choices_saved'), '#orders');
    }

    public function link(Request $request, $id)
    {
        $this->guard(true);
        $pr = $this->load($id);
        $res = PR::link($pr, $request->input('what') === 'line' ? 'line' : 'answer', $request->input('id'), $request->input('variation_id'), $request->input('sub_unit_id'));
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json($res);
        }

        return $this->back($pr, $res, __('rfq.linked', ['name' => $res['name'] ?? '']), '#orders');
    }

    public function order($id)
    {
        $user = $this->guard(true);
        $pr = $this->load($id);
        $res = PR::order($user, $pr);
        if (! $res['ok']) {
            return $this->back($pr, $res, '', '#orders');
        }

        return $this->back($pr, $res, trans_choice('rfq.orders_made', count($res['orders']), ['n' => count($res['orders'])]), '#orders');
    }

    public function printView($id)
    {
        $this->guard();
        $pr = $this->load($id);
        $pr->load(['lines', 'suppliers.answers', 'location', 'creator']);
        $cmp = PR::compare($pr);
        $business = \App\Business::find($this->bid());

        return view('price_request.print', compact('pr', 'cmp', 'business'));
    }

    public function file($id, $sid)
    {
        $this->guard();
        $pr = $this->load($id);
        $s = $pr->suppliers()->where('id', (int) $sid)->firstOrFail();
        $path = $s->attachment ? storage_path('app/rfq/'.$pr->business_id.'/'.basename($s->attachment)) : null;
        if (! $path || ! is_file($path)) {
            abort(404);
        }

        return response()->file($path, ['Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9_.-]/', '_', $pr->ref_no.'-'.$s->name).'.'.pathinfo($path, PATHINFO_EXTENSION).'"']);
    }

    // ------------------------------------------------------------------ what the form asks for

    public function products(Request $request)
    {
        $user = $this->guard(true);

        return response()->json((new PurchaseAssistant())->products($user, $this->bid(), (string) $request->input('q'), (int) $request->input('location_id')));
    }

    public function suppliers(Request $request)
    {
        $this->guard(true);
        $q = trim(mb_substr((string) $request->input('q'), 0, 80));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%'.addcslashes($q, '%_\\').'%';
        $rows = DB::table('contacts')->where('business_id', $this->bid())->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')
            ->where('contact_status', 'active')
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('supplier_business_name', 'like', $like)->orWhere('mobile', 'like', $like))
            ->orderBy('name')->limit(10)->get(['id', 'name', 'supplier_business_name', 'mobile', 'email']);

        return response()->json($rows->map(fn ($c) => ['id' => $c->id, 'name' => trim(($c->supplier_business_name ? $c->supplier_business_name.' - ' : '').$c->name),
            'phone' => $c->mobile, 'email' => $c->email])->values());
    }

    public function lowStock(Request $request)
    {
        $user = $this->guard(true);
        $loc = (int) $request->input('location_id');
        $locs = $user->permitted_locations($this->bid());
        if (! $loc || ($locs !== 'all' && ! in_array($loc, array_map('intval', (array) $locs), true))) {
            return response()->json([]);
        }

        return response()->json(PR::lowStock($this->bid(), $loc));
    }

    public function requisition($rid)
    {
        $this->guard(true);
        $r = PR::fromRequisition($this->bid(), $rid);

        return $r ? response()->json($r) : response()->json(['lines' => []], 404);
    }
}
