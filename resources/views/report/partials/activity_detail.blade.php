{{-- PosInnova: one line of the activity log in full (ReportController::activityLogDetail) --}}
@php $d = $l['doc']; @endphp
<div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('messages.close') }}"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title">{{ $l['title'] }}@if ($l['no'] !== '') · {{ $l['no'] }}@endif</h4>
            @foreach ($l['flags'] as $f)<span class="al-chip {{ $f['red'] ? 'red' : '' }}">{{ $f['t'] }}</span>@endforeach
        </div>
        <div class="modal-body al-detail">
            <div class="row">
                <div class="col-sm-6">
                    <h4 style="margin-top:0">{{ __('audit.d_who') }}</h4>
                    <dl class="al-kv">
                        <dt>{{ __('audit.h_who') }}</dt><dd><strong>{{ $l['who'] }}</strong></dd>
                        @if ($role)<dt>{{ __('audit.d_role') }}</dt><dd>{{ $role }}</dd>@endif
                        <dt>{{ __('audit.h_when') }}</dt><dd>{{ $reader->date($l['at']) }}</dd>
                        @if (! empty($l['ctx']['device']))<dt>{{ __('audit.d_where') }}</dt><dd>{{ $l['ctx']['device'] }}</dd>@endif
                        @if (! empty($l['ctx']['ip']))<dt>{{ __('audit.d_address') }}</dt><dd>{{ $l['ctx']['ip'] }}</dd>@endif
                        @if (! empty($l['ctx']['path']))<dt>{{ __('audit.d_screen') }}</dt><dd>/{{ $l['ctx']['path'] }}</dd>@endif
                    </dl>
                </div>
                <div class="col-sm-6">
                    <h4 style="margin-top:0">{{ __('audit.d_doc') }}</h4>
                    <dl class="al-kv">
                        @if ($l['kind'] !== '')<dt>{{ __('audit.x_kind') }}</dt><dd>{{ $l['kind'] }}</dd>@endif
                        @if ($l['no'] !== '')<dt>{{ __('audit.d_number') }}</dt><dd>{{ $l['no'] }}@if ($l['of'] !== '') ({{ __('audit.of_doc', ['no' => $l['of']]) }})@endif</dd>@endif
                        @if ($l['about'] !== '')<dt>{{ in_array($l['subject'][0], [\App\Transaction::class, \App\TransactionPayment::class, \App\Contact::class], true) ? __('audit.d_contact') : (in_array($l['subject'][0], \App\Utils\AuditSweep::classes('clinic'), true) ? __('audit.f_patient') : __('user.name')) }}</dt><dd>{{ $l['about'] }}</dd>@endif
                        @if (! empty($d['date']))<dt>{{ __('audit.f_date') }}</dt><dd>{{ $reader->date($d['date']) }}</dd>@endif
                        @if ($l['location'] !== '')<dt>{{ __('audit.f_location') }}</dt><dd>{{ $l['location'] }}</dd>@endif
                        @if (! empty($d['category']))<dt>{{ __('audit.f_category') }}</dt><dd>{{ $d['category'] }}</dd>@endif
                        @if (! empty($d['for']))<dt>{{ __('audit.f_for') }}</dt><dd>{{ $d['for'] }}</dd>@endif
                        @if ($l['amount'] !== null)<dt>{{ __('audit.h_amount') }}</dt><dd><strong>{{ $reader->money($l['amount'], true) }}</strong>@if (! empty($d['discount'])) · {{ mb_strtolower(__('audit.f_discount')) }} {{ $d['discount'] }}@endif</dd>@endif
                        @if (! empty($d['by']))<dt>{{ __('audit.d_recorded') }}</dt><dd>{{ $d['by'] }}@if (! empty($d['recorded'])) {{ __('audit.d_on', ['date' => $reader->date($d['recorded'])]) }}@endif</dd>@endif
                        @if (! empty($d['note']))<dt>{{ __('audit.f_note') }}</dt><dd>{{ $d['note'] }}</dd>@endif
                    </dl>
                    @if ($l['link'])
                        @if ($l['link']['modal'])
                            <button type="button" class="btn btn-default btn-xs al-doc" style="margin-top:6px" data-url="{{ $l['link']['url'] }}"><i class="fas fa-external-link-alt"></i> {{ __('audit.d_open') }}</button>
                        @else
                            <a class="btn btn-default btn-xs" style="margin-top:6px" href="{{ $l['link']['url'] }}"><i class="fas fa-external-link-alt"></i> {{ __('audit.d_open') }}</a>
                        @endif
                    @endif
                </div>
            </div>

            @if ($l['changes'])
                <h4>{{ __('audit.d_changes') }}</h4>
                <div class="table-responsive">
                    <table class="table table-condensed table-bordered" id="al_changes">
                        <thead><tr><th style="width:34%">{{ __('audit.d_field') }}</th><th style="width:33%">{{ __('audit.d_before') }}</th><th>{{ __('audit.d_after') }}</th></tr></thead>
                        <tbody>
                            @foreach ($l['changes'] as $c)
                                <tr>
                                    <td>@if ($c['op'] !== 'changed')<span class="al-op al-op-{{ $c['op'] }}">{{ __('audit.op_' . $c['op']) }}</span> @endif{{ $c['label'] }}</td>
                                    <td>{{ ! empty($c['secret']) ? '' : ($c['from'] ?? '—') }}</td>
                                    <td><strong>{{ $c['to'] ?? '—' }}</strong></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($l['note'] !== '' || $l['facts'])
                <h4>{{ __('audit.d_other') }}</h4>
                @if ($l['note'] !== '')<p style="margin:0 0 4px">{{ $l['note'] }}</p>@endif
                @if ($l['facts'])<dl class="al-kv">@foreach ($l['facts'] as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v }}</dd>@endforeach</dl>@endif
            @endif

            @if ($items)
                <h4>{{ __($items_now ? 'audit.d_items_now' : ($l['deleted'] ? 'audit.d_items_deleted' : 'audit.d_items')) }}</h4>
                <div class="table-responsive">
                    <table class="table table-condensed table-bordered" id="al_items">
                        <thead><tr><th>{{ __('audit.d_item') }}</th><th class="al-num">{{ __('audit.d_qty') }}</th><th class="al-num">{{ __('audit.d_price') }}</th><th class="al-num">{{ __('audit.d_total') }}</th></tr></thead>
                        <tbody>
                            @foreach ($items as $i)
                                <tr>
                                    <td>{{ $i['name'] ?? '' }}@if (! empty($i['sku'])) <span class="al-muted">· {{ $i['sku'] }}</span>@endif @if (! empty($i['lot'])) <span class="al-muted">· {{ __('audit.f_i_lot') }} {{ $i['lot'] }}</span>@endif</td>
                                    <td class="al-num">{{ rtrim(rtrim(number_format((float) ($i['qty'] ?? 0), 4, '.', ','), '0'), '.') }} {{ $i['unit'] ?? '' }}</td>
                                    <td class="al-num">{{ $reader->money($i['price'] ?? 0) }}</td>
                                    <td class="al-num">{{ $reader->money((float) ($i['qty'] ?? 0) * (float) ($i['price'] ?? 0)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (($d['items_n'] ?? 0) > count($items))<p class="al-muted">{{ __('audit.d_items_more', ['n' => $d['items_n'] - count($items)]) }}</p>@endif
            @endif

            @if ($l['deleted'] && ! empty($d['payments']))
                <h4>{{ __('audit.d_payments') }}</h4>
                <ul style="margin:0;padding-left:18px">@foreach ($d['payments'] as $x)<li>{{ $reader->payment($x) }}</li>@endforeach</ul>
            @endif

            <h4>{{ __('audit.r_title') }}</h4>
            <div class="al-review" data-id="{{ $l['id'] }}">
                @if ($l['uid'] && $l['uid'] === (int) auth()->id())<p class="al-muted">{{ __('audit.r_own') }}</p>@endif
                <label for="al_note" class="al-muted" style="font-weight:normal">{{ __('audit.r_note_hint') }}</label>
                <textarea id="al_note" class="form-control" rows="2" maxlength="1000"></textarea>
                <div style="margin-top:8px">
                    <button type="button" class="btn btn-success btn-sm al-set" data-state="ok"><i class="fas fa-check"></i> {{ __('audit.r_do_ok') }}</button>
                    <button type="button" class="btn btn-warning btn-sm al-set" data-state="follow"><i class="fas fa-flag"></i> {{ __('audit.r_do_follow') }}</button>
                    @if ($reviews && $reviews[0]['state'] !== 'open')<button type="button" class="btn btn-default btn-sm al-set" data-state="open">{{ __('audit.r_do_open') }}</button>@endif
                </div>
                @if ($reviews)
                    <ul class="al-history list-unstyled" id="al_reviews">
                        @foreach ($reviews as $x)<li><strong>{{ __('audit.r_' . $x['state']) }}</strong> <span class="al-muted">{{ $x['who'] }}, {{ $reader->date($x['at']) }}</span>@if ($x['note'] !== '')<div style="white-space:pre-line">{{ $x['note'] }}</div>@endif</li>@endforeach
                    </ul>
                @endif
            </div>

            @unless ($l['recorded_detail'])<p class="al-muted" style="margin-top:12px">{{ __('audit.d_old') }}</p>@endunless

            @if (count($history) > 1)
                <h4>{{ __('audit.d_history') }} ({{ count($history) }})</h4>
                <ul class="al-history list-unstyled" id="al_history">
                    @foreach ($history as $h)
                        <li class="{{ $h['id'] === $l['id'] ? 'on' : '' }}">
                            <span class="al-muted">{{ $reader->date($h['at']) }} · {{ $h['who'] }}@if ($h['id'] === $l['id']) · {{ __('audit.d_this') }}@endif</span>
                            @include('report.partials.activity_what', ['l' => $h, 'max' => 6, 'mark' => null])
                            @if ($h['id'] !== $l['id'])<button type="button" class="btn btn-link btn-xs al-open" style="padding-left:0" data-id="{{ $h['id'] }}">{{ __('audit.details') }}</button>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">{{ __('messages.close') }}</button></div>
    </div>
</div>
