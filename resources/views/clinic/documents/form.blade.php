@extends('layouts.app')
@section('title', __('hdocs.t_' . $type))

@php
    $p = $ctx['contact'];
    $pd = $p ? \App\PatientDetail::where('contact_id', $p->id)->first() : null;
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('hdocs.t_' . $type) }}</h1>
    <p class="tw-text-gray-600 tw-mt-1">{{ $p->name }}@if($pd && $pd->file_number) · {{ __('hdocs.file_no') }} {{ $pd->file_number }}@endif</p>
</section>

<section class="content">
    <form method="POST" action="{{ action([\App\Http\Controllers\ClinicDocumentController::class, 'store']) }}" id="doc_form" data-record-confirm="default">
        @csrf
        <input type="hidden" name="type" value="{{ $type }}">
        @foreach($ids as $k => $v)
            @if($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
        @component('components.widget', ['class' => 'box-solid'])
            <div class="row">
                @foreach($spec as $key => $f)
                    @php
                        [$kind, $req] = $f;
                        // what was typed before a refused save wins over what was filled in from the source
                        $val = $values['f'][$key] ?? ($values[$key] ?? '');
                        $id = 'f_' . $key;
                        $label = __('hdocs.f_' . $key);
                        $wide = in_array($kind, ['textarea'], true) || in_array($key, ['cause_a', 'cause_b', 'cause_c', 'cause_other', 'ref_reason'], true);
                    @endphp
                    <div class="{{ $wide ? 'col-sm-12' : 'col-sm-6' }}">
                        @if($kind === 'check')
                            <div class="form-group">
                                <label class="doc-check"><input type="checkbox" name="f[{{ $key }}]" id="{{ $id }}" value="1" @if(! empty($val)) checked @endif> <span>{{ $label }}</span></label>
                            </div>
                        @else
                            <div class="form-group">
                                <label for="{{ $id }}">{{ $label }}@if($req) <span class="text-danger">*</span>@endif</label>
                                @if($kind === 'textarea')
                                    <textarea name="f[{{ $key }}]" id="{{ $id }}" class="form-control pi-points" rows="3" @if($req) required @endif data-confirm-label="{{ $label }}">{{ $val }}</textarea>
                                @elseif($kind === 'select')
                                    <select name="f[{{ $key }}]" id="{{ $id }}" class="form-control" @if($req) required @endif data-confirm-label="{{ $label }}">
                                        @unless($req)<option value="">—</option>@endunless
                                        @foreach($f[2] as $o)<option value="{{ $o }}" @if((string) $val === (string) $o) selected @endif>{{ __($f[3] . $o) }}</option>@endforeach
                                    </select>
                                @elseif($kind === 'date')
                                    <input type="date" name="f[{{ $key }}]" id="{{ $id }}" class="form-control" value="{{ $val }}" @if($req) required @endif data-confirm-label="{{ $label }}">
                                @elseif($kind === 'datetime')
                                    <input type="datetime-local" name="f[{{ $key }}]" id="{{ $id }}" class="form-control" value="{{ $val ? str_replace(' ', 'T', $val) : '' }}" @if($req) required @endif data-confirm-label="{{ $label }}">
                                @elseif($kind === 'number')
                                    <input type="number" step="any" min="0" name="f[{{ $key }}]" id="{{ $id }}" class="form-control" value="{{ $val }}" @if($req) required @endif data-confirm-label="{{ $label }}">
                                @else
                                    <input type="text" name="f[{{ $key }}]" id="{{ $id }}" class="form-control" maxlength="250" value="{{ $val }}" @if($req) required @endif data-confirm-label="{{ $label }}">
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
            @if($type === 'birth_declaration')<p class="help-block">@lang('hdocs.birth_note')</p>@endif
            @if($type === 'death_certificate')<p class="help-block">@lang('hdocs.death_note')</p>@endif
        @endcomponent
        <div class="text-center" style="margin-bottom:24px">
            <button type="submit" class="tw-dw-btn tw-bg-green-600 tw-text-white tw-border-none tw-font-bold" style="min-height:48px">@lang('hdocs.issue')</button>
            <a href="javascript:history.back()" class="tw-dw-btn tw-dw-btn-outline">@lang('messages.cancel')</a>
        </div>
    </form>
</section>
<style>.doc-check { display: flex; align-items: center; gap: 8px; font-weight: 700; margin: 0; min-height: 40px; } .doc-check input { width: 20px; height: 20px; margin: 0; }</style>
@include('clinic.partials.points_js')
@endsection
