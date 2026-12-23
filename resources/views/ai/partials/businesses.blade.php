{{-- PosInnova, superadmin: every business and its AI key. $rows (paginated), $show, $find, $n_waiting --}}
@php $C = \App\Http\Controllers\AiAssistantController::class; @endphp
<div class="sp-card" id="ai_businesses">
    <h2>@lang('ai.l_t')</h2>
    <p class="sp-muted" style="margin-bottom:10px;">@lang('ai.l_s')</p>
    <form method="GET" action="{{ action([$C, 'settings']) }}" class="sp-row" style="margin-bottom:12px;max-width:460px;">
        <input type="hidden" name="show" value="{{ $show }}">
        <input type="search" name="q" class="form-control" value="{{ $find }}" placeholder="@lang('ai.l_find')" aria-label="@lang('ai.l_find')"><button type="submit" class="sp-btn alt"><i class="fas fa-search" aria-hidden="true"></i><span class="sr-only">@lang('ai.l_find')</span></button>
    </form>
    <div style="overflow-x:auto;"><div class="sp-tabs">
        @foreach ($C::TABS as $t)<a href="{{ action([$C, 'settings'], ['show' => $t] + ($find !== '' ? ['q' => $find] : [])) }}" style="text-decoration:none;"><button type="button" tabindex="-1" class="{{ $show === $t ? 'on' : '' }}">@lang('ai.tab_'.$t){{ $t === 'waiting' && $n_waiting ? ' ('.$n_waiting.')' : '' }}</button></a>@endforeach
    </div></div>
    @if ($rows->isEmpty())
        <p class="sp-muted">@lang($show === 'waiting' ? 'ai.l_none_waiting' : 'ai.l_none')</p>
    @else
        <table class="sp-table" id="ai_rows">
            <thead><tr><th>@lang('ai.c_business')</th><th>@lang('ai.c_level')</th><th>@lang('ai.c_state')</th><th>@lang('ai.c_used')</th><th></th></tr></thead>
            <tbody>
            @foreach ($rows as $b)
                <tr>
                    <td data-l="@lang('ai.c_business')"><a href="{{ action([$C, 'business'], [$b->id]) }}"><b>{{ $b->name }}</b></a></td>
                    <td data-l="@lang('ai.c_level')">{{ $b->plan_level === 'lite' ? 'Lite' : 'Plus' }}</td>
                    <td data-l="@lang('ai.c_state')">@include('ai.partials.state', ['state' => $b->state])</td>
                    <td data-l="@lang('ai.c_used')">{{ (int) $b->used }}</td>
                    <td><a href="{{ action([$C, 'business'], [$b->id]) }}"><b>@lang($b->state === 'waiting' ? 'ai.l_give' : 'ai.l_change')</b></a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $rows->links() }}
    @endif
</div>
