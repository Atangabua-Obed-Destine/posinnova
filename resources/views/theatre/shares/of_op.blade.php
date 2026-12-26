{{-- the shares of one operation, on its money page: $b --}}
@php
    $S = \App\Utils\StaffShares::class;
    $shares = $S::count($b->business_id, \App\StaffShare::where('theatre_booking_id', $b->id)->with(['person', 'booking', 'pays.expense'])->orderBy('id')->get());
    $tone = ['due' => '', 'wait' => 'mc-amber', 'paid' => 'mc-green', 'zero' => 'mc-mute'];
@endphp
@include('theatre.shares.style')
<div class="th-card" id="ss_op">
    <h3><i class="fas fa-user-md" aria-hidden="true"></i> @lang('opshare.of_op')</h3>
    @if ($shares->isEmpty())<p class="mc-mute">@lang('opshare.of_op_none')</p>@endif
    <div style="margin-top:6px">
    @foreach ($shares as $s)
        <div class="ss-line"><div class="m"><b><a href="{{ url('theatre/shares/' . $S::key($s)) }}?month={{ $s->done_at->format('Y-m') }}">{{ $S::who($s) }}</a></b><small>{{ __('opshare.role_' . $s->role) }} · {{ $S::how($s) }}</small></div>
            <div class="x"><b>{{ $S::money($s->amount) }}</b><br><span class="{{ $tone[$s->state] }}">{{ __('opshare.state_' . $s->state) }}</span></div></div>
    @endforeach
    </div>
    @if ($shares->sum('amount') > (float) ($b->charged_amount ?? $b->total_fee) + 0.004)<p class="mc-red" style="font-weight:600">@lang('opshare.of_op_over')</p>@endif
    <button type="button" class="btn btn-default" data-th-show="ss_add" style="margin-top:10px;min-height:42px"><i class="fas fa-plus" aria-hidden="true"></i> @lang('opshare.add')</button>
    <form class="th-form" id="ss_add" data-url="{{ url('theatre/' . $b->id . '/shares') }}" style="display:none;margin-top:12px" autocomplete="off">
        <p class="mc-mute" style="margin:0 0 10px">@lang('opshare.add_h')</p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <div class="form-group" data-f="role"><label for="sa_r">@lang('opshare.role')</label><select name="role" id="sa_r" class="form-control">@foreach ($S::ROLES as $x)<option value="{{ $x }}">{{ __('opshare.role_' . $x) }}</option>@endforeach</select><div class="err" role="alert"></div></div>
        <div class="form-group" data-f="who"><label for="sa_u">@lang('opshare.staff')</label>@include('theatre.partials.staff', ['name' => 'user_id', 'id' => 'sa_u', 'empty' => __('opshare.staff_no'), 'staff' => \App\Utils\WardCare::staffOptions($b->business_id)])
            <input type="text" name="name" id="sa_n" class="form-control" maxlength="150" placeholder="@lang('opshare.name')" aria-label="@lang('opshare.name')" style="margin-top:8px"><div class="err" role="alert"></div></div>
        <div class="form-group" data-f="amount"><label for="sa_a">@lang('opshare.amount')</label><input type="text" inputmode="decimal" name="amount" id="sa_a" class="form-control" maxlength="15"><div class="err" role="alert"></div></div>
        <div class="form-group"><label for="sa_w">@lang('opshare.why')</label><input type="text" name="why" id="sa_w" class="form-control" maxlength="250" placeholder="@lang('opshare.why_ph')"></div>
        <button type="submit" class="btn btn-success th-save" style="min-height:42px">@lang('messages.save')</button>
    </form>
</div>
