{{-- PosInnova: "How to use this report" — on every report the reports guide knows (App\Utils\ReportGuide::current), a
     button next to the page title opens a side panel: what the report answers, how to read it step by step, the
     warning signs, what to do, related reports, and the full guide. --}}
@php
    $rg_key = null;
    try {
        $rg_key = auth()->check() ? \App\Utils\ReportGuide::current() : null;
        if ($rg_key && (! is_array(trans('rguide.r.' . $rg_key)) || ! \App\Utils\ReportGuide::allowed(auth()->user(), $rg_key))) {
            $rg_key = null;
        }
    } catch (\Throwable $e) {
        $rg_key = null;
    }
@endphp
@if ($rg_key)
    @php $rg_available = \App\Utils\ReportGuide::available(auth()->user()); @endphp
    @include('report_guide.partials.styles')
    <div id="rg_panel_back"></div>
    <aside id="rg_panel" role="dialog" aria-modal="true" aria-labelledby="rg_panel_title" data-key="{{ $rg_key }}">
        <div class="rg-panel-head">
            <div class="rg-panel-title" id="rg_panel_title"><i class="fas fa-question-circle"></i> {{ trans('rguide.r.' . $rg_key . '.name') }}</div>
            <button type="button" id="rg_panel_close" aria-label="{{ __('messages.close') }}">&times;</button>
        </div>
        <div class="rg-panel-body">
            @include('report_guide.partials.card', ['key' => $rg_key, 'url' => null, 'in_panel' => true, 'available' => $rg_available])
        </div>
        <div class="rg-panel-foot">
            <a href="{{ url('reports/guide') }}#rg_{{ $rg_key }}" id="rg_panel_full"><i class="fas fa-book-open"></i> {{ __('rguide.full_guide') }} &rarr;</a>
        </div>
    </aside>
    <script>
        (function () {
            var label = @json(__('rguide.help_button'));
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.id = 'rg_help_btn';
            btn.innerHTML = '<i class="fas fa-question-circle"></i> ' + label;
            var h1 = document.querySelector('.content-header h1');
            if (h1) {
                var small = h1.querySelector('small');
                h1.insertBefore(btn, small || null);
            } else {
                btn.className = 'rg-floating';
                document.body.appendChild(btn);
            }
            var panel = document.getElementById('rg_panel'), back = document.getElementById('rg_panel_back');
            var open = function () { panel.classList.add('open'); back.classList.add('open'); document.getElementById('rg_panel_close').focus(); };
            var close = function () { panel.classList.remove('open'); back.classList.remove('open'); btn.focus(); };
            btn.addEventListener('click', open);
            back.addEventListener('click', close);
            document.getElementById('rg_panel_close').addEventListener('click', close);
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && panel.classList.contains('open')) { close(); } });
            if (location.hash === '#rg_help') { open(); }
        })();
    </script>
@endif
