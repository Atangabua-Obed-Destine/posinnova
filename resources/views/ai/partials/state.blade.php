{{-- $state: ready | refused | waiting | common | common_none | off --}}
<span class="sp-chip {{ ['ready' => '', 'common' => 'grey', 'common_none' => 'warn', 'off' => 'grey', 'waiting' => 'warn', 'refused' => 'bad'][$state] ?? 'grey' }}">@lang('ai.st_'.$state)</span>
