<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\Contact;
use App\Utils\CustomerBuying;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: what customers buy — the "What they buy" tab of a customer's page and Reports > Customers & products
 * (best customers, who buys a product, regular customers who stopped coming). App\Utils\CustomerBuying.
 */
class CustomerBuyingController extends Controller
{
    protected $tu;

    public function __construct(TransactionUtil $tu)
    {
        $this->tu = $tu;
    }

    public static function presets(Carbon $today = null)
    {
        $t = ($today ?: Carbon::today())->copy();

        return [
            'last_30' => [$t->copy()->subDays(29), $t->copy()],
            'last_90' => [$t->copy()->subDays(89), $t->copy()],
            'this_year' => [$t->copy()->startOfYear(), $t->copy()],
            'last_12' => [$t->copy()->subMonthsNoOverflow(12)->addDay(), $t->copy()],
        ];
    }

    /** [period key, start, end] from the request (custom dates kept to at most 3 years). */
    protected function period(Request $request, $default = 'last_90')
    {
        $p = self::presets();
        $key = (string) $request->input('period', $default);
        if ($key === 'custom') {
            try {
                $s = Carbon::parse((string) $request->input('start'))->startOfDay();
                $e = Carbon::parse((string) $request->input('end'))->startOfDay();
                if ($e->lt($s)) {
                    [$s, $e] = [$e, $s];
                }
                if ($s->diffInDays($e) > 1100) {
                    $s = $e->copy()->subDays(1100);
                }

                return ['custom', $s, $e];
            } catch (\Throwable $ex) {
                $key = $default;
            }
        }
        $key = isset($p[$key]) ? $key : $default;

        return [$key, $p[$key][0], $p[$key][1]];
    }

    protected function canSeeCustomer()
    {
        $u = auth()->user();

        return ($u->can('customer.view') || $u->can('customer.view_own')) && ($u->can('sell.view') || $u->can('direct_sell.access') || $u->can('view_own_sell_only') || $u->can('contacts_report.view'));
    }

    /** The "What they buy" tab (loaded into the customer's page). */
    public function forContact(Request $request, $id)
    {
        abort_unless($this->canSeeCustomer(), 403, 'Unauthorized action.');
        $business_id = $request->session()->get('user.business_id');
        $contact = Contact::where('business_id', $business_id)->whereIn('type', ['customer', 'both'])->findOrFail($id);
        if (! auth()->user()->can('customer.view') && auth()->user()->can('customer.view_own')) {
            $own = DB::table('user_contact_access')->where('contact_id', $contact->id)->where('user_id', auth()->id())->exists() || (int) $contact->created_by === (int) auth()->id();
            abort_unless($own, 403, 'Unauthorized action.');
        }
        [$period, $s, $e] = $this->period($request);
        $d = (new CustomerBuying($business_id, auth()->user()->permitted_locations()))->customer($contact->id, $s, $e);

        return view('customer_buying.contact_body', ['d' => $d, 'contact' => $contact, 'period' => $period, 'presets' => self::presets(), 'tu' => $this->tu]);
    }

    /** Reports > Customers & products. */
    public function report(Request $request)
    {
        abort_unless(auth()->user()->can('contacts_report.view'), 403, 'Unauthorized action.');
        $business_id = $request->session()->get('user.business_id');
        [$period, $s, $e] = $this->period($request);
        $locations = BusinessLocation::forDropdown($business_id)->toArray();
        $location_id = $request->input('location_id');
        $location_id = ($location_id !== null && $location_id !== '' && isset($locations[$location_id])) ? (int) $location_id : null;
        $cb = new CustomerBuying($business_id, auth()->user()->permitted_locations(), $location_id);

        $product = null;
        $buyers = null;
        if ($pid = (int) $request->input('product_id')) {
            $product = DB::table('products')->where('business_id', $business_id)->where('id', $pid)->first(['id', 'name', 'sku']);
            $buyers = $product ? $cb->buyersOf($product->id, $s, $e) : null;
        }

        return view('customer_buying.report', [
            'tab' => in_array($request->input('tab'), ['top', 'product', 'lapsed'], true) ? $request->input('tab') : ($product ? 'product' : 'top'),
            'top' => $cb->topCustomers($s, $e), 'lapsed' => $cb->lapsed(), 'product' => $product, 'buyers' => $buyers,
            'period' => $period, 'start' => $s, 'end' => $e, 'presets' => self::presets(), 'locations' => $locations, 'location_id' => $location_id, 'tu' => $this->tu,
        ]);
    }

    /** Products for the "Who buys this product" search (select2). */
    public function products(Request $request)
    {
        abort_unless(auth()->user()->can('contacts_report.view'), 403, 'Unauthorized action.');
        $business_id = $request->session()->get('user.business_id');
        $q = trim((string) $request->input('q'));
        $rows = DB::table('products')->where('business_id', $business_id)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', '%' . $q . '%')->orWhere('sku', 'like', $q . '%')))
            ->orderBy('name')->limit(30)->get(['id', 'name', 'sku']);

        return response()->json(['results' => $rows->map(fn ($r) => ['id' => $r->id, 'text' => $r->name . ($r->sku ? ' (' . $r->sku . ')' : '')])->all()]);
    }
}
