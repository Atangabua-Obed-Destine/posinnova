{{--
    PosInnova: a result brought from another facility, corrected after it was recorded (a number copied wrong, the wrong
    date or facility) or taken back when it was recorded on the wrong test (App\Utils\OutsideTests::amend / undo), and the
    history of those changes. $t (App\ClinicOutsideTest), $panel (BloodCount panel or null), $amend (the correction's
    units, differential, test and values: OutsideTestController::amendPaper), $amendments (OutsideTests::amendments).
--}}
@php $B = \App\Utils\BloodCount::class; @endphp
@if($t->status === 'received' && \App\Utils\OutsideTests::canRecord())
<div class="out-fix" id="out_amend">
    <details class="out-fix-box" @if(($amend['open'] ?? false) || old('amend_reason') !== null) open @endif>
        <summary><i class="fas fa-pen" aria-hidden="true"></i> @lang('outside.amend_title')</summary>
        <p class="help-block">@lang('outside.amend_hint')</p>
        @if($panel && ($panel === 'fbc' || count($B::systemsFor($panel)) > 1))
            <form method="GET" action="{{ url('clinic/outside-tests/'.$t->id) }}#out_amend" id="out_amend_paper" class="out-fix-paper">
                @if($panel === 'fbc')
                    <label for="amend_diff">@lang('outside.paper_diff')</label>
                    <select name="amend_diff" id="amend_diff" class="form-control input-sm" onchange="this.form.submit()">
                        @foreach(['5' => 'set_diff5', '3' => 'set_diff3', 'none' => 'set_diffnone'] as $v => $w)
                            <option value="{{ $v }}" @selected($amend['diff'] === (string) $v)>@lang('bloodcount.'.$w)</option>
                        @endforeach
                    </select>
                @else
                    <label for="amend_units">@lang('outside.paper_units')</label>
                    <select name="amend_units" id="amend_units" class="form-control input-sm" onchange="this.form.submit()">
                        @foreach($B::systemsFor($panel) as $u)
                            <option value="{{ $u }}" @selected($amend['units'] === $u)>{{ $B::unitLabel($u, $panel) }}</option>
                        @endforeach
                    </select>
                @endif
                <noscript><button type="submit" class="btn btn-default btn-sm">OK</button></noscript>
            </form>
        @endif
        <form method="POST" action="{{ url('clinic/outside-tests/'.$t->id.'/amend') }}" id="out_amend_form">
            @csrf
            <div class="row">
                <div class="col-sm-7 form-group">
                    <label for="amend_where">@lang('outside.done_at') *</label>
                    <input type="text" class="form-control" name="amend_where" id="amend_where" required minlength="2" maxlength="150" value="{{ old('amend_where', $t->done_at_facility) }}">
                </div>
                <div class="col-sm-5 form-group">
                    <label for="amend_date">@lang('outside.result_date') *</label>
                    <input type="date" class="form-control" name="amend_date" id="amend_date" required min="{{ $t->requested_at->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ old('amend_date', optional($t->result_date)->toDateString()) }}">
                </div>
            </div>
            @if($panel)
                <input type="hidden" name="amend_units" value="{{ $amend['units'] }}">
                <input type="hidden" name="amend_diff" value="{{ $amend['diff'] }}">
                @include('lab.partials.fbc_entry', ['id' => 'out_amend_fbc', 'line' => null, 'pd' => optional($t->patient)->patientDetails, 'contact_id' => $t->contact_id,
                    'name' => 'amend_p', 'values' => $amend['vals'], 'notes' => null, 'entry_test' => $amend['test'], 'entry_paper' => true,
                    'entry_at' => $t->result_date ?: now(), 'entry_before' => $B::before($t->contact_id, null, $panel, $t->id)])
            @else
                <div class="form-group">
                    <label for="amend_flag">@lang('outside.result_flag')</label>
                    <select class="form-control" name="amend_flag" id="amend_flag" style="max-width:260px">
                        <option value="">@lang('outside.flag_none')</option>
                        @foreach(['positive', 'negative'] as $f)
                            <option value="{{ $f }}" @selected(old('amend_flag', $t->result_flag) === $f)>@lang('outside.flag_'.$f)</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @php $amend_text = $panel ? (str_contains((string) $t->result_text, "\n") ? \Illuminate\Support\Str::after($t->result_text, "\n") : '') : (string) $t->result_text; @endphp
            <div class="form-group" @if($panel) style="margin-top:10px" @endif>
                <label for="amend_text">{{ $panel ? __('outside.comment_optional') : __('outside.result_text') }}</label>
                <textarea class="form-control pi-points" name="amend_text" id="amend_text" rows="3" maxlength="5000">{{ old('amend_text', $amend_text) }}</textarea>
            </div>
            <div class="form-group">
                <label for="amend_reason">@lang('outside.amend_reason') *</label>
                <input type="text" class="form-control" name="amend_reason" id="amend_reason" required minlength="5" maxlength="255" value="{{ old('amend_reason') }}" placeholder="{{ __('outside.amend_reason_ph') }}">
            </div>
            <button type="submit" class="btn btn-warning"><i class="fas fa-save" aria-hidden="true"></i> @lang('outside.amend_btn')</button>
        </form>
    </details>
    <details class="out-fix-box" id="out_undo" @if(old('undo_reason') !== null) open @endif>
        <summary><i class="fas fa-undo" aria-hidden="true"></i> @lang('outside.undo_title')</summary>
        <p class="help-block">@lang('outside.undo_hint')</p>
        <form method="POST" action="{{ url('clinic/outside-tests/'.$t->id.'/undo') }}" id="out_undo_form" onsubmit="return confirm(@json(__('outside.undo_confirm')));">
            @csrf
            <input type="text" class="form-control" name="undo_reason" required minlength="5" maxlength="255" value="{{ old('undo_reason') }}" placeholder="{{ __('outside.undo_ph') }}">
            @php $undo_files = $t->attachments()->whereNull('draft_token')->count(); $undo_to = $undo_files ? \App\Utils\OutsideTests::paperTargets($t) : collect(); @endphp
            @if ($undo_files)
                <div class="out-undo-paper" id="out_undo_paper" role="radiogroup" aria-labelledby="out_undo_paper_t">
                    <div class="out-undo-paper-t" id="out_undo_paper_t"><i class="fas fa-paperclip" aria-hidden="true"></i> {{ trans_choice('outside.undo_paper', $undo_files, ['n' => $undo_files]) }}</div>
                    <label class="out-undo-opt"><input type="radio" name="paper" value="keep" @if(old('paper', 'keep') === 'keep') checked @endif> @lang('outside.undo_paper_keep')</label>
                    @foreach ($undo_to as $o)
                        <label class="out-undo-opt"><input type="radio" name="paper" value="{{ $o->id }}" @if((string) old('paper') === (string) $o->id) checked @endif> {{ __('outside.undo_paper_move', ['test' => \App\Utils\OutsideTests::testLabel($o)]) }}</label>
                    @endforeach
                    <p class="help-block" style="margin:4px 0 0">@lang('outside.undo_paper_other')</p>
                </div>
            @endif
            <button type="submit" class="btn btn-default btn-sm" style="margin-top:6px">@lang('outside.undo_btn')</button>
        </form>
    </details>
</div>
@endif
@if(isset($amendments) && $amendments->isNotEmpty())
    @component('components.widget', ['class' => 'box-solid', 'title' => __('outside.history')])
        <ul class="out-hist" id="out_history">
            @foreach($amendments as $a)
                <li>
                    <span class="label {{ $a->kind === 'undo' ? 'label-default' : 'label-warning' }}">@lang($a->kind === 'undo' ? 'outside.h_undone' : 'outside.h_corrected')</span>
                    <span class="text-muted">{{ \Carbon\Carbon::parse($a->created_at)->format('d/m/Y H:i') }} · {{ $a->who }}</span>
                    @foreach($a->lines as $l)<div class="out-hist-l">{{ $l }}</div>@endforeach
                    @if ($a->kind === 'undo' && ! empty($a->paper_n))
                        <div class="out-hist-p">
                            @if ($a->paper_test)
                                <i class="fas fa-share" aria-hidden="true"></i> {{ trans_choice('outside.h_paper_moved', $a->paper_n, ['n' => $a->paper_n]) }}
                                <a href="{{ url('clinic/outside-tests/' . $a->paper_test->id) }}">{{ \App\Utils\OutsideTests::testLabel($a->paper_test) }}</a>
                            @else
                                <i class="fas fa-paperclip" aria-hidden="true"></i> {{ trans_choice('outside.h_paper_kept', $a->paper_n, ['n' => $a->paper_n]) }}
                                @foreach ($a->files as $f)<a href="{{ $f->url() }}" target="_blank" rel="noopener" class="out-hist-f"><i class="fas {{ $f->isPdf() ? 'fa-file-pdf' : 'fa-image' }}" aria-hidden="true"></i> {{ $f->original_name }}</a>@endforeach
                            @endif
                        </div>
                    @endif
                    <div class="out-hist-r">{{ __('outside.h_reason', ['r' => $a->reason]) }}</div>
                </li>
            @endforeach
        </ul>
    @endcomponent
@endif
@once
<style>
    .out-fix { margin: 10px 0; }
    .out-fix-box { border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 12px; margin-bottom: 8px; background: #fff; }
    .out-fix-box > summary { cursor: pointer; font-weight: 600; }
    .out-fix-paper { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; margin: 6px 0 10px; padding: 8px 10px; background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 8px; }
    .out-fix-paper label { margin: 0; }
    .out-fix-paper select { width: auto; max-width: 100%; }
    .out-hist { list-style: none; padding: 0; margin: 0; }
    .out-hist li { padding: 8px 0; border-bottom: 1px solid #f1f5f9; }
    .out-hist li:last-child { border-bottom: 0; }
    .out-undo-paper { margin: 8px 0 0; padding: 8px 10px; border: 1px solid #e5e7eb; border-radius: 8px; background: #f8fafc; }
    .out-undo-paper-t { font-weight: 700; color: #1f2937; margin: 0 0 2px; }
    .out-undo-opt { display: flex; gap: 8px; align-items: flex-start; font-weight: normal; margin: 0; padding: 6px 0; min-height: 36px; cursor: pointer; }
    .out-undo-opt input { margin-top: 3px; flex: 0 0 auto; width: 18px; height: 18px; }
    .out-hist-p { margin-top: 4px; color: #475467; }
    .out-hist-f { display: inline-block; margin: 2px 10px 2px 0; padding: 4px 0; word-break: break-all; }
    .out-hist-l { font-weight: 600; margin-top: 3px; word-break: break-word; }
    .out-hist-r { color: #475569; font-size: 13px; margin-top: 2px; }
</style>
@endonce
@if($t->status === 'received' && $panel)
<script>
    // PosInnova: a value that cannot be right (in red) stops the correction
    (function () {
        var f = document.getElementById('out_amend_form');
        if (!f || !window.PiFbc) { return; }
        f.addEventListener('submit', function (e) {
            var box = f.querySelector('.fbc'), bad = box && PiFbc.bad(box);
            if (bad) {
                e.preventDefault();
                setTimeout(function () { [].forEach.call(f.querySelectorAll('button[type=submit]'), function (b) { b.disabled = false; }); }, 0);
                alert(@json(__('bloodcount.js_bad_any'))); bad.focus();
            }
        });
    })();
</script>
@endif
