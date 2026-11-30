@extends('layouts.app')
@section('title', __('control.menu'))

@section('content')
<section class="content-header no-print">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('control.menu') }}
        <small class="tw-text-gray-600">{{ __('control.lead') }}</small>
    </h1>
</section>

<section class="content">
    @include('business_review.partials.styles')
    <style>
        .br-filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; margin-bottom: 14px; }
        .br-filters .form-group { margin: 0; }
        .br-filters label { font-size: 12px; color: #475467; font-weight: 600; margin-bottom: 3px; display: block; }
        .br-filters .form-control { height: 38px; border-radius: 8px; }
        .br-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-left: auto; }
        #br_custom_dates { display: none; gap: 10px; }
        #br_custom_dates.on { display: flex; }
        .me .br-h { scroll-margin-top: 70px; }
        .me-warn { border: 1px solid #fecdca; background: #fef3f2; color: #912018; border-radius: 10px; padding: 9px 12px; margin: 4px 0 0; font-size: 13px; }
        .me-go { font-weight: 700; white-space: nowrap; margin-left: 6px; font-size: 12px; }
        .me-link { display: block; padding: 3px 0; font-weight: 600; }
        #me_checklist_table td { padding: 6px 0; }
        @media print {
            .no-print, .br-filters, .main-footer, .posinnova-ticker { display: none !important; }
            .br-sheet { border: 0; box-shadow: none; padding: 0; }
            .content, .content-wrapper { padding: 0 !important; margin: 0 !important; }
            .br-keep { page-break-inside: avoid; }
        }
    </style>

    <form method="GET" action="{{ action([\App\Http\Controllers\BusinessReviewController::class, 'monthEnd']) }}" class="br-filters no-print" id="br_filters">
        <div class="form-group">
            <label for="br_period">{{ __('review.period') }}</label>
            <select name="period" id="br_period" class="form-control">
                @foreach ($presets as $key => $range)
                    <option value="{{ $key }}" {{ $period === $key ? 'selected' : '' }}>{{ __('review.p_' . $key) }} ({{ $tu->format_date($range[0]->format('Y-m-d')) }} – {{ $tu->format_date($range[1]->format('Y-m-d')) }})</option>
                @endforeach
                <option value="custom" {{ $period === 'custom' ? 'selected' : '' }}>{{ __('review.p_custom') }}</option>
            </select>
        </div>
        <div id="br_custom_dates" class="{{ $period === 'custom' ? 'on' : '' }}">
            <div class="form-group">
                <label for="br_start">{{ __('review.from') }}</label>
                <input type="date" name="start" id="br_start" class="form-control" value="{{ $d['start']->format('Y-m-d') }}">
            </div>
            <div class="form-group">
                <label for="br_end">{{ __('review.to') }}</label>
                <input type="date" name="end" id="br_end" class="form-control" value="{{ $d['end']->format('Y-m-d') }}">
            </div>
        </div>
        @if (count($locations) > 1)
            <div class="form-group">
                <label for="br_location">{{ __('business.location') }}</label>
                <select name="location_id" id="br_location" class="form-control">
                    <option value="">{{ __('review.all_locations') }}</option>
                    @foreach ($locations as $id => $name)
                        <option value="{{ $id }}" {{ (string) $location_id === (string) $id ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none" style="height:38px;" id="br_show">
            <i class="fas fa-sync-alt"></i> {{ __('review.show') }}</button>
        <div class="br-actions">
            @if (\App\Utils\Ai\BusinessAssistant::available(auth()->user(), session('user.business_id')))
                <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-text-white tw-border-none" style="height:38px;background:linear-gradient(90deg,#4f46e5,#7c3aed);" id="br_ai_explain"
                    data-pi-ask="{{ __('ai.explain_month_end') }}" data-pi-page="month_end"><span aria-hidden="true">✨</span> {{ __('ai.explain') }}</button>
            @endif
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" style="height:38px;" id="br_print"><i class="fas fa-print"></i> {{ __('review.print') }}</button>
            <button type="submit" form="br_pdf_form" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" style="height:38px;" id="br_pdf"><i class="fas fa-file-pdf"></i> {{ __('review.pdf') }}</button>
            <a href="{{ action([\App\Http\Controllers\BusinessReviewController::class, 'monthEndExcel']) }}?{{ http_build_query(['period' => $period, 'start' => $d['start']->format('Y-m-d'), 'end' => $d['end']->format('Y-m-d'), 'location_id' => $location_id]) }}"
               class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" style="height:38px;" id="me_excel" title="{{ __('control.excel_title') }}"><i class="fas fa-file-excel"></i> {{ __('control.excel') }}</a>
        </div>
    </form>

    <form method="POST" action="{{ action([\App\Http\Controllers\BusinessReviewController::class, 'monthEndPdf']) }}" id="br_pdf_form" class="no-print">
        @csrf
        <input type="hidden" name="period" value="{{ $period }}">
        <input type="hidden" name="start" value="{{ $d['start']->format('Y-m-d') }}">
        <input type="hidden" name="end" value="{{ $d['end']->format('Y-m-d') }}">
        <input type="hidden" name="location_id" value="{{ $location_id }}">
    </form>

    <div class="br-sheet" id="me_report">
        @include('business_review.partials.month_end_body')
    </div>
</section>
@endsection

@section('javascript')
<script>
    $(function () {
        $('#br_period').on('change', function () {
            $('#br_custom_dates').toggleClass('on', this.value === 'custom');
            if (this.value !== 'custom') $('#br_filters').trigger('submit');
        });
        $('#br_location').on('change', function () { $('#br_filters').trigger('submit'); });
        $('#br_print').on('click', function () { window.print(); });
        // checklist "See" links and the bubble's links (…#me_cash): go to the section
        var goTo = function (hash, smooth) {
            var el = hash && hash.indexOf('#me_') === 0 ? document.getElementById(hash.slice(1)) : null;
            if (el) { el.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'start' }); }
            return !!el;
        };
        $(document).on('click', 'a[href^="#me_"]', function (e) {
            if (goTo(this.getAttribute('href'), true)) {
                e.preventDefault();
                try { history.replaceState(null, '', this.getAttribute('href')); } catch (x) {}
            }
        });
        if (location.hash) { setTimeout(function () { goTo(location.hash, false); }, 150); }
    });
</script>
@endsection
