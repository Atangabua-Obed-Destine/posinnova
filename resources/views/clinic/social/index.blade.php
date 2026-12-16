@extends('layouts.app')
@section('title', __('social.title'))

@section('content')
@include('clinic.social.partials.style')
@php
    $m = fn ($x) => '<span class="display_currency" data-currency_symbol="true">' . e((float) $x) . '</span>';
    $asks = function ($c) use ($m) {
        $out = [];
        if ($c->ask_reduction > 0) { $out[] = __('social.red_short', ['amount' => $m($c->ask_reduction)]); }
        if ($c->ask_sponsor > 0) { $out[] = __('social.spo_short', ['name' => e($c->sponsor_name), 'amount' => $m($c->ask_sponsor)]); }
        if ($c->plan_every) { $out[] = __('social.plan_short'); }

        return implode(' · ', $out);
    };
    $who = fn ($c) => '<strong>' . e(optional($c->patient)->name) . '</strong>' . (optional(optional($c->patient)->patientDetails)->file_number ? '<br><small class="text-muted">' . e($c->patient->patientDetails->file_number) . '</small>' : '');
@endphp
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('social.title') <small>@lang('social.sub')</small></h1>
</section>
<section class="content" id="so_index">
    <div class="so-tabs">
        @foreach($tabs as $t)
            <a href="{{ url('clinic/social?tab=' . $t) }}" class="btn {{ $tab === $t ? 'btn-primary' : 'btn-default' }}">@lang('social.tab_' . $t)
                @if($t === 'decide' && $asked->count())<span class="so-count">{{ $asked->count() }}</span>@endif
                @if($t === 'plans' && $late_n)<span class="so-count">{{ __('social.late_n', ['n' => $late_n]) }}</span>@endif</a>
        @endforeach
        @if(\App\Utils\SocialHelp::canAsk())<a href="{{ url('clinic/social/create') }}" class="btn btn-success so-new"><i class="fas fa-plus" aria-hidden="true"></i> @lang('social.new')</a>@endif
    </div>

    @if($tab === 'decide')
        @component('components.widget', ['class' => 'box-solid'])
            <div class="table-responsive"><table class="table table-striped so-table">
                <thead><tr><th>@lang('social.col_patient')</th><th class="text-right">@lang('social.col_owed')</th><th>@lang('social.col_asked')</th><th>@lang('social.col_by')</th><th></th></tr></thead>
                <tbody>
                @forelse($asked as $c)
                    <tr><td>{!! $who($c) !!}</td><td class="text-right">{!! $m($c->debt) !!}</td><td>{!! $asks($c) !!}</td>
                        <td>{{ optional($c->askedBy)->user_full_name }}<br><small class="text-muted">{{ $c->created_at->format('d/m/Y H:i') }}</small></td>
                        <td class="text-right"><a class="btn btn-sm btn-primary" href="{{ url('clinic/social/' . $c->id) }}">{{ \App\Utils\SocialHelp::mayDecide($c) ? __('social.act_decide') : __('social.open') }}</a></td></tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted" style="padding:24px">@lang('social.none_decide')</td></tr>
                @endforelse
                </tbody>
            </table></div>
        @endcomponent
    @elseif($tab === 'plans')
        @component('components.widget', ['class' => 'box-solid'])
            <div class="table-responsive"><table class="table table-striped so-table" id="so_plans">
                <thead><tr><th>@lang('social.col_patient')</th><th>@lang('social.col_family')</th><th class="text-right">@lang('social.col_left')</th><th>@lang('social.col_next')</th><th></th></tr></thead>
                <tbody>
                @forelse($plans as $c)
                    @php $st = $c->standing; @endphp
                    <tr><td>{!! $who($c) !!}</td>
                        <td>{{ $c->family_name }}<br><a href="tel:{{ preg_replace('/[^\d+]/', '', (string) $c->family_phone) }}">{{ $c->family_phone }}</a></td>
                        <td class="text-right">{!! $m($st['left']) !!}</td>
                        <td>@if($st['late'] > 0.004)<span class="so-red"><strong>{!! __('social.plan_late_since', ['amount' => $m($st['late']), 'date' => $st['late_since']->format('d/m/Y')]) !!}</strong></span>
                            @elseif($st['next']){!! $st['next']['today'] ? __('social.plan_next_today', ['amount' => $m($st['next']['amount'])]) : __('social.plan_next', ['amount' => $m($st['next']['amount']), 'date' => $st['next']['date']->format('d/m/Y')]) !!}@endif</td>
                        <td class="text-right"><a class="btn btn-sm btn-primary" href="{{ url('clinic/social/' . $c->id) }}">@lang('social.open')</a></td></tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted" style="padding:24px">@lang('social.none_plans')</td></tr>
                @endforelse
                </tbody>
            </table></div>
        @endcomponent
    @elseif($tab === 'files')
        <form method="GET" action="{{ url('clinic/social') }}" style="max-width:460px;margin-bottom:12px"><input type="hidden" name="tab" value="files">
            <div class="input-group"><input type="text" name="q" class="form-control" value="{{ request('q') }}" maxlength="80" placeholder="{{ __('social.search_ph') }}" aria-label="{{ __('social.search_ph') }}">
                <span class="input-group-btn"><button class="btn btn-primary" aria-label="{{ __('social.show') }}"><i class="fas fa-search" aria-hidden="true"></i></button></span></div></form>
        @component('components.widget', ['class' => 'box-solid'])
            <div class="table-responsive"><table class="table table-striped so-table">
                <thead><tr><th>@lang('social.col_ref')</th><th>@lang('social.col_patient')</th><th>@lang('social.col_asked')</th><th>@lang('social.col_status')</th><th>@lang('social.col_decided_by')</th><th></th></tr></thead>
                <tbody>
                @forelse($files as $c)
                    <tr><td>{{ $c->ref_no }}<br><small class="text-muted">{{ $c->created_at->format('d/m/Y') }}</small></td><td>{!! $who($c) !!}</td><td>{!! $asks($c) !!}</td>
                        <td><span class="label label-{{ ['asked' => 'warning', 'approved' => 'success', 'refused' => 'danger', 'cancelled' => 'default'][$c->status] ?? 'default' }}">{{ __($c->status === 'approved' && $c->planOnly() ? 'social.st_plan' : 'social.st_' . $c->status) }}</span></td>
                        <td>{{ optional($c->decidedBy)->user_full_name }}</td>
                        <td class="text-right"><a class="btn btn-sm btn-default" href="{{ url('clinic/social/' . $c->id) }}">@lang('social.open')</a></td></tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted" style="padding:24px">@lang('social.none_files')</td></tr>
                @endforelse
                </tbody>
            </table></div>
            {{ $files->links() }}
        @endcomponent
    @else
        <form method="GET" action="{{ url('clinic/social') }}" class="form-inline" style="margin-bottom:12px"><input type="hidden" name="tab" value="given">
            <label>@lang('social.from') <input type="date" name="from" class="form-control" value="{{ $from->toDateString() }}"></label>
            <label>@lang('social.to') <input type="date" name="to" class="form-control" value="{{ $to->toDateString() }}"></label>
            <button class="btn btn-primary">@lang('social.show')</button></form>
        <div class="so-figs" id="so_given">
            <div><small>@lang('social.given_total')</small><b>{!! $m($sum['help']) !!}</b></div>
            <div><small>@lang('social.given_promised')</small><b>{!! $m($sum['promised']) !!}</b></div>
            <div><small>@lang('social.given_paid')</small><b class="so-green">{!! $m($sum['paid']) !!}</b></div>
            <div><small>@lang('social.given_patients')</small><b>{{ $sum['patients'] }}</b></div>
        </div>
        @component('components.widget', ['class' => 'box-solid', 'title' => __('social.given_list')])
            <div class="table-responsive"><table class="table table-striped so-table" id="so_given_table" style="width:100%">
                <thead><tr><th>@lang('social.col_date')</th><th>@lang('social.col_ref')</th><th>@lang('social.col_patient')</th><th>@lang('social.reason_col')</th><th class="text-right">@lang('social.col_owed')</th>
                    <th class="text-right">@lang('social.k_reduction')</th><th class="text-right">@lang('social.given_promised')</th><th class="text-right">@lang('social.given_paid')</th><th>@lang('social.col_decided_by')</th></tr></thead>
                <tbody>
                @foreach($cases as $c)
                    <tr><td data-order="{{ optional($c->decided_at)->timestamp }}">{{ optional($c->decided_at)->format('d/m/Y') }}</td><td><a href="{{ url('clinic/social/' . $c->id) }}">{{ $c->ref_no }}</a></td><td>{{ optional($c->patient)->name }}</td>
                        <td>{{ collect($c->reasons ?: [])->map(fn ($r) => __('social.r_' . $r))->implode(', ') }}</td>
                        <td class="text-right">{!! $m($c->debt) !!}</td><td class="text-right">{!! $m($c->given) !!}</td>
                        <td class="text-right">{!! $c->promised > 0 ? $m($c->promised) . '<br><small class="text-muted">' . e($c->sponsor_name) . '</small>' : '' !!}</td><td class="text-right">{!! $c->promised > 0 ? $m($c->sponsor_paid) : '' !!}</td>
                        <td>{{ optional($c->decidedBy)->user_full_name }}</td></tr>
                @endforeach
                </tbody>
            </table></div>
        @endcomponent
        <div class="row">
            @foreach(['why' => $why, 'who' => $by] as $k => $list)
                <div class="col-md-4">
                    @component('components.widget', ['class' => 'box-solid', 'title' => __('social.given_by_' . $k)])
                        <table class="table table-condensed"><tbody>
                            @forelse($list as $name => $x)
                                <tr><td>{{ $k === 'why' ? __('social.r_' . $name) : $name }}</td><td class="text-right">{{ $x['n'] }}</td><td class="text-right">{!! $m($x['amount']) !!}</td></tr>
                            @empty<tr><td class="text-muted">@lang('social.none_given')</td></tr>
                            @endforelse
                        </tbody></table>
                        @if($k === 'why' && $list)<p class="help-block">@lang('social.why_note')</p>@endif
                    @endcomponent
                </div>
            @endforeach
            <div class="col-md-4">
                @component('components.widget', ['class' => 'box-solid', 'title' => __('social.given_sponsors')])
                    <table class="table table-condensed"><tbody>
                        @forelse($sponsors as $s)
                            <tr><td>@if(auth()->user()->can('customer.view'))<a href="{{ action([\App\Http\Controllers\ContactController::class, 'show'], [$s['id']]) }}">{{ $s['name'] }}</a>@else{{ $s['name'] }}@endif
                                <br><small class="{{ $s['due'] > 0.004 ? 'so-red' : 'text-muted' }}">{!! __('social.paid_due', ['paid' => $m($s['paid']), 'due' => $m($s['due'])]) !!}</small></td></tr>
                        @empty<tr><td class="text-muted">—</td></tr>
                        @endforelse
                    </tbody></table>
                @endcomponent
            </div>
        </div>
    @endif
</section>
@endsection

@section('javascript')
<script>
$(function () { if ($('#so_given_table tbody tr').length) { $('#so_given_table').DataTable({ order: [[0, 'desc']] }); } });
</script>
@endsection
