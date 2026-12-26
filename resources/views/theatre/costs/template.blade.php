@extends('layouts.app')
@section('title', __('opcost.kit_of', ['op' => $p->name]))

@section('content')
@include('theatre.partials.style')
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('opcost.kit_of', ['op' => $p->name]) }}</h1></section>
<section class="content th-page" style="max-width:820px" id="oc_template">
    <div class="th-bar"><a href="{{ url('theatre/money') }}#kits" class="btn btn-default"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('opcost.back_list')</a></div>
    @if ($from->isNotEmpty())
        <form class="th-form th-card" id="oc_copy" data-url="{{ url('theatre-procedures/' . $p->id . '/kit/copy') }}" autocomplete="off">
            <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <label for="oc_from">@lang('opcost.copy_from')</label>
            <div style="display:flex;gap:8px;flex-wrap:wrap"><select name="from" id="oc_from" class="form-control" style="flex:1 1 240px"><option value=""></option>@foreach ($from as $f)<option value="{{ $f->id }}">{{ $f->name }}</option>@endforeach</select>
                <button type="submit" class="btn btn-default th-save" style="min-height:42px">@lang('opcost.copy')</button></div>
        </form>
    @endif
    <form class="th-form th-card" id="oc_kit_form" data-url="{{ url('theatre-procedures/' . $p->id . '/kit') }}" autocomplete="off">
        <p class="mc-mute" style="margin:0 0 12px">@lang('opcost.kit_h') @lang('opcost.kits_h')</p>
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        @include('theatre.costs.editor', ['rows' => $lines->map(fn ($l) => ['v' => $l->variation_id, 'name' => $l->name, 'qty' => \App\Utils\WardStock::qty($l->qty), 'price' => $l->variation_id || ! $l->price ? '' : (new \App\Utils\Util())->num_f($l->price), 'words' => $l->variation_id ? \App\Utils\TheatreCosts::money(optional($l->variation)->sell_price_inc_tax) : ''])->all()])
        <button type="submit" class="btn btn-success btn-lg th-save" style="margin-top:14px">@lang('messages.save')</button>
    </form>
</section>
@include('theatre.partials.js')
@endsection
