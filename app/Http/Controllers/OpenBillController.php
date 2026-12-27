<?php

namespace App\Http\Controllers;

use App\Exceptions\OpenBillException;
use App\Exceptions\RefusedEntry;
use App\Restaurant\ResTable;
use App\User;
use App\Utils\OpenBills;
use App\Utils\OutsideTests;
use Illuminate\Http\Request;

/** Open bills at the till: the list, one bill, and what is done to it (App\Utils\OpenBills). */
class OpenBillController extends Controller
{
    private function business(): int
    {
        abort_unless(OpenBills::on() && OpenBills::mayUse(), 403);

        return (int) session('user.business_id');
    }

    /** The bills waiting at a place; n=1: only how many. */
    public function index(Request $request)
    {
        $bid = $this->business();
        $u = auth()->user();
        $place = (int) $request->input('location') ?: null;
        if ($request->boolean('n')) {
            return response()->json(['count' => OpenBills::count($bid, $u, $place)]);
        }
        $places = $u->permitted_locations($bid);
        $tables = $place && ($places === 'all' || in_array($place, $places)) && (new \App\Utils\Util())->isModuleEnabled('tables')
            ? ResTable::where('business_id', $bid)->where('location_id', $place)->orderBy('name')->get(['id', 'name']) : [];

        return response()->json(['bills' => OpenBills::board($bid, $u, $place), 'tables' => $tables, 'methods' => $place ? OpenBills::methods($bid, $place) : [], 'removed' => $this->mayRead()]);
    }

    public function show($id)
    {
        $bid = $this->business();

        return $this->answer(fn () => ['bill' => OpenBills::card($bid, auth()->user(), (int) $id)]);
    }

    public function act(Request $request, $id, $what)
    {
        $bid = $this->business();
        $u = auth()->user();
        $id = (int) $id;
        $in = $request->all();

        return $this->answer(function () use ($bid, $u, $id, $what, $in) {
            switch ($what) {
                case 'off': return OpenBills::takeOff($bid, $u, $id, $in);
                case 'undo': return OpenBills::undo($bid, $u, $id, (int) ($in['event'] ?? 0));
                case 'move': return OpenBills::move($bid, $u, $id, $in);
                case 'name': return OpenBills::rename($bid, $u, $id, $in);
                case 'pay': return OpenBills::pay($bid, $u, $id, $in);
                case 'later': return OpenBills::later($bid, $u, $id, $in);
                case 'cancel': return OpenBills::cancel($bid, $u, $id, $in);
            }
            abort(404);
        });
    }

    private function answer(callable $do)
    {
        try {
            return response()->json(['success' => 1] + $do());
        } catch (OpenBillException | RefusedEntry $e) {
            return response()->json(['success' => 0, 'msg' => $e->getMessage()]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json(['success' => 0, 'msg' => OpenBills::words($e)]);
        }
    }

    private function mayRead(): bool
    {
        return OpenBills::mayTakeOff();
    }

    /** For the owner: what was taken off bills, by whom, how long after it was served. */
    public function removed(Request $request)
    {
        $bid = $this->business();
        abort_unless($this->mayRead(), 403);
        $to = (OutsideTests::date($request->input('to')) ?: today())->min(today());
        $from = OutsideTests::date($request->input('from')) ?: $to->copy()->startOfMonth();
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $rows = OpenBills::removed($bid, auth()->user(), $from, $to, (int) $request->input('who') ?: null);

        return view('open_bills.removed', ['rows' => $rows, 'from' => $from, 'to' => $to, 'who' => (int) $request->input('who'), 'people' => User::where('business_id', $bid)->orderBy('first_name')->get()->mapWithKeys(fn ($u) => [$u->id => trim($u->user_full_name)])]);
    }
}
