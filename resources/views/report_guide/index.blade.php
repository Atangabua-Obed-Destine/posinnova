@extends('layouts.app')
@section('title', __('rguide.title'))

@section('content')
<section class="content-header no-print">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('rguide.title') }}
        <small class="tw-text-gray-600">{{ __('rguide.lead') }}</small>
    </h1>
</section>

<section class="content">
    @include('report_guide.partials.styles')
    <style>
        .rg { color: #1d2939; font-size: 14px; line-height: 1.55; max-width: 1100px; }
        .rg-toc { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 14px; }
        .rg-toc a { border: 1px solid #d0d5dd; background: #fff; border-radius: 999px; padding: 5px 12px; font-weight: 600; font-size: 13px; color: #344054; }
        .rg-toc a:hover { background: #f2f4f7; text-decoration: none; }
        .rg-search { position: relative; margin-bottom: 16px; }
        .rg-search input { width: 100%; height: 44px; border-radius: 10px; border: 1px solid #d0d5dd; padding: 0 14px 0 40px; font-size: 15px; }
        .rg-search i { position: absolute; left: 14px; top: 14px; color: #667085; }
        .rg-sec { background: #fff; border: 1px solid #eaecf0; border-radius: 14px; padding: 18px 20px; margin-bottom: 16px; scroll-margin-top: 70px; }
        .rg-sec h2 { font-size: 19px; font-weight: 700; margin: 0 0 4px; color: #101828; }
        .rg-sec > p.rg-intro { color: #475467; margin: 0 0 12px; }
        .rg-principles { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 10px; }
        .rg-principle { border: 1px solid #eaecf0; border-radius: 12px; padding: 12px 14px; background: #fcfcfd; }
        .rg-principle .n { display: inline-flex; width: 26px; height: 26px; border-radius: 50%; background: #eef4ff; color: #3538cd; font-weight: 700; align-items: center; justify-content: center; margin-bottom: 6px; }
        .rg-principle strong { display: block; color: #101828; margin-bottom: 2px; }
        .rg-steps { counter-reset: s; list-style: none; padding: 0; margin: 0; }
        .rg-steps li { position: relative; padding: 0 0 12px 40px; }
        .rg-steps li::before { counter-increment: s; content: counter(s); position: absolute; left: 0; top: 0; width: 28px; height: 28px; border-radius: 50%; background: #15803d; color: #fff; font-weight: 700; display: flex; align-items: center; justify-content: center; }
        .rg-example { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px; padding: 12px 14px; color: #14532d; }
        .rg-routine { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 10px; }
        .rg-when { border: 1px solid #eaecf0; border-radius: 12px; padding: 12px 14px; }
        .rg-when h3 { font-size: 15px; font-weight: 700; margin: 0 0 8px; color: #101828; }
        .rg-when h3 small { color: #667085; font-weight: 500; }
        .rg-step { margin-bottom: 10px; font-size: 13.5px; }
        .rg-step a { display: inline-block; font-size: 12.5px; font-weight: 700; margin: 3px 8px 0 0; }
        .rg-qs { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 8px; }
        .rg-q { display: flex; justify-content: space-between; align-items: center; gap: 10px; border: 1px solid #eaecf0; border-radius: 10px; padding: 9px 12px; color: #1d2939; background: #fff; }
        .rg-q:hover { border-color: #84adff; background: #f5f8ff; text-decoration: none; color: #101828; }
        .rg-q span.r { color: #1d4ed8; font-size: 12px; font-weight: 700; white-space: nowrap; }
        .rg-group { margin-top: 18px; }
        .rg-group h3 { font-size: 16px; font-weight: 700; color: #101828; margin: 0 0 2px; }
        .rg-group > p { color: #475467; margin: 0 0 10px; font-size: 13.5px; }
        .rg-gloss { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 8px 18px; }
        .rg-gloss div { font-size: 13.5px; } .rg-gloss strong { color: #101828; }
        .rg-hide { display: none !important; }
        #rg_nomatch { display: none; color: #667085; }
        @media print {
            .no-print, .rg-search, .rg-toc, .main-footer, .posinnova-ticker { display: none !important; }
            .rg-sec { border: 0; padding: 0; }
            .rg-details > *:not(summary) { display: block !important; }
        }
    </style>

    <div class="rg">
        <div class="rg-search no-print">
            <i class="fas fa-search"></i>
            <input type="search" id="rg_search" placeholder="{{ __('rguide.search') }}" autocomplete="off">
        </div>
        <p id="rg_nomatch">{{ __('rguide.no_match') }}</p>

        <nav class="rg-toc no-print">
            <a href="#rg_start">{{ __('rguide.toc_start') }}</a>
            @if ($routine)<a href="#rg_routine">{{ __('rguide.toc_routine') }}</a>@endif
            @if ($questions)<a href="#rg_questions">{{ __('rguide.toc_questions') }}</a>@endif
            <a href="#rg_reports">{{ __('rguide.toc_reports') }}</a>
            <a href="#rg_reading">{{ __('rguide.toc_reading') }}</a>
            <a href="#rg_glossary">{{ __('rguide.toc_glossary') }}</a>
            <a href="#" id="rg_print"><i class="fas fa-print"></i> {{ __('review.print') }}</a>
        </nav>

        {{-- start here: using reports to run the business --}}
        <div class="rg-sec rg-static" id="rg_start">
            <h2>{{ __('rguide.start_t') }}</h2>
            <p class="rg-intro">{{ __('rguide.start_intro') }}</p>
            <div class="rg-principles">
                @foreach (trans('rguide.principles') as $i => $pr)
                    <div class="rg-principle"><span class="n">{{ $i + 1 }}</span><strong>{{ $pr[0] }}</strong>{{ $pr[1] }}</div>
                @endforeach
            </div>
            <h3 style="font-size:16px;font-weight:700;margin:18px 0 8px;">{{ __('rguide.decide_t') }}</h3>
            <ol class="rg-steps">
                @foreach (trans('rguide.decide') as $st)
                    <li><strong>{{ $st[0] }}</strong> {{ $st[1] }}</li>
                @endforeach
            </ol>
            <div class="rg-example"><strong>{{ __('rguide.example_t') }}</strong> {{ __('rguide.example') }}</div>
        </div>

        {{-- the routine --}}
        @if ($routine)
            <div class="rg-sec rg-static" id="rg_routine">
                <h2>{{ __('rguide.routine_t') }}</h2>
                <p class="rg-intro">{{ __('rguide.routine_intro') }}</p>
                <div class="rg-routine">
                    @foreach ($routine as $when => $steps)
                        <div class="rg-when" data-when="{{ $when }}">
                            <h3>{{ __('rguide.when_' . $when) }} <small>{{ __('rguide.when_' . $when . '_time') }}</small></h3>
                            @foreach ($steps as $step => $keys)
                                <div class="rg-step" data-step="{{ $step }}">{{ __('rguide.steps.' . $step) }}<br>
                                    @foreach ($keys as $k)
                                        <a href="{{ $available[$k]['url'] }}">{{ trans('rguide.r.' . $k . '.name') }} &rarr;</a>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- I want to know --}}
        @if ($questions)
            <div class="rg-sec" id="rg_questions">
                <h2>{{ __('rguide.questions_t') }}</h2>
                <p class="rg-intro">{{ __('rguide.questions_intro') }}</p>
                <div class="rg-qs">
                    @foreach ($questions as $qk => $q)
                        <a class="rg-q" href="{{ $q['url'] }}" data-text="{{ mb_strtolower(__('rguide.questions.' . $qk) . ' ' . trans('rguide.r.' . $q['report'] . '.name')) }}">
                            <span>{{ __('rguide.questions.' . $qk) }}</span><span class="r">{{ trans('rguide.r.' . $q['report'] . '.name') }} &rarr;</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- every report, by goal --}}
        <div class="rg-sec" id="rg_reports">
            <h2>{{ __('rguide.reports_t') }}</h2>
            <p class="rg-intro">{{ __('rguide.reports_intro') }}</p>
            @foreach ($groups as $group => $reports)
                <div class="rg-group" id="rg_group_{{ $group }}">
                    <h3>{{ __('rguide.groups.' . $group . '.0') }}</h3>
                    <p>{{ __('rguide.groups.' . $group . '.1') }}</p>
                    @foreach ($reports as $key => $url)
                        @include('report_guide.partials.card', ['key' => $key, 'url' => $url, 'in_panel' => false])
                    @endforeach
                </div>
            @endforeach
        </div>

        {{-- reading any report --}}
        <div class="rg-sec rg-static" id="rg_reading">
            <h2>{{ __('rguide.reading_t') }}</h2>
            <ul class="rg-list">
                @foreach (trans('rguide.reading') as $x)
                    <li>{!! $x !!}</li>
                @endforeach
            </ul>
        </div>

        <div class="rg-sec" id="rg_glossary">
            <h2>{{ __('rguide.glossary_t') }}</h2>
            <div class="rg-gloss">
                @foreach (trans('rguide.glossary') as $gl)
                    <div class="rg-term" data-text="{{ mb_strtolower($gl[0] . ' ' . $gl[1]) }}"><strong>{{ $gl[0] }}</strong> — {{ $gl[1] }}</div>
                @endforeach
            </div>
        </div>
    </div>
</section>
@endsection

@section('javascript')
<script>
    $(function () {
        $('#rg_print').on('click', function (e) { e.preventDefault(); $('.rg-details').attr('open', true); window.print(); });
        // "Find a report": filter the questions, the reports and the glossary as you type
        var norm = function (s) { return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
        $('#rg_search').on('input', function () {
            var words = norm(this.value).split(/\s+/).filter(Boolean);
            var match = function (el) { var t = norm(el.getAttribute('data-text')); return words.every(function (w) { return t.indexOf(w) >= 0; }); };
            var any = false;
            $('.rg-card, .rg-q, .rg-term').each(function () { var ok = !words.length || match(this); $(this).toggleClass('rg-hide', !ok); any = any || ok; });
            $('.rg-group').each(function () { $(this).toggleClass('rg-hide', words.length > 0 && !$(this).find('.rg-card:not(.rg-hide)').length); });
            $('#rg_questions').toggleClass('rg-hide', words.length > 0 && !$('#rg_questions .rg-q:not(.rg-hide)').length);
            $('#rg_glossary').toggleClass('rg-hide', words.length > 0 && !$('#rg_glossary .rg-term:not(.rg-hide)').length);
            $('.rg-static').toggleClass('rg-hide', words.length > 0);
            $('#rg_nomatch').toggle(words.length > 0 && !any);
            if (words.length) { $('.rg-card:not(.rg-hide) .rg-details').attr('open', true); }
        });
        // a link to one report (…/reports/guide#rg_profit_loss): open it and go there
        var go = function (hash) {
            var el = hash && hash.indexOf('#rg_') === 0 ? document.getElementById(hash.slice(1)) : null;
            if (!el) { return false; }
            $(el).find('.rg-details').attr('open', true);
            el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return true;
        };
        $(document).on('click', 'a[href^="#rg_"]', function (e) { if (go(this.getAttribute('href'))) { e.preventDefault(); try { history.replaceState(null, '', this.getAttribute('href')); } catch (x) {} } });
        if (location.hash) { setTimeout(function () { go(location.hash); }, 150); }
    });
</script>
@endsection
