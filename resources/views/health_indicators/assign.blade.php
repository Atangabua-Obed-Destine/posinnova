@extends('layouts.app')
@section('title', __('hindicators.who_fills'))

@php
    $nm = fn ($o, $k) => $fr ? (($o[$k.'_fr'] ?? '') ?: ($o[$k.'_en'] ?? '')) : ($o[$k.'_en'] ?? '');
    $guessed = ! $saved && collect($guess)->flatten()->isNotEmpty();
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('hindicators.who_fills')</h1>
</section>

<section class="content" id="hi_assign">
    <p style="max-width:70em;">@lang('hindicators.assign_intro')</p>
    <p>
        <a href="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'index']) }}"><i class="fas fa-arrow-left"></i> @lang('hindicators.title')</a>
        · <a href="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'month']) }}">@lang('hindicators.close_month')</a>
    </p>
    @if ($guessed)
        <div class="callout callout-warning" id="hi_assign_guessed"><i class="fas fa-magic"></i> @lang('hindicators.assign_guessed')</div>
    @endif

    <form method="POST" action="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'saveAssign']) }}" id="hi_assign_form">
        @csrf
        @method('PUT')
        @foreach ($cat['datasets'] as $d)
            @component('components.widget', ['class' => 'box-primary', 'title' => $nm($d, 'name')])
                <table class="table table-condensed hi-assign-table" data-dataset="{{ $d['code'] }}">
                    <thead><tr><th>@lang('hindicators.hm_section')</th><th style="width:45%;">@lang('hindicators.assign_roles')</th></tr></thead>
                    <tbody>
                    @foreach ($sections[$d['code']] ?? [] as $s => $x)
                        @php $cur = $saved[$d['code']][$s] ?? ($guess[$d['code']][$s] ?? []); @endphp
                        <tr data-section="{{ md5($s) }}">
                            <td>
                                <strong>{{ $nm($x, 'section') ?: $nm($d, 'name') }}</strong>
                                <div class="text-muted" style="font-size:11px;">@lang('hindicators.assign_lines', ['n' => $x['lines'], 'typed' => $x['typed']])</div>
                            </td>
                            <td>
                                <select name="a[{{ $d['code'] }}][{{ md5($s) }}][]" multiple class="form-control input-sm hi-roles" style="width:100%;"
                                        data-placeholder="{{ __('hindicators.assign_pick') }}" aria-label="{{ __('hindicators.assign_roles') }}: {{ $nm($x, 'section') ?: $nm($d, 'name') }}">
                                    @foreach ($roles as $r)
                                        <option value="{{ $r->id }}" {{ in_array($r->id, $cur, true) ? 'selected' : '' }}>{{ $r->name }}</option>
                                    @endforeach
                                </select>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endcomponent
        @endforeach
        <div style="position:sticky;bottom:0;background:#fff;padding:10px 0;border-top:1px solid #eaecf0;z-index:5;">
            <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white" id="hi_assign_save">@lang('messages.save')</button>
            <span class="text-muted" style="margin-left:10px;font-size:12px;">@lang('hindicators.assign_note')</span>
        </div>
    </form>
</section>
@endsection

@section('javascript')
<script>
$(function () {
    function nameSearch(el) { $(el).next('.select2').find('.select2-search__field').attr('aria-label', $(el).attr('aria-label')); }
    $('.hi-roles').each(function () { $(this).select2({ width: '100%', placeholder: $(this).data('placeholder'), closeOnSelect: false }); nameSearch(this); })
        .on('change select2:close', function () { nameSearch(this); });
});
</script>
@endsection
