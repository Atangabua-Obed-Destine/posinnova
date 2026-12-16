{{-- PosInnova: the figures at the top of the activity log, each one a filter, then one line per person --}}
@php
    $n = fn ($v) => number_format((float) $v, 0, '.', ',');
    $cards = [
        ['attention', $s['attention'], $s['attention'] > 0 ? trans_choice('audit.r_left', (int) $s['todo'], ['n' => $n($s['todo'])]) : __('audit.c_attention_sub'), $s['todo'] > 0],
        ['deleted', $s['deleted'], $s['deleted_value'] > 0 ? __('audit.c_deleted_sub', ['v' => $reader->money($s['deleted_value'], true)]) : '', true],
        ['changed', $s['changed'], $s['lowered'] > 0 ? __('audit.c_changed_sub', ['v' => $reader->money($s['lowered'], true)]) : '', $s['lowered'] > 0],
        ['payments', $s['payments'], '', $s['payments'] > 0],
        ['prices', $s['prices'], '', false],
        ['people', $s['people'], '', false],
        ['cash', $s['cash'], '', false],
        ['signins', $s['logins'], __('audit.c_signins_sub', ['n' => $n($s['failed'])]), false],
        ['all', $s['n'], __('audit.c_all_sub', ['n' => $n($s['routine'])]), false],
    ];
@endphp
@if ($s['follow'] > 0)
    <div class="alert alert-warning al-follow">{{ trans_choice('audit.r_follow_n', (int) $s['follow'], ['n' => $n($s['follow'])]) }} <button type="button" class="btn btn-default btn-xs" id="al_show_follow">{{ __('audit.r_show') }}</button></div>
@endif
<div class="al-cards">
    @foreach ($cards as [$key, $value, $sub, $red])
        <button type="button" class="al-card {{ $red && $value > 0 ? 'red' : '' }}" data-focus="{{ $key }}" aria-pressed="false">
            <b>{{ $n($value) }}</b>
            <span>{{ __('audit.c_' . $key) }}</span>
            @if ($sub !== '')<small>{{ $sub }}</small>@endif
        </button>
    @endforeach
</div>
@if (count($people) > 1)
    <div class="box box-primary">
        <div class="box-header with-border">
            <h3 class="box-title">{{ __('audit.by_person') }}</h3>
            <div class="al-muted">{{ __('audit.by_person_hint') }}</div>
        </div>
        <div class="box-body table-responsive" style="max-height: 330px; overflow: auto;">
            <table class="table table-condensed al-people" id="al_people">
                <thead>
                    <tr>
                        <th>{{ __('audit.person') }}</th>
                        <th class="al-num">{{ __('audit.p_attention') }}</th>
                        <th class="al-num">{{ __('audit.p_deleted') }}</th>
                        <th class="al-num">{{ __('audit.p_deleted_value') }}</th>
                        <th class="al-num">{{ __('audit.p_changed') }}</th>
                        <th class="al-num">{{ __('audit.p_lowered') }}</th>
                        <th class="al-num">{{ __('audit.p_actions') }}</th>
                        <th>{{ __('audit.p_last') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($people as $p)
                        <tr>
                            <td>@if ($p->uid)<button type="button" class="btn btn-link al-person" style="padding:0;text-align:left;white-space:normal;" data-user="{{ $p->uid }}">{{ $p->name }}</button>@else{{ $p->name }}@endif</td>
                            <td class="al-num">{{ $n($p->attention) }}</td>
                            <td class="al-num">{{ $n($p->deleted) }}</td>
                            <td class="al-num">{{ $p->deleted_value > 0 ? $reader->money($p->deleted_value) : '' }}</td>
                            <td class="al-num">{{ $n($p->changed) }}</td>
                            <td class="al-num">{{ $p->lowered > 0 ? $reader->money($p->lowered) : '' }}</td>
                            <td class="al-num">{{ $n($p->n) }}</td>
                            <td>{{ $reader->date($p->last_at) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
