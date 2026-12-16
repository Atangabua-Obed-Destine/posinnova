{{-- PosInnova: what happened, in the activity log's list: the action, what changed (before → after), what to note. $l: AuditReader::line; $max: changes shown --}}
@php $max = $max ?? 6; @endphp
<div class="al-title">{{ $l['title'] }}</div>
@if ($l['changes'])
    <ul class="al-list">
        @foreach (array_slice($l['changes'], 0, $max) as $c)
            <li>
                @if ($c['op'] === 'changed')
                    <span class="al-label">{{ $c['label'] }}:</span>
                    @if (! empty($c['secret'])){{ $c['to'] }}@else<span class="al-was">{{ $c['from'] ?? '—' }}</span> → <strong>{{ $c['to'] ?? '—' }}</strong>@endif
                @else
                    <span class="al-op al-op-{{ $c['op'] }}">{{ __('audit.op_' . $c['op']) }}</span> {{ $c['label'] }}{{ ($c['to'] ?? $c['from'] ?? '') !== '' ? ': ' . ($c['to'] ?? $c['from']) : '' }}
                @endif
            </li>
        @endforeach
        @if (count($l['changes']) > $max)<li class="al-muted">{{ __('audit.more', ['n' => count($l['changes']) - $max]) }}</li>@endif
    </ul>
@endif
@if ($l['note'] !== '')<div class="al-muted">{{ $l['note'] }}</div>@endif
@foreach ($l['facts'] as $k => $v)<div class="al-muted">{{ $k }}: {{ mb_strimwidth($v, 0, 160, '…') }}</div>@endforeach
@if (! empty($mark))
    <div class="al-mark al-mark-{{ $mark['state'] }}"><i class="fas {{ $mark['state'] === 'ok' ? 'fa-check' : 'fa-flag' }}" aria-hidden="true"></i> {{ __('audit.r_' . $mark['state']) }} · {{ $mark['who'] }}, {{ $reader->date($mark['at']) }}@if ($mark['note'] !== ''): {{ mb_strimwidth($mark['note'], 0, 160, '…') }}@endif</div>
@endif
@foreach ($l['flags'] as $f)<span class="al-chip {{ $f['red'] ? 'red' : '' }}">{{ $f['t'] }}</span>@endforeach
