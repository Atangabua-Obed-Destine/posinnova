@extends('layouts.app')
@section('title', $access['schedule_all'] ? __('clinic.appt_doctor_hours') : __('clinic.appt_my_hours'))

@php $A = \App\Http\Controllers\ClinicAppointmentController::class; @endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $access['schedule_all'] ? __('clinic.appt_doctor_hours') : __('clinic.appt_my_hours') }}
        <small class="tw-text-gray-600">@lang('clinic.appt_hours_sub')</small>
    </h1>
</section>

<section class="content">
    @include('clinic.appointments.partials.nav', ['active' => 'hours'])

    @if (empty($doctors))
        <div class="callout callout-info"><p>@lang('clinic.appt_no_doctors')</p></div>
    @endif

    {{-- a new day off on which patients are already booked: who, so they can be moved --}}
    @if (session('dayoff_clash'))
        @php $clash = session('dayoff_clash'); @endphp
        <div class="callout callout-warning" id="dayoff_clash">
            <p style="margin-bottom:6px;"><strong><i class="fas fa-exclamation-triangle"></i> {{ trans_choice('clinic.appt_clash_title', count($clash['rows']), ['n' => count($clash['rows'])]) }}</strong></p>
            <ul style="margin:0 0 8px; padding-left:18px;">
                @foreach ($clash['rows'] as $c)
                    <li>{{ @format_date($c['date']) }} {{ $c['start'] }} · {{ $c['patient'] }}{{ $c['mobile'] ? ' · '.$c['mobile'] : '' }}
                        @if ($c['status'] == 'requested') <span class="label label-warning">@lang('clinic.appt_status_requested')</span>@endif
                        · <a href="{{ action([$A, 'index'], ['date' => $c['date'], 'doctor_id' => $clash['doctor_id']]) }}">@lang('clinic.appt_open_day')</a></li>
                @endforeach
            </ul>
            <a href="{{ action([$A, 'upcoming'], ['doctor_id' => $clash['doctor_id'], 'days' => 30]) }}" class="btn btn-sm" style="background:#fff; color:#92400e !important; text-decoration:none; font-weight:600;"><i class="fas fa-list-ul"></i> @lang('clinic.appt_move_them')</a>
        </div>
    @endif

    <div class="row">
        @foreach ($doctors as $id => $name)
            @php $blocks = $hours[$id] ?? collect(); $offs = $days_off[$id] ?? collect(); @endphp
            <div class="col-md-6">
                @component('components.widget', ['class' => 'box-primary', 'title' => $name])
                    @if ($blocks->isEmpty())
                        <p class="text-muted">@lang('clinic.appt_doctor_no_hours')</p>
                    @else
                        <table class="table table-condensed">
                            <thead><tr><th>@lang('clinic.appt_day')</th><th>@lang('clinic.appt_hours')</th><th>@lang('clinic.appt_slot_length')</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($blocks as $b)
                                    <tr>
                                        <td>{{ $b->isVisit() ? \App\Utils\VisitingDays::words($b) : __('clinic.weekday_' . $b->weekday) }}</td>
                                        <td>{{ substr($b->start_time, 0, 5) }} – {{ substr($b->end_time, 0, 5) }}</td>
                                        <td>{{ __('clinic.appt_minutes', ['n' => $b->slot_minutes]) }}</td>
                                        <td class="text-right">
                                            <form method="POST" action="{{ action([$A, 'deleteHours'], [$b->id]) }}" style="display:inline;">@csrf
                                                <button class="btn btn-xs btn-link text-danger" title="{{ __('messages.delete') }}"><i class="fas fa-trash-alt"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if ($blocks->contains(fn ($b) => $b->isVisit()) && ($next = \App\Utils\VisitingDays::visits(session('user.business_id'), $id, 4)))
                            <p class="vd-next"><b>@lang('visiting.next_days')</b> {{ collect($next)->map(fn ($d) => \App\Utils\VisitingDays::dayWords($d))->implode(' · ') }}</p>
                        @endif
                    @endif

                    <form method="POST" action="{{ action([$A, 'storeHours']) }}" style="background:#f8fafc; border-radius:8px; padding:10px; margin-bottom:12px;">
                        @csrf
                        <input type="hidden" name="user_id" value="{{ $id }}">
                        <div style="margin-bottom:6px;"><strong>@lang('clinic.appt_add_hours')</strong></div>
                        @include('clinic.appointments.partials.repeats', ['id' => $id])
                        <div class="vd-days" style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:8px;">
                            @foreach (range(1, 7) as $d)
                                <label style="font-weight:normal; margin:0;"><input type="checkbox" name="weekdays[]" value="{{ $d }}" {{ ((int) old('user_id') === (int) $id ? in_array($d, (array) old('weekdays', [])) : $d <= 5) ? 'checked' : '' }}> {{ __('clinic.weekday_short_' . $d) }}</label>
                            @endforeach
                        </div>
                        <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end;">
                            <div><label for="hs_start_{{ $id }}" style="font-weight:normal; font-size:12px;">@lang('clinic.appt_from')</label><input type="time" name="start_time" id="hs_start_{{ $id }}" value="{{ (int) old('user_id') === (int) $id ? old('start_time', '08:00') : '08:00' }}" class="form-control input-sm" required></div>
                            <div><label for="hs_end_{{ $id }}" style="font-weight:normal; font-size:12px;">@lang('clinic.appt_to')</label><input type="time" name="end_time" id="hs_end_{{ $id }}" value="{{ (int) old('user_id') === (int) $id ? old('end_time', '12:00') : '12:00' }}" class="form-control input-sm" required></div>
                            <div><label for="hs_slot_{{ $id }}" style="font-weight:normal; font-size:12px;">@lang('clinic.appt_slot_length')</label>
                                <select name="slot_minutes" id="hs_slot_{{ $id }}" class="form-control input-sm">
                                    @foreach ([10, 15, 20, 30, 45, 60] as $m)
                                        <option value="{{ $m }}" {{ $m == 20 ? 'selected' : '' }}>{{ __('clinic.appt_minutes', ['n' => $m]) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-plus"></i> @lang('messages.add')</button>
                        </div>
                    </form>

                    <form method="POST" action="{{ action([$A, 'storeDoctorCap'], [$id]) }}" style="display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end; margin-bottom:12px;">
                        @csrf
                        <div style="flex:1; min-width:160px;">
                            <label for="cap_{{ $id }}" style="font-weight:normal; font-size:12px;"><i class="fas fa-user-clock"></i> @lang('clinic.appt_cap_label')</label>
                            <input type="number" name="max_per_day" id="cap_{{ $id }}" min="0" max="100" class="form-control input-sm"
                                value="{{ $caps[$id] ?? '' }}" placeholder="{{ $default_cap > 0 ? $default_cap : '∞' }}">
                        </div>
                        <button type="submit" class="btn btn-sm btn-default"><i class="fas fa-save"></i> @lang('messages.save')</button>
                        <div style="flex-basis:100%; margin:0;"><small class="text-muted">@lang('clinic.appt_cap_hint')</small></div>
                    </form>

                    <div><strong><i class="fas fa-umbrella-beach"></i> @lang('clinic.appt_days_off')</strong></div>
                    @if ($offs->isEmpty())
                        <p class="text-muted" style="margin:4px 0 8px;">@lang('clinic.appt_no_days_off')</p>
                    @else
                        <ul style="padding-left:18px; margin:4px 0 8px;">
                            @foreach ($offs as $o)
                                <li>{{ @format_date($o->date) }}{{ $o->reason ? ' · '.$o->reason : '' }}
                                    <form method="POST" action="{{ action([$A, 'deleteDayOff'], [$o->id]) }}" style="display:inline;">@csrf
                                        <button class="btn btn-xs btn-link text-danger" title="{{ __('messages.delete') }}"><i class="fas fa-trash-alt"></i></button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <form method="POST" action="{{ action([$A, 'storeDayOff']) }}" style="display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end;">
                        @csrf
                        <input type="hidden" name="user_id" value="{{ $id }}">
                        <div><label for="off_from_{{ $id }}" style="font-weight:normal; font-size:12px;">@lang('clinic.appt_from')</label><input type="date" name="date" id="off_from_{{ $id }}" class="form-control input-sm" min="{{ \Carbon::today()->toDateString() }}" required></div>
                        <div><label for="off_to_{{ $id }}" style="font-weight:normal; font-size:12px;">@lang('clinic.appt_to_optional')</label><input type="date" name="date_to" id="off_to_{{ $id }}" class="form-control input-sm" min="{{ \Carbon::today()->toDateString() }}"></div>
                        <div style="flex:1; min-width:120px;"><label for="off_reason_{{ $id }}" style="font-weight:normal; font-size:12px;">@lang('clinic.appt_reason')</label><input type="text" name="reason" id="off_reason_{{ $id }}" class="form-control input-sm" maxlength="191"></div>
                        <button type="submit" class="btn btn-sm btn-default"><i class="fas fa-plus"></i> @lang('clinic.appt_add_day_off')</button>
                    </form>
                @endcomponent
            </div>
            @if ($loop->iteration % 2 == 0)<div class="clearfix"></div>@endif
        @endforeach
    </div>
    @include('clinic.appointments.partials.repeats_js')
    <p class="help-block"><i class="fas fa-info-circle"></i> @lang('clinic.appt_hours_help')</p>
</section>
@endsection
