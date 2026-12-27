<?php

namespace App\Utils;

use App\HotelFolioLine;
use App\HotelReservation;
use App\HotelRoom;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hotel: how full the house is and what a room brings in. One place for the hotel reports, the dashboard
 * and the assistant, so the same dates always give the same figures.
 *   occupancy = nights sold / nights that could be sold (rooms out of order left out)
 *   adr       = room income / nights sold (what a sold night brings in)
 *   revpar    = room income / nights that could be sold
 */
class HotelFigures
{
    /** Nights on the bill between two dates (both inside), day by day, by type of room, by where the booking came from. */
    public static function occupancy($business_id, Carbon $from, Carbon $to): array
    {
        $rooms = HotelRoom::where('business_id', $business_id)->where('is_active', 1)->with('type')->get();
        $nights = HotelFolioLine::where('hotel_folio_lines.business_id', $business_id)->where('kind', 'night')->whereNull('voided_at')
            ->whereBetween('night_key', [$from->toDateString(), $to->toDateString()])
            ->join('hotel_reservations as r', 'r.id', '=', 'hotel_folio_lines.reservation_id')
            ->select('hotel_folio_lines.night_key', 'hotel_folio_lines.transaction_id', 'r.room_type_id', 'r.source')->get();
        $ids = $nights->pluck('transaction_id')->filter()->all() ?: [0];
        $room_rev = DB::table('transaction_sell_lines as sl')->join('products as p', 'p.id', '=', 'sl.product_id')
            ->whereIn('sl.transaction_id', $ids)->where('p.sku', 'like', 'HTL-ROOM-%')
            ->groupBy('sl.transaction_id')->select('sl.transaction_id', DB::raw('SUM(sl.quantity * sl.unit_price_inc_tax) as amount'))->pluck('amount', 'transaction_id');
        // a discount on a night lowers what the night brought in
        $finals = DB::table('transactions')->whereIn('id', $ids)->select('id', 'final_total', 'total_before_tax')->get()->keyBy('id');
        $value = function ($tid) use ($room_rev, $finals) {
            $gross = (float) ($room_rev[$tid] ?? 0);
            $t = $finals->get($tid);
            if (! $t || (float) $t->total_before_tax <= 0) {
                return $gross;
            }

            return $gross * min(1, (float) $t->final_total / (float) $t->total_before_tax);
        };

        $by_day = $nights->groupBy(fn ($n) => $n->night_key->toDateString());
        $days = [];
        $tot_sold = 0;
        $tot_sellable = 0;
        $tot_rev = 0;
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $ds = $d->toDateString();
            $sellable = $rooms->filter(fn ($r) => ! $r->outOfOrderOn($ds))->count();
            $sold = $by_day->get($ds, collect());
            $rev = $sold->sum(fn ($n) => $value($n->transaction_id));
            $days[] = ['date' => $d->copy(), 'sold' => $sold->count(), 'sellable' => $sellable, 'pct' => $sellable ? round($sold->count() / $sellable * 100) : 0, 'revenue' => $rev];
            $tot_sold += $sold->count();
            $tot_sellable += $sellable;
            $tot_rev += $rev;
        }
        $by_type = $rooms->groupBy('room_type_id')->map(function ($rs, $tid) use ($nights, $value, $tot_sellable, $rooms) {
            $lines = $nights->where('room_type_id', $tid);
            $share = $rooms->count() ? $rs->count() / $rooms->count() : 0;

            return ['name' => optional($rs->first()->type)->name, 'rooms' => $rs->count(), 'nights' => $lines->count(),
                'pct' => $tot_sellable && $share ? round($lines->count() / ($tot_sellable * $share) * 100) : 0,
                'revenue' => $lines->sum(fn ($n) => $value($n->transaction_id))];
        })->values();
        $sources = $nights->groupBy('source')->map(fn ($g, $s) => ['source' => $s, 'nights' => $g->count()])->sortByDesc('nights')->values();

        return ['days' => $days, 'by_type' => $by_type, 'sources' => $sources, 'kpi' => [
            'occupancy' => $tot_sellable ? round($tot_sold / $tot_sellable * 100, 1) : 0, 'sold' => $tot_sold,
            'adr' => $tot_sold ? $tot_rev / $tot_sold : 0, 'revpar' => $tot_sellable ? $tot_rev / $tot_sellable : 0, 'revenue' => $tot_rev,
        ]];
    }

    /**
     * The last night that is over: tonight is still being sold, counting it would make a good month look worse than it
     * is. A hotel that opened after $from starts at its first night: no false empty nights before it existed.
     *
     * @return array [from, to] or null when no night of these dates is over yet
     */
    public static function nightsOver($business_id, Carbon $from, Carbon $to): ?array
    {
        $last = Hotel::hotelDay($business_id)->copy()->subDay();
        $first = HotelReservation::where('business_id', $business_id)->whereNotNull('checked_in_at')->min('arrival');
        $a = $first && Carbon::parse($first)->gt($from) ? Carbon::parse($first)->startOfDay() : $from->copy();
        $b = $to->gt($last) ? $last : $to->copy();

        return $first && $a->lte($b) ? [$a, $b] : null;
    }

    /** Tonight and the nights to come: rooms taken (in the house or booked) and rooms that can be sold, day by day. */
    public static function ahead($business_id, int $nights = 14): array
    {
        $start = Hotel::hotelDay($business_id)->copy();
        $rooms = HotelRoom::where('business_id', $business_id)->where('is_active', 1)->get();
        $res = HotelReservation::where('business_id', $business_id)->whereIn('status', ['tentative', 'confirmed', 'checked_in'])
            ->whereDate('arrival', '<', $start->copy()->addDays($nights)->toDateString())
            ->where(fn ($q) => $q->whereDate('departure', '>', $start->toDateString())->orWhere('status', 'checked_in'))->get(['arrival', 'departure', 'status']);
        $out = [];
        for ($i = 0; $i < $nights; $i++) {
            $d = $start->copy()->addDays($i);
            $on = $res->filter(fn ($r) => $r->arrival->lte($d) && ($r->departure->gt($d) || ($i === 0 && $r->status === 'checked_in')));
            $sellable = $rooms->filter(fn ($r) => ! $r->outOfOrderOn($d->toDateString()))->count();
            $out[] = ['date' => $d, 'taken' => $on->count(), 'waiting' => $on->where('status', 'tentative')->count(), 'sellable' => $sellable, 'pct' => $sellable ? round($on->count() / $sellable * 100) : 0];
        }

        return $out;
    }

    /** Bookings made, arrivals, cancelled, did not come, between two dates. */
    public static function bookings($business_id, Carbon $from, Carbon $to): array
    {
        $q = fn ($col) => HotelReservation::where('business_id', $business_id)->whereDate($col, '>=', $from->toDateString())->whereDate($col, '<=', $to->toDateString());
        $in = $q('checked_in_at');

        return ['made' => $q('created_at')->count(), 'arrived' => (clone $in)->count(), 'guests' => (int) (clone $in)->selectRaw('SUM(adults + COALESCE(children, 0)) n')->value('n'),
            'cancelled' => $q('cancelled_at')->where('status', 'cancelled')->count(), 'no_show' => $q('arrival')->where('status', 'no_show')->count()];
    }

    /** What the guests of the last year still owe on their stays: [total, stays]. */
    public static function owed($business_id): array
    {
        $f = new HotelFolio();
        $b = HotelReservation::where('business_id', $business_id)->whereIn('status', ['checked_in', 'checked_out'])
            ->where(fn ($q) => $q->where('status', 'checked_in')->orWhere('checked_out_at', '>=', Hotel::today()->subMonths(12)))
            ->get()->map(fn ($r) => $f->balance($r))->filter(fn ($x) => $x > 0.004);

        return [round($b->sum(), 2), $b->count()];
    }

    /** The halls, the gym and the pressing between two dates: how many people and orders, not only the money. */
    public static function services($business_id, Carbon $from, Carbon $to, array $modules): array
    {
        $on = fn ($q, $col) => $q->whereDate($col, '>=', $from->toDateString())->whereDate($col, '<=', $to->toDateString());
        $out = [];
        if (in_array('halls', $modules, true)) {
            $b = fn () => DB::table('hall_bookings')->where('business_id', $business_id);
            $next = fn () => $b()->where('status', 'confirmed')->where('starts_at', '>', now());
            $out['hall'] = ['events' => $on($b(), 'starts_at')->whereIn('status', ['confirmed', 'done'])->count(), 'guests' => (int) $on($b(), 'starts_at')->whereIn('status', ['confirmed', 'done'])->sum('guests'),
                'asked' => $on($b(), 'created_at')->where('status', '!=', 'closed')->count(), 'waiting' => $b()->whereIn('status', ['request', 'held'])->where('starts_at', '>', now())->count(), 'coming' => $next()->count()];
        }
        if (in_array('gym', $modules, true)) {
            $today = Carbon::today()->toDateString();
            $live = fn () => DB::table('gym_memberships')->where('business_id', $business_id)->where('start_date', '<=', $today)->where('end_date', '>=', $today);
            $out['gym'] = ['visits' => $on(DB::table('gym_visits')->where('business_id', $business_id), 'visited_at')->count(),
                'passes' => $on(DB::table('gym_memberships')->where('business_id', $business_id), 'created_at')->count(),
                'members' => $live()->distinct()->count('member_id'),
                'ending' => $live()->where('end_date', '<=', Carbon::today()->addDays(7)->toDateString())->distinct()->count('member_id')];
        }
        if (in_array('pressing', $modules, true)) {
            $orders = fn () => DB::table('pressing_orders')->where('business_id', $business_id)->where('status', '!=', 'cancelled');
            $out['pressing'] = ['orders' => $on($orders(), 'received_at')->count(),
                'pieces' => $on($orders()->join('pressing_pieces as p', 'p.order_id', '=', 'pressing_orders.id'), 'received_at')->count(),
                'working' => $orders()->whereIn('status', ['received', 'washing', 'ironing'])->count(),
                'late' => $orders()->whereIn('status', ['received', 'washing', 'ironing'])->where('ready_at', '<', now())->count(),
                'to_collect' => $orders()->where('status', 'ready')->count()];
        }

        return $out;
    }
}
