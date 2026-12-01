<?php

namespace App\Http\Controllers;

use App\Utils\ProductAssistant;
use Illuminate\Http\Request;

/**
 * PosInnova: "Add a product" in the activity bubble (App\Utils\ProductAssistant): what the flow needs, products
 * that may already be the one, the AI reading a description and answering a step's question, the check
 * (problems, warnings and the summary to tick) and the creation itself. Everyone allowed to create products.
 */
class ProductAssistantController extends Controller
{
    protected function guard()
    {
        if (! ProductAssistant::available(auth()->user(), session('user.business_id'))) {
            abort(403, 'Unauthorized action.');
        }
    }

    protected function draft(Request $request)
    {
        $d = $request->input('draft');
        if (is_string($d)) {
            $d = json_decode($d, true);
        }

        return is_array($d) ? $d : [];
    }

    public function setup()
    {
        $this->guard();

        return response()->json((new ProductAssistant())->setup(auth()->user(), session('user.business_id')));
    }

    public function find(Request $request)
    {
        $this->guard();

        return response()->json(['rows' => (new ProductAssistant())->find(session('user.business_id'), $request->input('q'))]);
    }

    public function read(Request $request)
    {
        $this->guard();
        $pa = new ProductAssistant();
        $bid = session('user.business_id');
        $r = $pa->read(auth()->user(), $bid, $request->input('text'), $pa->setup(auth()->user(), $bid));
        if (! $r['ok']) {
            $r['message'] = __('ai.err_' . ($r['error'] ?? 'busy'));
        }

        return response()->json($r);
    }

    public function ask(Request $request)
    {
        $this->guard();
        $r = (new ProductAssistant())->answer(auth()->user(), session('user.business_id'), $request->input('question'), (int) $request->input('step'), $this->draft($request));
        if (! $r['ok']) {
            $r['message'] = __('ai.err_' . ($r['error'] ?? 'busy'));
        }

        return response()->json($r);
    }

    public function check(Request $request)
    {
        $this->guard();
        $r = (new ProductAssistant())->check(auth()->user(), session('user.business_id'), $this->draft($request));
        unset($r['plan']);

        return response()->json($r);
    }

    public function create(Request $request)
    {
        $this->guard();
        if (! $request->boolean('checked')) {
            return response()->json(['ok' => false, 'errors' => [['step' => 5, 'msg' => __('padd.e_tick')]], 'warnings' => []]);
        }
        $image = $request->file('image');
        if ($image && (! $image->isValid() || ! str_starts_with((string) $image->getMimeType(), 'image/') || $image->getSize() > 5 * 1024 * 1024)) {
            return response()->json(['ok' => false, 'errors' => [['step' => 1, 'msg' => __('padd.e_photo')]], 'warnings' => []]);
        }

        return response()->json((new ProductAssistant())->create(auth()->user(), session('user.business_id'), $this->draft($request), $image ?: null));
    }
}
