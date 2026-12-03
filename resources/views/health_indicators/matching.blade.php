@extends('layouts.app')
@section('title', __('hindicators.matching_title'))

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('hindicators.matching_title')</h1>
</section>

<section class="content" id="hi_matching">
    <p style="max-width:70em;">@lang('hindicators.matching_intro')</p>
    <p><a href="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'index']) }}"><i class="fas fa-arrow-left"></i> @lang('hindicators.title')</a></p>

    <form method="POST" action="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'saveMatching']) }}" id="hi_matching_form">
        @csrf
        @method('PUT')
        <div class="row">
            <div class="col-md-7">
                @component('components.widget', ['class' => 'box-primary', 'title' => __('hindicators.tests')])
                    @if ($tests->isEmpty())
                        <p class="text-muted">@lang('hindicators.no_tests')</p>
                    @else
                        <table class="table table-condensed" id="hi_tests">
                            <thead><tr><th>@lang('hindicators.test')</th><th style="width:16em;">@lang('hindicators.counts_as')</th></tr></thead>
                            <tbody>
                            @foreach ($tests as $t)
                                @php
                                    $saved = $map['lab_test'][$t->id] ?? null;
                                    $cur = $saved ?? (isset($map['lab_test']) ? null : ($suggest['lab_test'][$t->id] ?? null));
                                @endphp
                                <tr>
                                    <td>{{ $t->name }} @if ($t->code)<span class="text-muted">({{ $t->code }})</span>@endif
                                        @if ($t->category)<div class="text-muted" style="font-size:11px;">{{ $t->category }}</div>@endif</td>
                                    <td>
                                        <select name="lab_test[{{ $t->id }}]" class="form-control input-sm" data-test="{{ $t->id }}" aria-label="{{ __('hindicators.counts_as') }}: {{ $t->name }}">
                                            <option value="">@lang('hindicators.not_counted')</option>
                                            @foreach ($testTags as $tag)
                                                <option value="{{ $tag }}" {{ $cur === $tag ? 'selected' : '' }}>{{ \Illuminate\Support\Facades\Lang::has('hindicators.tag_'.$tag) ? __('hindicators.tag_'.$tag) : $tag }}</option>
                                            @endforeach
                                        </select>
                                        @if (! $saved && $cur)<span class="label label-warning" style="font-size:10px;">@lang('hindicators.guessed')</span>@endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endif
                @endcomponent
            </div>
            <div class="col-md-5">
                @component('components.widget', ['class' => 'box-primary', 'title' => __('hindicators.roles')])
                    <table class="table table-condensed" id="hi_roles">
                        <thead><tr><th>@lang('hindicators.role')</th><th style="width:12em;">@lang('hindicators.counts_as')</th></tr></thead>
                        <tbody>
                        @foreach ($roles as $r)
                            @php
                                $saved = $map['staff_role'][$r->id] ?? null;
                                $cur = $saved ?? ($suggest['staff_role'][$r->id] ?? null);
                            @endphp
                            <tr>
                                <td>{{ preg_replace('/#\d+$/', '', $r->name) }}</td>
                                <td>
                                    <select name="staff_role[{{ $r->id }}]" class="form-control input-sm" data-role="{{ $r->id }}" aria-label="{{ __('hindicators.counts_as') }}: {{ preg_replace('/#\d+$/', '', $r->name) }}">
                                        @foreach ($staffTags as $tag)
                                            <option value="{{ $tag }}" {{ $cur === $tag ? 'selected' : '' }}>{{ \Illuminate\Support\Facades\Lang::has('hindicators.cat_'.$tag) ? __('hindicators.cat_'.$tag) : $tag }}</option>
                                        @endforeach
                                    </select>
                                    @if (! $saved && $cur)<span class="label label-warning" style="font-size:10px;">@lang('hindicators.guessed')</span>@endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endcomponent
            </div>
        </div>
        <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white" id="hi_matching_save">@lang('messages.save')</button>
    </form>
</section>
@endsection
