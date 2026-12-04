@extends('layouts.app')
@section('title', __('hindicators.matching_title'))

@php
    $fr = app()->getLocale() === 'fr';
    // a tag's title: its own text, else the start of the first report line that uses it ("Amoxicillin 500 mg tablet: …")
    $tagTitle = function (string $tag, array $lines = []) {
        if (\Illuminate\Support\Facades\Lang::has('hindicators.tag_'.$tag)) {
            return __('hindicators.tag_'.$tag);
        }
        if (\Illuminate\Support\Facades\Lang::has('hindicators.cat_'.$tag)) {
            return __('hindicators.cat_'.$tag);
        }
        if ($lines) {
            return trim(preg_split('/\s:\s|:\s/u', $lines[0])[0]);
        }

        return $tag;
    };
    $usedFor = fn (array $lines) => __('hindicators.m_used_for', ['lines' => implode(' · ', array_slice($lines, 0, 3)).(count($lines) > 3 ? ' …' : '')]);
    $showTests = $uses['lab_test'] || $uses['lab_discipline'] || (! $productTags && ! $accountTags && ! $uses['procedure']);
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('hindicators.matching_title')</h1>
</section>

<section class="content" id="hi_matching">
    <p style="max-width:70em;">@lang('hindicators.matching_intro') @lang('hindicators.m_intro2')</p>
    <p><a href="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'index']) }}"><i class="fas fa-arrow-left"></i> @lang('hindicators.title')</a></p>

    <form method="POST" action="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'saveMatching']) }}" id="hi_matching_form">
        @csrf
        @method('PUT')

        @if ($showTests)
            <input type="hidden" name="lab_test_sent" value="1">
            @component('components.widget', ['class' => 'box-primary', 'title' => __('hindicators.tests')])
                @if ($tests->isEmpty())
                    <p class="text-muted">@lang('hindicators.no_tests')</p>
                @else
                    <p class="text-muted" style="font-size:12px;">@lang('hindicators.m_tests_help')</p>
                    <table class="table table-condensed" id="hi_tests">
                        <thead><tr><th>@lang('hindicators.test')</th><th style="width:22em;">@lang('hindicators.counts_as')</th>
                            @if ($disciplineTags)<th style="width:12em;">@lang('hindicators.m_discipline')</th>@endif</tr></thead>
                        <tbody>
                        @foreach ($tests as $t)
                            @php
                                $saved = $map['lab_test'][$t->id] ?? null;
                                $cur = $saved ?? (isset($map['lab_test']) ? [] : ($suggest['lab_test'][$t->id] ?? []));
                                $dSaved = ($map['lab_discipline'][$t->id] ?? [null])[0];
                                $dCur = $dSaved ?? (isset($map['lab_discipline']) ? null : ($suggest['lab_discipline'][$t->id] ?? null));
                            @endphp
                            <tr>
                                <td>{{ $t->name }} @if ($t->code)<span class="text-muted">({{ $t->code }})</span>@endif
                                    @if ($t->category)<div class="text-muted" style="font-size:11px;">{{ $t->category }}</div>@endif</td>
                                <td>
                                    <select name="lab_test[{{ $t->id }}][]" multiple class="form-control input-sm hi-multi" data-test="{{ $t->id }}" style="width:100%;"
                                            data-placeholder="{{ __('hindicators.not_counted') }}" aria-label="{{ __('hindicators.counts_as') }}: {{ $t->name }}">
                                        @foreach ($testTags as $tag)
                                            <option value="{{ $tag }}" {{ in_array($tag, $cur, true) ? 'selected' : '' }}>{{ $tagTitle($tag, $uses['lab_test'][$tag] ?? []) }}</option>
                                        @endforeach
                                    </select>
                                    @if (! $saved && $cur)<span class="label label-warning hi-guess" style="font-size:10px;">@lang('hindicators.guessed')</span>@endif
                                </td>
                                @if ($disciplineTags)
                                    <td>
                                        <select name="lab_discipline[{{ $t->id }}]" class="form-control input-sm" aria-label="{{ __('hindicators.m_discipline') }}: {{ $t->name }}">
                                            <option value="">—</option>
                                            @foreach ($disciplineTags as $tag)
                                                <option value="{{ $tag }}" {{ $dCur === $tag ? 'selected' : '' }}>{{ $tagTitle($tag, $uses['lab_discipline'][$tag] ?? []) }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            @endcomponent
        @endif

        @if ($productTags)
            <input type="hidden" name="product_sent" value="1">
            @component('components.widget', ['class' => 'box-primary', 'title' => __('hindicators.m_products')])
                <p class="text-muted" style="font-size:12px;">@lang('hindicators.m_products_help')</p>
                <table class="table table-condensed" id="hi_products">
                    <tbody>
                    @foreach ($productTags as $tag => $pt)
                        <tr data-tag="{{ $tag }}">
                            <td style="width:40%;">
                                <strong>{{ $tagTitle($tag, $pt['lines']) }}</strong>
                                <div class="text-muted" style="font-size:11px;">{{ $usedFor($pt['lines']) }}</div>
                            </td>
                            <td>
                                <select name="product[{{ $tag }}][]" multiple class="form-control input-sm hi-products" style="width:100%;"
                                        data-placeholder="{{ __('hindicators.m_pick') }}" aria-label="{{ $tagTitle($tag, $pt['lines']) }}">
                                    @foreach ($pt['items'] as $p)
                                        <option value="{{ $p->id }}" selected>{{ $p->name }}</option>
                                    @endforeach
                                </select>
                                @if ($pt['guessed'])<span class="label label-warning hi-guess" style="font-size:10px;">@lang('hindicators.guessed')</span>@endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endcomponent
        @endif

        @if ($accountTags)
            <input type="hidden" name="account_sent" value="1">
            @component('components.widget', ['class' => 'box-primary', 'title' => __('hindicators.m_accounts')])
                <p class="text-muted" style="font-size:12px;">@lang('hindicators.m_accounts_help')</p>
                <table class="table table-condensed" id="hi_accounts">
                    <tbody>
                    @foreach ($accountTags as $tag => $at)
                        <tr data-tag="{{ $tag }}">
                            <td style="width:40%;"><strong>{{ $tagTitle($tag, $at['lines']) }}</strong></td>
                            <td>
                                <select name="account[{{ $tag }}][]" multiple class="form-control input-sm hi-multi" style="width:100%;"
                                        data-placeholder="{{ __('hindicators.m_pick') }}" aria-label="{{ $tagTitle($tag, $at['lines']) }}">
                                    @foreach ($accounts->where('class_number', str_starts_with($tag, 'rec.') ? 7 : 6) as $a)
                                        <option value="{{ $a->id }}" {{ in_array((int) $a->id, $at['ids'], true) ? 'selected' : '' }}>{{ $a->account_code }} · {{ $fr && $a->account_name_fr ? $a->account_name_fr : $a->account_name }}</option>
                                    @endforeach
                                </select>
                                @if ($at['guessed'])<span class="label label-warning hi-guess" style="font-size:10px;">@lang('hindicators.guessed')</span>@endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endcomponent
        @endif

        <div class="row">
            @if ($uses['procedure'] && $procedures->isNotEmpty())
                <input type="hidden" name="procedure_sent" value="1">
                <div class="col-md-6">
                    @component('components.widget', ['class' => 'box-primary', 'title' => __('hindicators.m_procedures')])
                        <p class="text-muted" style="font-size:12px;">@lang('hindicators.m_procedures_help')</p>
                        <table class="table table-condensed" id="hi_procedures">
                            <tbody>
                            @foreach ($procedures as $pr)
                                @php $minor = in_array('minor', $map['procedure'][$pr->id] ?? [], true); @endphp
                                <tr>
                                    <td>{{ $pr->name }}</td>
                                    <td style="width:10em;">
                                        <select name="procedure[{{ $pr->id }}]" class="form-control input-sm" aria-label="{{ __('hindicators.m_procedures') }}: {{ $pr->name }}">
                                            <option value="major">@lang('hindicators.m_major')</option>
                                            <option value="minor" {{ $minor ? 'selected' : '' }}>@lang('hindicators.m_minor')</option>
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endcomponent
                </div>
            @endif
            @if ($uses['staff_role'] || ! ($productTags || $accountTags || $uses['lab_test']))
                <input type="hidden" name="staff_role_sent" value="1">
                <div class="col-md-6">
                    @component('components.widget', ['class' => 'box-primary', 'title' => __('hindicators.roles')])
                        <table class="table table-condensed" id="hi_roles">
                            <thead><tr><th>@lang('hindicators.role')</th><th style="width:14em;">@lang('hindicators.counts_as')</th></tr></thead>
                            <tbody>
                            @foreach ($roles as $r)
                                @php
                                    $saved = ($map['staff_role'][$r->id] ?? [null])[0];
                                    $cur = $saved ?? ($suggest['staff_role'][$r->id] ?? null);
                                @endphp
                                <tr>
                                    <td>{{ preg_replace('/#\d+$/', '', $r->name) }}</td>
                                    <td>
                                        <select name="staff_role[{{ $r->id }}]" class="form-control input-sm" data-role="{{ $r->id }}" aria-label="{{ __('hindicators.counts_as') }}: {{ preg_replace('/#\d+$/', '', $r->name) }}">
                                            @foreach ($staffTags as $tag)
                                                <option value="{{ $tag }}" {{ $cur === $tag ? 'selected' : '' }}>{{ $tagTitle($tag, $uses['staff_role'][$tag] ?? []) }}</option>
                                            @endforeach
                                        </select>
                                        @if (! $saved && $cur)<span class="label label-warning hi-guess" style="font-size:10px;">@lang('hindicators.guessed')</span>@endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endcomponent
                </div>
            @endif
        </div>
        <div style="position:sticky;bottom:0;background:#fff;padding:10px 0;border-top:1px solid #eaecf0;z-index:5;">
            <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white" id="hi_matching_save">@lang('messages.save')</button>
            <span class="text-warning" id="hi_guess_count" style="margin-left:10px;font-size:12px;"></span>
        </div>
    </form>
</section>
@endsection

@section('javascript')
<script>
$(function () {
    $('.hi-multi').each(function () { $(this).select2({ width: '100%', placeholder: $(this).data('placeholder'), closeOnSelect: false }); });
    $('.hi-products').each(function () {
        $(this).select2({
            width: '100%', placeholder: $(this).data('placeholder'), minimumInputLength: 2,
            ajax: { url: '{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'matchingProducts']) }}', dataType: 'json', delay: 250,
                data: function (p) { return { q: p.term }; }, processResults: function (d) { return d; } }
        });
    });
    // the search box select2 adds inside each picker is named after the picker (screen readers)
    function nameSearch(el) { $(el).next('.select2').find('.select2-search__field').attr('aria-label', $(el).attr('aria-label')); }
    $('.hi-multi, .hi-products').each(function () { nameSearch(this); }).on('change select2:close', function () { nameSearch(this); });
    var n = $('.hi-guess').length;
    if (n) { $('#hi_guess_count').text(@json(__('hindicators.m_guessed_n', ['n' => '__N__'])).replace('__N__', n)); }
});
</script>
@endsection
