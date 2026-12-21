@extends('layouts.app')
@section('title', __('rfq.title'))

@section('content')
@include('price_request.partials.styles')
<section class="content rq" id="rq_index">
    <div class="rq-head">
        <div><h1><i class="fas fa-file-invoice-dollar" style="color:#1570ef;"></i> {{ __('rfq.title') }}</h1><p>{{ __('rfq.lead') }}</p></div>
        @if (\App\Utils\PriceRequests::canMake(auth()->user()))
            <div class="rq-acts"><a href="{{ url('price-requests/create') }}" class="rq-btn pri" id="rq_new"><i class="fas fa-plus"></i> {{ __('rfq.new') }}</a></div>
        @endif
    </div>
    @if ($waiting)
        <div class="rq-note amber" id="rq_waiting_note"><i class="fas fa-file-signature"></i> {{ trans_choice('rfq.waiting_note', $waiting, ['n' => $waiting]) }}</div>
    @endif
    <div style="display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap;">
        @foreach (['open' => __('rfq.tab_open'), 'done' => __('rfq.tab_done'), 'all' => __('rfq.tab_all')] as $k => $lbl)
            <a href="{{ url('price-requests?tab='.$k) }}" class="rq-btn sm {{ $tab === $k ? 'pri' : '' }}" id="rq_tab_{{ $k }}">{{ $lbl }}</a>
        @endforeach
    </div>
    <div class="rq-card" style="padding:0;">
        @if ($list->isEmpty())
            <div style="padding:28px;text-align:center;" class="rq-muted" id="rq_empty">
                <i class="fas fa-inbox" style="font-size:28px;color:#d0d5dd;"></i><br>{{ __('rfq.none') }}
                <div class="rq-small" style="max-width:520px;margin:8px auto 0;">{{ __('rfq.none_hint') }}</div>
            </div>
        @else
            <div class="rq-scroll" style="border:0;">
                <table class="rq-table" id="rq_list">
                    <thead><tr><th>{{ __('rfq.col_ref') }}</th><th>{{ __('rfq.col_what') }}</th><th>{{ __('rfq.col_deadline') }}</th><th>{{ __('rfq.col_answers') }}</th><th>{{ __('rfq.col_status') }}</th></tr></thead>
                    <tbody>
                    @foreach ($list as $r)
                        @php $st = $r->stage(); @endphp
                        <tr data-id="{{ $r->id }}">
                            <td><a href="{{ url('price-requests/'.$r->id) }}" style="font-weight:700;display:inline-block;padding:10px 0;">{{ $r->ref_no }}</a><div class="rq-small rq-muted">{{ $r->created_at->format('d/m/Y') }} · {{ optional($r->creator)->first_name }}</div></td>
                            <td><a href="{{ url('price-requests/'.$r->id) }}" style="color:#101828;">{{ $r->title ?: __('rfq.no_title') }}</a><div class="rq-small rq-muted">{{ trans_choice('rfq.n_items', $r->lines_count, ['n' => $r->lines_count]) }}@if ($r->location) · {{ $r->location->name }}@endif</div></td>
                            <td>{{ $r->deadline ? $r->deadline->format('d/m/Y H:i') : '-' }}</td>
                            <td>{{ $r->answered_count }} / {{ $r->suppliers_count }}</td>
                            <td><span class="rq-pill {{ $st }}">{{ __('rfq.st_'.$st) }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    {{ $list->links() }}
</section>
@endsection
