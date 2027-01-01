{{-- what the registers know of somebody, on their pages, each for those who keep that register: $who (Contact), $visit_id, $card (offer the vaccination card when there is none). The HIV register is not named: others may look at the screen --}}
@php $R = \App\Utils\Registers::class; $rb = session('user.business_id'); @endphp
@if (! empty($who) && $R::on($rb))
    @php
        $rows = [];
        if ($R::may('injury')) {
            foreach (\App\InjuryCase::forBusiness($rb)->valid()->where('contact_id', $who->id)->where('created_at', '>=', now()->subDays(90))->with(['papers', 'patient.patientDetails'])->orderByDesc('id')->limit(3)->get() as $ic) {
                $td = \App\Utils\InjuryCases::todo($ic);
                $rows[] = ['fa-user-injured', __('reg.ca_' . $ic->cause) . ($ic->happened_on ? ' · ' . $ic->happened_on->format('d/m/Y') : ''), collect($td)->pluck('t')->implode(' · '), url('registers/accidents/' . $ic->id), collect($td)->contains('hot', true)];
            }
        }
        foreach (['tb', 'hiv'] as $pr) {
            if ($R::may($pr)) {
                foreach (\App\CareCase::forBusiness($rb)->valid()->whereIn('program', $pr === 'hiv' ? ['hiv', 'baby'] : ['tb'])->where('contact_id', $who->id)->where('status', 'open')->get() as $cc) {
                    $late = $cc->next_on && $cc->next_on->lt(today());
                    $rows[] = ['fa-calendar-check', ($pr === 'tb' ? __('reg.pg_tb') : __('reg.your_register')) . ' · ' . $cc->number, $cc->next_on ? __($late ? 'reg.was_expected' : 'reg.expected', ['date' => $cc->next_on->format('d/m/Y')]) : '', url('registers/' . $cc->program . '/' . $cc->id), $late];
                }
            }
        }
        if (! request()->is('patients/*') && \App\Utils\SickleCare::ready() && \App\Utils\SickleCare::mayKnow() && ($sb = \App\Utils\SickleCare::banner($rb, $who->id))) {
            $rows[] = ['fa-tint', __('sickle.menu') . ' · ' . $sb['text'], $sb['hot'] ? __('sickle.see_now', ['what' => \App\Utils\SickleCare::words(implode(',', $sb['hot']), 'dg_')]) : ($sb['crisis'] ? __('sickle.crisis_since', ['date' => $sb['crisis']->came_at->format('d/m/Y')]) : ''), $R::may('sickle') ? url('registers/sickle/' . $sb['file']->id) : null, (bool) ($sb['hot'] || $sb['crisis'])];
        }
        if (! request()->is('patients/*') && \App\Utils\MindCare::mayRead() && ($mw = \App\Utils\MindCare::word($rb, $who->id))) {
            $rows[] = ['fa-info-circle', __('mind.before_medicine'), $mw, null, false];
        }
        if ($R::may('vaccine') && ($vf = \App\VaccineFile::forBusiness($rb)->where('contact_id', $who->id)->first())) {
            $rows[] = ['fa-syringe', __('reg.card'), $vf->closed_on ? __('reg.cl_' . $vf->closed_why) : ($vf->next_on ? ($vf->next_on->lte(today()) ? __('reg.due_now') : __('reg.next_is', ['date' => $vf->next_on->format('d/m/Y')])) : ''), url('registers/vaccines/card/' . $who->id), $vf->next_on && ! $vf->closed_on && $vf->next_on->lte(today())];
        } elseif (! empty($card) && $R::may('vaccine') && ! $R::dead($who)) {
            $rows[] = ['fa-syringe', __('reg.card'), __('reg.no_card_yet'), url('registers/vaccines/card/' . $who->id), false];
        }
    @endphp
    @foreach ($rows as [$ic1, $t1, $s1, $u1, $hot1])
        <div class="rg-of" style="margin-top:10px;padding:10px 14px;border-radius:10px;border:1px solid {{ $hot1 ? '#f0b429' : '#bae6fd' }};background:{{ $hot1 ? '#fff8e6' : '#f0f9ff' }};display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center">
            <i class="fas {{ $ic1 }}" style="color:{{ $hot1 ? '#b54708' : '#0369a1' }}" aria-hidden="true"></i> <b>{{ $t1 }}</b> @if ($s1)<span>{{ $s1 }}</span>@endif
            @if ($u1)<a href="{{ $u1 }}" class="btn btn-sm {{ $hot1 ? 'btn-primary' : 'btn-default' }}" style="margin-left:auto">@lang('theatre.adm_open')</a>@endif
        </div>
    @endforeach
@endif
