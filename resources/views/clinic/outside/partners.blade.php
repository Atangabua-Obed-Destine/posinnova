@extends('layouts.app')
@section('title', __('outside.partners_title'))

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('outside.partners_title')
        <small>@lang('outside.partners_sub')</small>
    </h1>
</section>
<section class="content" id="out_partners">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('outside.partner_add')])
        <form method="POST" action="{{ url('clinic/outside-tests/partners') }}" id="partner_new" class="row">
            @csrf
            <div class="col-sm-4 form-group"><label>@lang('outside.p_name') *</label>
                <input type="text" class="form-control" name="name" required minlength="2" maxlength="150" value="{{ old('name') }}"></div>
            <div class="col-sm-2 form-group"><label>@lang('outside.p_does') *</label>
                <select class="form-control" name="does">
                    @foreach(['both', 'lab', 'imaging'] as $d)<option value="{{ $d }}" @selected(old('does', 'both') === $d)>@lang('outside.does_'.$d)</option>@endforeach
                </select></div>
            <div class="col-sm-3 form-group"><label>@lang('outside.p_town')</label>
                <input type="text" class="form-control" name="town" maxlength="100" value="{{ old('town') }}"></div>
            <div class="col-sm-3 form-group"><label>@lang('outside.p_phone')</label>
                <input type="text" class="form-control" name="phone" maxlength="25" value="{{ old('phone') }}" placeholder="+237 6..."></div>
            <div class="col-sm-12"><button type="submit" class="btn btn-primary"><i class="fas fa-plus"></i> @lang('outside.partner_add')</button></div>
        </form>
    @endcomponent

    @component('components.widget', ['class' => 'box-solid'])
        @if($partners->isEmpty())
            <p class="text-muted text-center" style="padding:16px">@lang('outside.partners_none')</p>
        @else
            <div class="table-responsive">
            <table class="table" id="partner_table">
                <thead><tr><th>@lang('outside.p_name')</th><th>@lang('outside.p_does')</th><th>@lang('outside.p_town')</th><th>@lang('outside.p_phone')</th><th></th></tr></thead>
                <tbody>
                @foreach($partners as $p)
                    @php($f = 'pf_'.$p->id)
                    <tr class="{{ $p->is_active ? '' : 'text-muted' }}" data-partner="{{ $p->id }}">
                        <td><input type="text" class="form-control input-sm" form="{{ $f }}" name="name" required minlength="2" maxlength="150" value="{{ $p->name }}"></td>
                        <td><select class="form-control input-sm" form="{{ $f }}" name="does">@foreach(['both', 'lab', 'imaging'] as $d)<option value="{{ $d }}" @selected($p->does === $d)>@lang('outside.does_'.$d)</option>@endforeach</select></td>
                        <td><input type="text" class="form-control input-sm" form="{{ $f }}" name="town" maxlength="100" value="{{ $p->town }}"></td>
                        <td><input type="text" class="form-control input-sm" form="{{ $f }}" name="phone" maxlength="25" value="{{ $p->phone }}"></td>
                        <td style="white-space:nowrap">
                            <form method="POST" action="{{ url('clinic/outside-tests/partners/'.$p->id) }}" id="{{ $f }}" style="display:inline">@csrf
                                <button type="submit" class="btn btn-xs btn-primary">@lang('messages.save')</button></form>
                            <form method="POST" action="{{ url('clinic/outside-tests/partners/'.$p->id.'/toggle') }}" style="display:inline">@csrf
                                <button type="submit" class="btn btn-xs btn-default">{{ $p->is_active ? __('outside.partner_take_off') : __('outside.partner_put_back') }}</button></form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    @endcomponent
</section>
@endsection
