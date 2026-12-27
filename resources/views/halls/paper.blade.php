{{-- PosInnova halls: the papers of a booking. quote / booking: for the customer (also their own page, $public); sheet: for the team, no price --}}
@php
    use App\Utils\Halls;
    $m = fn ($n) => \App\Utils\HotelSite::money($b->business_id, $n);
    $wait = in_array($b->status, ['request', 'quote', 'held'], true);
    $day = fn ($d) => $d->copy()->locale($lang)->isoFormat('dddd D MMMM YYYY');
    $tel = optional($loc)->mobile;
    $wa = preg_replace('/\D+/', '', (string) $tel);
    $wa = strlen($wa) === 9 ? '237' . $wa : $wa;
    $sheet = $kind === 'sheet';
    $over = $b->ends_at->lt(now());
    $asked = $public && $b->status === 'request';
    $head = __($asked ? 'halls.p_request' : 'halls.p_' . $kind);
@endphp
<!doctype html>
<html lang="{{ $lang }}" data-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $head }} {{ $b->ref_no }} · {{ $biz->name }}</title>
<style>
  @page { size: A4; margin: 14mm; }
  * { box-sizing: border-box; }
  body { margin: 0; background: #eef1f5; color: #101828; font: 15px/1.5 "Segoe UI", Roboto, Arial, sans-serif; }
  .bar { max-width: 800px; margin: 14px auto 0; padding: 0 14px; display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: center; }
  .bar a, .bar button, .btn { font: inherit; font-weight: 700; min-height: 44px; padding: 9px 16px; border-radius: 9px; border: 1px solid #98a2b3; background: #fff; color: #101828; text-decoration: none; cursor: pointer; display: inline-flex; align-items: center; }
  .btn.main { background: #101828; border-color: #101828; color: #fff; } .btn.wa { background: #067647; border-color: #067647; color: #fff; }
  .p { max-width: 800px; margin: 14px auto 30px; background: #fff; padding: 34px 38px; border-radius: 12px; box-shadow: 0 1px 4px rgba(16,24,40,.14); }
  .top { display: flex; justify-content: space-between; gap: 20px; align-items: flex-start; border-bottom: 3px solid #101828; padding-bottom: 16px; }
  .top img { max-height: 74px; max-width: 200px; display: block; margin-bottom: 6px; } .top .biz { font-weight: 700; font-size: 18px; } .top small { display: block; color: #475467; font-size: 13.5px; }
  .top h1 { margin: 0; font-size: 25px; text-align: right; line-height: 1.2; } .top .no { text-align: right; color: #475467; }
  dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px 22px; margin: 20px 0; } dt { font-size: 12.5px; color: #667085; font-weight: 700; } dd { margin: 1px 0 0; font-weight: 600; } dd .big { font-size: 18px; font-weight: 700; } dd .big::first-letter { text-transform: uppercase; }
  table { width: 100%; border-collapse: collapse; margin: 8px 0 4px; } th { text-align: left; font-size: 12.5px; color: #475467; border-bottom: 2px solid #d0d5dd; padding: 8px 6px; } td { padding: 9px 6px; border-bottom: 1px solid #eaecf0; vertical-align: top; } td small { display: block; color: #475467; }
  .r { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; } .tot td { border-bottom: 0; font-weight: 700; padding: 6px; } .tot.big td { font-size: 19px; border-top: 2px solid #101828; }
  .say { border-radius: 10px; padding: 12px 15px; margin: 14px 0; background: #eff4ff; color: #1849a9; font-weight: 600; } .say.ok { background: #e5f4e4; color: #05603a; } .say.no { background: #fee4e2; color: #912018; } .say.wait { background: #fef0c7; color: #7a2e0e; }
  h2 { font-size: 15px; margin: 20px 0 4px; } p { margin: 4px 0; white-space: pre-line; }
  .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 34px; } .sign div { border-top: 1px solid #667085; padding-top: 6px; color: #475467; margin-top: 46px; }
  .box { width: 22px; height: 22px; border: 2px solid #475467; border-radius: 5px; display: inline-block; }
  .act { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 18px; } .act form { margin: 0; }
  @media (max-width: 560px) { .p { padding: 22px 16px; border-radius: 0; margin-top: 10px; } .top { flex-direction: column; } .top h1, .top .no { text-align: left; } .q { display: none; } }
  @media print { body { background: #fff; font-size: 13.5px; } .noprint { display: none !important; } .p { box-shadow: none; margin: 0; padding: 0; max-width: none; } .say { border: 1px solid #98a2b3; background: #fff; color: #101828; } }
</style>
</head>
<body>
<div class="bar noprint"><button type="button" onclick="window.print()">{{ __($public ? 'halls.p_print' : 'halls.b_print') }}</button>
    <a href="{{ request()->fullUrlWithQuery(['lang' => $lang === 'fr' ? 'en' : 'fr']) }}">{{ $lang === 'fr' ? 'English' : 'Français' }}</a></div>
<main class="p" id="hl_paper" data-kind="{{ $kind }}">
    <div class="top"><div>@if ($logo)<img src="{{ $logo }}" alt="">@endif<span class="biz">{{ $biz->name }}</span>
            <small>{{ implode(', ', array_filter([optional($loc)->landmark, optional($loc)->city])) }}</small>@if ($tel)<small>{{ $tel }}</small>@endif @if (optional($loc)->email)<small>{{ $loc->email }}</small>@endif @if ($biz->tax_number_1)<small>{{ $biz->tax_label_1 }}: {{ $biz->tax_number_1 }}</small>@endif</div>
        <div><h1>{{ $head }}</h1><div class="no">{{ __('halls.p_no') }} {{ $b->ref_no }}<br>{{ now()->format('d/m/Y') }}</div></div></div>

    @if ($public && $b->status === 'cancelled')<div class="say no">{{ __('halls.p_off') }}</div>
    @elseif ($public && $over)<div class="say ok">{{ __('halls.p_past') }}</div>
    @elseif ($asked)<div class="say ok">{{ __('halls.p_received') }}</div>@endif

    <dl>
        <div><dt>{{ __('halls.p_for') }}</dt><dd>{{ $b->asked() }}@if ($b->phone && ! $public)<br>{{ $b->phone }}@endif</dd></div>
        <div><dt>{{ __('halls.p_event') }}</dt><dd>{{ $b->title ?: __('halls.ev_' . $b->event) }}@if ($b->guests)<br>{{ __('halls.people_n', ['n' => $b->guests]) }}@endif</dd></div>
        <div><dt>{{ __('halls.hall') }}</dt><dd><span class="big">{{ $b->hall->name }}</span></dd></div>
        <div style="grid-column:1/-1"><dt>{{ __('halls.p_date') }}</dt><dd><span class="big" style="display:inline-block">{{ $b->days > 1 ? $day($b->starts_at) . ' → ' . $day($b->starts_at->copy()->addDays($b->days - 1)) : $day($b->starts_at) }}, {{ $b->starts_at->format('H:i') }} - {{ $b->ends_at->format('H:i') }}</span></dd></div>
    </dl>

    @if ($sheet)
        @php $t0 = $b->times->first(); @endphp
        <dl style="border:2px solid #101828;border-radius:10px;padding:14px 16px">
            <div><dt>{{ __('halls.p_ready') }}</dt><dd><span class="big">{{ $t0->starts_at->format('H:i') }}</span></dd></div>
            <div><dt>{{ __('halls.p_ends') }}</dt><dd><span class="big">{{ $t0->ends_at->format('H:i') }}</span></dd></div>
            @if ($b->hall->after_minutes)<div><dt>{{ __('halls.p_clean') }}</dt><dd><span class="big">{{ $t0->busy_to->format('H:i') }}</span></dd></div>@endif
        </dl>
        <table><thead><tr><th>{{ __('halls.p_what') }}</th><th class="r">{{ __('halls.p_qty') }}</th><th class="r">{{ __('halls.p_check') }}</th></tr></thead><tbody>
            @foreach ($lines as $x)<tr><td><strong>{{ $x->name }}</strong></td><td class="r"><strong>{{ $x->quantity + 0 }}</strong>{{ $x->per !== 'event' && $b->days > 1 ? ' / ' . __('halls.per_day') : '' }}</td><td class="r"><span class="box"></span></td></tr>@endforeach
        </tbody></table>
        @if ($b->team_note)<h2>{{ __('halls.p_team') }}</h2><p>{{ $b->team_note }}</p>@endif
        @if ($b->note)<h2>{{ __('halls.note_s') }}</h2><p>{{ $b->note }}</p>@endif
    @else
        <table><thead><tr><th>{{ __('halls.p_what') }}</th><th class="r q">{{ __('halls.p_qty') }}</th><th class="r q">{{ __('halls.p_unit') }}</th><th class="r">{{ __('halls.p_sum') }}</th></tr></thead><tbody>
            <tr><td>{{ __('halls.product_hall', ['hall' => $b->hall->name]) }}<small>{{ __('halls.slot_' . $b->slot) }}{{ $b->days > 1 ? ' · ' . __('halls.days_n', ['n' => $b->days]) : '' }}</small></td><td class="r q">1</td><td class="r q">{{ $m($b->hall_price) }}</td><td class="r">{{ $m($b->hall_price) }}</td></tr>
            @foreach ($lines as $x)
                <tr><td>{{ $x->name }}@if ($x->per !== 'event' && $b->days > 1)<small>{{ __('halls.line_days', ['q' => $x->quantity + 0, 'd' => $b->days]) }}</small>@endif</td><td class="r q">{{ Halls::billed($x, $b) + 0 }}</td><td class="r q">{{ $m($x->price) }}</td><td class="r">{{ $m(Halls::billed($x, $b) * $x->price) }}</td></tr>
            @endforeach
        </tbody></table>
        <table style="width:auto;margin-left:auto;min-width:min(330px,100%)"><tbody>
            @if ((float) $b->discount > 0)<tr class="tot"><td>{{ __('halls.discount') }}</td><td class="r">- {{ $m($b->discount) }}</td></tr>@endif
            <tr class="tot big"><td>{{ __('halls.total') }}</td><td class="r">{{ $m(Halls::total($b)) }}</td></tr>
            @if ($f['paid'] > 0 && $b->status !== 'cancelled')<tr class="tot"><td>{{ __('halls.paid') }}</td><td class="r">{{ $m($f['paid']) }}</td></tr><tr class="tot"><td>{{ __('halls.left') }}</td><td class="r">{{ $m($f['left']) }}</td></tr>@endif
        </tbody></table>

        @if (! $over && $b->status !== 'cancelled')
            @if ($wait)<div class="say wait">{{ $b->status === 'held' && $b->hold_until ? __('halls.p_valid', ['t' => $b->hold_until->format('d/m/Y')]) . ' ' : '' }}{{ __($b->status === 'held' ? 'halls.p_confirm' : 'halls.p_not_kept', ['n' => $m($f['confirm'])]) }}</div>
            @else<div class="say ok">{{ __('halls.st_confirmed') }}. {{ $f['left'] > 0 ? __('halls.p_rest', ['n' => $m($f['left']), 'date' => $b->starts_at->copy()->subDays((int) $s['balance_days'])->format('d/m/Y')]) : __('halls.p_nothing') }}</div>@endif
            @if ($f['caution'] > 0)<p>{{ $f['caution_left'] <= 0 ? __('halls.p_caution_got', ['n' => $m($f['caution_held'])]) : __('halls.p_caution', ['n' => $m($f['caution'])]) }}</p>@endif
            @if (trim($s['pay_how']) !== '')<h2>{{ __('halls.p_how') }}</h2><p>{{ $s['pay_how'] }}</p>@endif
            @if ($b->note)<h2>{{ __('halls.note_s') }}</h2><p>{{ $b->note }}</p>@endif
            <h2>{{ __('halls.p_terms') }}</h2>
            <p>{{ __('halls.p_cancel', ['d' => (int) $s['free_days'], 'p' => (int) $s['keep_pct']]) }}@if ($terms !== '')

{{ $terms }}@endif</p>
        @endif
        @if ($public)
            <div class="act noprint">
                @if (in_array($b->status, ['quote', 'held'], true) && ! $over)
                    @if ($b->accepted_at)<div class="say ok" style="margin:0;flex:1 1 100%">{{ __('halls.p_agreed') }}</div>
                    @else<form method="post" action="{{ url('hall/' . $b->token . '/accept') }}">@csrf<button class="btn main" type="submit" id="hl_agree">{{ __('halls.p_agree') }}</button></form>@endif
                @endif
                @if ($wa)<a class="btn wa" rel="noopener" href="https://wa.me/{{ $wa }}?text={{ rawurlencode($b->ref_no . ' · ' . $b->hall->name . ' · ' . Halls::when($b, $lang)) }}">{{ __('halls.p_write') }}</a>@endif
            </div>
        @else<div class="sign"><div>{{ __('halls.p_sign_c') }}</div><div>{{ __('halls.p_sign_h') }}</div></div>@endif
    @endif
</main>
</body>
</html>
