{{-- PosInnova: what "Check the stock" found. $rows: [kind => rows] (App\Utils\StockHealth::check); $sure: how many the button can put right. --}}
@php
    $q = fn ($n) => \App\Utils\StockHealth::q($n);
    $count = count($rows['count']);
    $below = count($rows['below']);
    $kept = count($rows['kept']);
    $checked = trans_choice('stockbook.h_checked', $products, ['n' => $q($products), 'time' => $time]);
@endphp
@if(! $sure && ! $count && ! $below)
    <div class="sh-card sh-good sh-all">
        <i class="fas fa-check-circle" aria-hidden="true"></i>
        <span><b>@lang('stockbook.h_good')</b><small>{{ $checked }}</small></span>
    </div>
@else
    <p class="text-muted sh-when">{{ $checked }}</p>
@endif

@if($sure)
    <div class="sh-card sh-sure">
        <div class="sh-head">
            <div>
                <h3>{{ trans_choice('stockbook.h_fix_t', $sure, ['n' => $sure]) }}</h3>
                <p>@lang('stockbook.h_fix_s')</p>
            </div>
            <button type="button" class="btn btn-primary btn-lg" id="sh_fix" data-say="{{ trans_choice('stockbook.h_fix_ask', $sure, ['n' => $sure]) }}"><i class="fas fa-magic" aria-hidden="true"></i> {{ trans_choice('stockbook.h_fix_btn', $sure, ['n' => $sure]) }}</button>
        </div>
        @foreach(array_slice(array_merge($rows['stock'], $rows['purchases']), 0, $show) as $r)
            <div class="sh-row">
                @include('stock_health.name')
                <div class="sh-figs">
                    @if($r['say'] === 'fix')
                        <b>{{ $q($r['stock']) }} → {{ $q($r['right']) }}</b> {{ $r['unit'] }}
                        <small>@lang('stockbook.h_r_stock')</small>
                    @else
                        <b>{{ $q($r['stock']) }}</b> {{ $r['unit'] }}
                        <small>@lang('stockbook.h_r_purchases', ['n' => $q($r['stock'] - $r['left'])])</small>
                    @endif
                </div>
            </div>
        @endforeach
        @if($sure > $show)
            <p class="text-muted sh-more">@lang('stockbook.h_more_fix', ['n' => $show])</p>
        @endif
    </div>
@endif

@foreach(['count' => $count, 'below' => $below] as $kind => $n)
    @continue(! $n)
    <div class="sh-card">
        <div class="sh-head">
            <div>
                <h3>{{ trans_choice('stockbook.h_'.$kind.'_t', $n, ['n' => $n]) }}</h3>
                <p>@lang('stockbook.h_'.$kind.'_s')</p>
                @if(! $may_count)
                    <p><i class="fas fa-info-circle" aria-hidden="true"></i> @lang('stockbook.s_shop_counts')</p>
                @endif
            </div>
        </div>
        @foreach(array_slice($rows[$kind], 0, $show) as $r)
            @php $field = 'sh_'.$r['location_id'].'_'.$r['variation_id']; @endphp
            <div class="sh-row">
                @include('stock_health.name')
                <div class="sh-figs">
                    @if($kind === 'below')
                        <span><b class="text-danger">{{ $q($r['stock']) }}</b> {{ $r['unit'] }}</span>
                    @else
                        <span>@lang('stockbook.h_f_stock') <b>{{ $q($r['stock']) }}</b></span>
                        <span>@lang('stockbook.h_f_history') <b>{{ $q($r['right']) }}</b></span>
                        <span>@lang('stockbook.h_f_purchases') <b>{{ $q($r['left']) }}</b></span>
                    @endif
                </div>
                @if($may_count)
                    <form class="sh-count no-print" data-name="{{ $r['name'] }}" data-place="{{ $r['place'] }}" data-was="{{ $q($r['stock']) }}" autocomplete="off">
                        @csrf
                        <input type="hidden" name="location_id" value="{{ $r['location_id'] }}">
                        <input type="hidden" name="variation_id" value="{{ $r['variation_id'] }}">
                        <input type="hidden" name="seen" value="{{ $r['stock'] }}">
                        <label for="{{ $field }}">@lang('stockbook.h_counted')</label>
                        <input type="text" inputmode="decimal" name="counted" id="{{ $field }}" class="form-control" maxlength="12">
                        <button type="submit" class="btn btn-default">@lang('messages.save')</button>
                    </form>
                @endif
            </div>
        @endforeach
        @if($n > $show)
            <p class="text-muted sh-more">@lang('stockbook.h_more_count', ['n' => $show])</p>
        @endif
    </div>
@endforeach

@if($kept)
    <details class="sh-card sh-kept">
        <summary>{{ trans_choice('stockbook.kept_n', $kept, ['n' => $kept]) }}</summary>
        <p class="text-muted">@lang('stockbook.kept_why')</p>
        @foreach(array_slice($rows['kept'], 0, $show) as $r)
            <div class="sh-row">
                @include('stock_health.name')
                <div class="sh-figs"><span>@lang('stockbook.h_f_stock') <b>{{ $q($r['stock']) }}</b></span> <span>@lang('stockbook.h_f_history') <b>{{ $q($r['right']) }}</b></span></div>
            </div>
        @endforeach
    </details>
@endif
