@extends('layouts.app')
@section('title', $ds['code'].' · '.$b->name)

@section('content')
@php
    $fr = app()->getLocale() === 'fr';
    $title = ($ds['name_'.($fr ? 'fr' : 'en')] ?? $ds['code']).($d1 ? ' · '.\Carbon\Carbon::parse($d1)->format('d/m/Y').' – '.\Carbon\Carbon::parse($d2)->format('d/m/Y') : '');
    $page = 'statistics';
    $fmt = function ($v, $ind) {
        if ($v === null || $v === '') { return '—'; }
        if (($ind['value_type'] ?? 'integer') === 'number') { return number_format((float) $v, (int) ($ind['scale'] ?? 2), '.', ' '); }
        if (($ind['value_type'] ?? 'integer') === 'option') { return (string) $v; }
        return number_format((float) $v, 0, '.', ' ');
    };
@endphp
@include('oversight.partials.bar')
@if(! $why)
    <p class="text-muted" id="ov_how">@lang('oversight.how_read')</p>
    @foreach($sections as $sec => $rows)
        @component('components.widget', ['class' => 'box-solid', 'title' => $sec ?: $ds['code']])
            <div class="table-responsive">
            <table class="table table-condensed table-striped ov-stats" style="margin-bottom:0">
                <tbody>
                @foreach($rows as $row)
                    @php($res = $row['res'])
                    <tr data-code="{{ $row['ind']['code'] }}">
                        <td style="width:90px"><small class="text-muted">{{ $row['ind']['code'] }}</small></td>
                        <td>{{ $row['name'] }}
                            @if($row['grid'])
                                <details class="no-print-closed"><summary style="cursor:pointer;font-size:12px" class="text-muted">@lang('oversight.breakdown')</summary>
                                    <table class="table table-bordered table-condensed" style="width:auto;font-size:12px;margin:4px 0">
                                        <tr><th></th>@foreach($row['grid']['cols'] as $c)<th class="text-center">{{ $c }}</th>@endforeach</tr>
                                        @foreach($row['grid']['rows'] as $gr)
                                            <tr><th style="white-space:nowrap">{{ $gr['label'] }}</th>@foreach($gr['cells'] as $cell)<td class="text-center">{{ $res['by'][$cell] ?? 0 }}</td>@endforeach</tr>
                                        @endforeach
                                    </table>
                                </details>
                            @endif
                        </td>
                        <td class="text-right" style="width:140px;font-weight:600">
                            @if($res['mode'] === 'auto')
                                {{ $fmt($res['value'], $row['ind']) }}
                            @elseif(isset($res['typed']) && $res['typed'] !== null)
                                {{ $fmt($res['typed'], $row['ind']) }} <span class="label label-default" title="{{ __('oversight.typed_help') }}">@lang('oversight.typed')</span>
                            @else
                                <span class="text-muted" title="{{ __('oversight.typed_help') }}">@lang('oversight.typed_monthly')</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endcomponent
    @endforeach
    <p class="text-muted" style="font-size:12px">{{ __('oversight.footer', ['now' => now(\App\EdutrustPay\DailyFigures::timezone($b->id))->format('d/m/Y H:i')]) }}</p>
@endif
</section>
@endsection
