<?php

namespace App\Utils;

/**
 * PosInnova clinic: what needs the signed-in user, in one list, for the floating
 * activity widget shown on every screen (layouts/partials/activity_widget).
 *
 * Sources (each under its own rule, the same as the bars it replaced):
 *  - booking requests to approve       ClinicAppointments::pendingFor (reception / doctor / both)
 *  - patients waiting for this doctor   ClinicQueue::waitingFor        (ClinicQueue::isDoctor)
 *  - consultations not finished         ClinicQueue::openConsultations (consultation.create)
 *
 * Groups, most urgent first: now (requests; patients waiting while nobody is with
 * the doctor), unfinished (consultations), progress (patients waiting while one is
 * with the doctor; patients who must pay first). Texts are in the user's language.
 */
class ClinicActivity
{
    /** Which sources this user has, or null when the widget is not for him. */
    public static function sources($user, $business_id)
    {
        if (! $user || empty($business_id)) {
            return null;
        }
        $mods = session('business.enabled_modules', []);
        if (! is_array($mods) || ! in_array('hospital', $mods)) {
            return null;
        }
        $pending = ClinicAppointments::pendingFor($business_id, $user);
        $src = [
            'requests' => ! empty($pending['can']),
            'waiting' => ClinicQueue::isDoctor($user, $business_id),
            'resume' => $user->can('consultation.create'),
            // PosInnova step 3: notifiable diseases to report to the district at once
            'notify' => ClinicIcd10::canPublicHealth($user),
        ];
        // PosInnova: the work of an emergency for the pharmacy, the laboratory and imaging, and the patients to put in a bed.
        // For the people who do that work: not the doctor (who asked) nor an Admin, who has every permission.
        $works = ! $src['waiting'] && ! $user->hasRole('Admin#'.$business_id);
        $src['urgent'] = $works ? array_filter(['rx' => $user->can('prescription.dispense'), 'lab' => $user->can('lab_result.enter'), 'img' => $user->can('imaging_result.enter')]) : [];
        $src['admit'] = $works && WardCare::knowsBeds($user) && ClinicSettings::sectionOn($business_id, 'wards');

        // PosInnova: the medicines late or to give now in the nurse's ward (App\Utils\MedicineChart)
        $src['meds'] = $works && MedicineChart::mayGive($user) && ClinicSettings::sectionOn($business_id, 'wards');

        // PosInnova: drips ending, little urine, fluid charts not written, in the nurse's ward (App\Utils\FluidBalance)
        $src['fluids'] = $works && FluidBalance::mayRecord($user) && ClinicSettings::sectionOn($business_id, 'wards');

        // PosInnova: hours of intensive care not written (App\Utils\IntensiveCare)
        $src['icu'] = $works && $user->can('nursing.chart_vitals') && IntensiveCare::used($business_id);

        // PosInnova: bottles of oxygen ending, patients on oxygen to look at; too few full bottles (App\Utils\OxygenCare)
        $src['oxygen'] = OxygenCare::ready() && (($works && OxygenCare::mayGive($user)) || OxygenCare::mayKeep($user)) && OxygenCare::used($business_id) ? ($works ? 'all' : 'stock') : false; // (the manager: only the stock)

        // PosInnova: the ward cupboard: deliveries to confirm, items low or expired, families owing (the ward); requests (the pharmacy)
        $src['wardstock'] = $works && WardStock::on($business_id) && (WardStock::mayUse($user) || WardStock::mayIssue($user));

        // PosInnova: patients of the nurse's ward to get ready for the operating room (App\Utils\TheatreSafety)
        $src['theatre'] = $works && $user->can('nursing.chart_vitals') && ClinicSettings::sectionOn($business_id, 'theatre') && ClinicSettings::sectionOn($business_id, 'wards');

        // PosInnova: sterilisation: a load to take out, sets not ready for an operation, patients to check (App\Utils\SterileCare)
        $src['sterile'] = $works && SterileCare::on($business_id) && SterileCare::follows($user, $business_id);

        // PosInnova: wounds to ask about after the operations (App\Utils\WoundCare)
        $src['wound'] = $works && WoundCare::mayWrite($user) && WoundCare::on($business_id);

        // PosInnova: pieces taken in an operation not written, not sent, not handed over (App\Utils\TissueCare)
        $src['tissue'] = $works && ($user->can('theatre.record_procedure') || $user->can('lab_result.enter')) && TissueCare::on($business_id);

        // PosInnova: the blood asked for (the blood bank), ready or running (the ward) (App\Utils\BloodCare)
        $blood = BloodBank::on($business_id);
        $src['blood_bank'] = $blood && $works && BloodBank::mayWork($user);
        $src['blood_ward'] = $blood && $works && $user->can('nursing.chart_vitals');

        // PosInnova: checks of the vital signs due now or late (the emergency room, patients being watched) (App\Utils\VisitChecks)
        $src['checks'] = $works && $user->can('visit.record_vitals') && VisitChecks::ready();

        // PosInnova: labour checks due now or late on the labour ward (App\Utils\Partograph)
        $src['labour'] = $works && Partograph::mayRecord($user) && Partograph::on($business_id);

        $src['csbirth'] = $works && Partograph::mayRecord($user) && CaesareanCare::on($business_id);

        // PosInnova: mothers and babies after the birth: checks due in the first day, visits missed (App\Utils\Postnatal)
        $src['postnatal'] = $works && Postnatal::mayRecord($user) && Postnatal::on($business_id);
        // PosInnova: family planning clients late, implants/IUDs to take out (App\Utils\FamilyPlanning)
        $src['fp'] = $works && FamilyPlanning::mayRemind($user) && FamilyPlanning::on($business_id);
        // PosInnova: children in treatment for malnutrition late for their visit (App\Utils\ChildGrowth)
        $src['growth'] = $works && ChildGrowth::mayRecord($user) && ! $user->can('consultation.create') && ChildGrowth::on($business_id);

        // PosInnova: the registers: a certificate asked for, people who did not come (App\Utils\Registers)
        $src['registers'] = Registers::on($business_id) && Registers::mayAny($user);

        // PosInnova: the dentist and physiotherapy: who is expected, who did not come, what a doctor must look at
        $src['acts'] = (DentalCare::ready() && DentalCare::mayWork($user) && DentalCare::on($business_id)) || (PhysioCare::ready() && PhysioCare::mayAsk($user) && PhysioCare::on($business_id)) || (EyeCare::ready() && EyeCare::mayWork($user) && EyeCare::on($business_id));

        // PosInnova: health campaigns: people to call, forms to type (App\Utils\Campaigns)
        $src['campaigns'] = Campaigns::on($business_id) && (Campaigns::mayEnter($user) || Campaigns::mayHiv($user));

        // PosInnova: a specialist comes within a week and people are still to be told (App\Utils\VisitingDays)
        $src['visiting'] = VisitingDays::ready() && $user->can('appointment.manage') && ClinicAppointments::enabled($business_id) && VisitingDays::any($business_id);

        // PosInnova: patients another hospital sends, and news of those sent (App\Utils\HospitalReferrals)
        $src['referrals'] = HospitalReferrals::mayLook($user) && HospitalReferrals::used($business_id);

        // PosInnova: patients who cannot pay: a request to decide, an answer, payments that did not come (App\Utils\SocialHelp)
        $src['social'] = SocialHelp::available() && SocialHelp::canView($user);

        // PosInnova: bodies released while the family owed, the promised date passed (App\Utils\BodyRelease)
        $src['morgue_debts'] = BodyRelease::ready() && BodyRelease::mayFollow($user);

        return ($src['requests'] || $src['acts'] || $src['visiting'] || $src['referrals'] || $src['waiting'] || $src['resume'] || $src['notify'] || $src['urgent'] || $src['admit'] || $src['meds'] || $src['fluids'] || $src['icu'] || $src['oxygen'] || $src['wardstock'] || $src['theatre'] || $src['social'] || $src['morgue_debts'] || $src['blood_bank'] || $src['blood_ward'] || $src['registers'] || $src['checks'] || $src['labour'] || $src['postnatal'] || $src['fp'] || $src['growth'] || $src['sterile'] || $src['tissue'] || $src['csbirth'] || $src['wound'] || $src['campaigns']) ? $src + ['_pending' => $pending] : null;
    }

    /** The list for the widget: {items, needs, total}. */
    public static function build($user, $business_id, $sources = null)
    {
        $src = $sources ?? self::sources($user, $business_id);
        if ($src === null) {
            return null;
        }
        $items = [];

        // PosInnova: first of all what a doctor must know at once: danger signs on the ward, a critical result; then results
        // of patients still in care. Opening one marks it seen (App\Utils\WardCare).
        if ($src['waiting']) {
            foreach (WardCare::forDoctor($business_id, $user->id) as $a) {
                $items[] = [
                    'key' => $a['key'], 'kind' => $a['kind'], 'group' => $a['urgent'] ? 'now' : 'progress', 'id' => $a['key'],
                    'icon' => $a['icon'], 'color' => $a['urgent'] ? '#b42318' : '#0e7490',
                    'title' => $a['title'], 'sub' => $a['sub'],
                    'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => url('clinic/alert/'.$a['key']),
                    'peek' => $a['peek'] ?? __($a['urgent'] ? 'wardcare.al_peek' : 'wardcare.al_peek_result'),
                ];
            }
        }
        if (! empty($src['urgent'])) {
            foreach (WardCare::emergencyWork($business_id, $src['urgent']) as $a) {
                $items[] = [
                    'key' => $a['key'], 'kind' => 'urgent', 'group' => 'now', 'id' => $a['key'], 'icon' => $a['icon'], 'color' => '#b42318',
                    'title' => $a['title'], 'sub' => $a['sub'], 'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => $a['url'],
                    'peek' => __('wardcare.al_peek'),
                ];
            }
        }
        if (! empty($src['checks']) && ($k = VisitChecks::forNurse($business_id, $user))) {
            $items[] = [
                'key' => $k['key'], 'kind' => 'checks', 'group' => 'now', 'id' => $k['key'], 'icon' => 'fa-heartbeat', 'color' => $k['late'] ? '#b42318' : '#b54708',
                'title' => implode(' · ', array_filter([trans_choice('vchecks.act_due', $k['due'], ['n' => $k['due']]), $k['late'] ? trans_choice('vchecks.act_late', $k['late'], ['n' => $k['late']]) : null])),
                'sub' => $k['names'], 'action' => 'link', 'label' => __('vchecks.act_open'), 'url' => $k['url'], 'peek' => __('vchecks.act_peek'),
            ];
        }
        if (! empty($src['labour']) && ($l = Partograph::forMidwife($business_id))) {
            $items[] = [
                'key' => $l['key'], 'kind' => 'labour', 'group' => 'now', 'id' => $l['key'], 'icon' => 'fa-baby', 'color' => ($l['late'] || $l['danger']) ? '#b42318' : '#b54708',
                'title' => implode(' · ', array_filter([trans_choice('labour.bubble', $l['due'], ['count' => $l['due']]), $l['late'] ? __('labour.bubble_late', ['n' => $l['late']]) : null])),
                'sub' => $l['names'], 'action' => 'link', 'label' => __('labour.act_open'), 'url' => $l['url'], 'peek' => __('labour.act_peek'),
            ];
        }
        // PosInnova: sterilisation (App\Utils\SterileCare)
        if (! empty($src['sterile']) && ($l = SterileCare::forTheatre($business_id))) {
            $items[] = [
                'key' => 'sterile', 'kind' => 'theatre', 'group' => $l['urgent'] ? 'now' : 'unfinished', 'id' => 'sterile', 'icon' => 'fa-briefcase-medical', 'color' => $l['urgent'] ? '#b42318' : '#b54708',
                'title' => __('sterile.title'), 'sub' => $l['say'], 'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => url('theatre/instruments'), 'peek' => __('sterile.title'), 'snooze' => ! $l['urgent'],
            ];
        }
        // PosInnova: wounds to ask about today (App\Utils\WoundCare)
        if (! empty($src['wound']) && ($l = WoundCare::forNurse($business_id, $user))) {
            $items[] = [
                'key' => 'wound', 'kind' => 'theatre', 'group' => 'unfinished', 'id' => 'wound', 'icon' => 'fa-band-aid', 'color' => '#b54708',
                'title' => trans_choice('wound.bubble', $l['count'], ['count' => $l['count']]), 'sub' => $l['names'],
                'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => url('theatre/wounds'), 'peek' => __('wound.title'), 'snooze' => true,
            ];
        }
        // PosInnova: pieces taken in an operation that have not left (App\Utils\TissueCare)
        if (! empty($src['tissue']) && ($l = TissueCare::forTheatre($business_id))) {
            $items[] = [
                'key' => 'tissue', 'kind' => 'theatre', 'group' => 'unfinished', 'id' => 'tissue', 'icon' => 'fa-microscope', 'color' => '#b54708',
                'title' => trans_choice('tissue.bubble', $l['count'], ['count' => $l['count']]), 'sub' => $l['names'],
                'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => url('theatre/samples'), 'peek' => __('tissue.title'), 'snooze' => true,
            ];
        }
        // PosInnova: a caesarean finished, and no birth written (App\Utils\CaesareanCare)
        if (! empty($src['csbirth']) && ($l = CaesareanCare::forMidwife($business_id))) {
            $items[] = [
                'key' => 'csbirth', 'kind' => 'labour', 'group' => 'now', 'id' => 'csbirth', 'icon' => 'fa-baby', 'color' => '#b42318',
                'title' => trans_choice('caesar.bubble', $l['count'], ['count' => $l['count']]), 'sub' => $l['names'],
                'action' => 'link', 'label' => __('caesar.act_open'), 'url' => $l['url'], 'peek' => __('caesar.act_peek'),
            ];
        }
        if (! empty($src['postnatal'])) {
            foreach (Postnatal::forMidwife($business_id) as $p) {
                $items[] = $p['key'] === 'pncdue' ? [
                    'key' => 'pncdue', 'kind' => 'postnatal', 'group' => 'now', 'id' => 'pncdue', 'icon' => 'fa-baby', 'color' => $p['late'] ? '#b42318' : '#b54708',
                    'title' => implode(' · ', array_filter([trans_choice('postnatal.bubble_due', $p['due'], ['count' => $p['due']]), $p['late'] ? __('postnatal.bubble_late', ['n' => $p['late']]) : null])),
                    'sub' => $p['names'], 'action' => 'link', 'label' => __('postnatal.act_open'), 'url' => $p['url'], 'peek' => __('postnatal.act_peek'),
                ] : [
                    'key' => 'pncmiss', 'kind' => 'postnatal', 'group' => 'progress', 'id' => 'pncmiss', 'icon' => 'fa-phone', 'color' => '#0e7490',
                    'title' => trans_choice('postnatal.bubble_missed', $p['missed'], ['count' => $p['missed']]), 'sub' => $p['names'],
                    'action' => 'link', 'label' => __('postnatal.act_open'), 'url' => $p['url'], 'peek' => __('postnatal.act_peek_missed'), 'snooze' => true,
                ];
            }
        }
        if (! empty($src['fp'])) {
            foreach (FamilyPlanning::forProvider($business_id) as $p) {
                $out = $p['key'] === 'fpout';
                $items[] = [
                    'key' => $p['key'], 'kind' => 'fp', 'group' => 'progress', 'id' => $p['key'], 'icon' => $out ? 'fa-calendar-times' : 'fa-phone', 'color' => '#0e7490',
                    'title' => trans_choice($out ? 'fp.bubble_out' : 'fp.bubble_late', $p['count'], ['count' => $p['count']]), 'sub' => $p['names'],
                    'action' => 'link', 'label' => __('fp.act_open'), 'url' => $p['url'], 'peek' => __($out ? 'fp.act_peek_out' : 'fp.act_peek'), 'snooze' => true,
                ];
            }
        }
        if (! empty($src['growth'])) {
            foreach (ChildGrowth::forNurse($business_id) as $p) {
                $items[] = [
                    'key' => $p['key'], 'kind' => 'growth', 'group' => 'progress', 'id' => $p['key'], 'icon' => 'fa-child', 'color' => '#b42318',
                    'title' => trans_choice('cgrowth.bubble_late', $p['count'], ['count' => $p['count']]), 'sub' => $p['names'],
                    'action' => 'link', 'label' => __('cgrowth.act_open'), 'url' => $p['url'], 'peek' => __('cgrowth.act_peek'), 'snooze' => true,
                ];
            }
        }
        if (! empty($src['meds']) && ($m = MedicineChart::forNurse($business_id, $user))) {
            $items[] = [
                'key' => $m['key'], 'kind' => 'meds', 'group' => 'now', 'id' => $m['key'], 'icon' => 'fa-pills', 'color' => $m['late'] ? '#b42318' : '#0e7490',
                'title' => implode(' · ', array_filter([$m['late'] ? trans_choice('medchart.act_late', $m['late'], ['n' => $m['late']]) : null, $m['due'] ? trans_choice('medchart.act_due', $m['due'], ['n' => $m['due']]) : null])),
                'sub' => implode(' · ', array_filter([$m['ward'], trans_choice('medchart.act_sub', $m['patients'], ['n' => $m['patients']])])),
                'action' => 'link', 'label' => __('medchart.act_open'), 'url' => url('medicine-round'), 'peek' => __('medchart.act_peek'),
            ];
        }
        if (! empty($src['fluids']) && ($f = FluidBalance::forNurse($business_id, $user))) {
            $items[] = [
                'key' => $f['key'], 'kind' => 'fluids', 'group' => 'now', 'id' => $f['key'], 'icon' => 'fa-water', 'color' => $f['over'] ? '#b42318' : '#0e7490',
                'title' => implode(' · ', array_filter([$f['bags'] ? trans_choice('fluid.act_bags', $f['bags'], ['n' => $f['bags']]) : null, trans_choice('fluid.act_patients', $f['patients'], ['n' => $f['patients']])])),
                'sub' => $f['ward'] ?: __('fluid.round_title'), 'action' => 'link', 'label' => __('fluid.act_open'), 'url' => url('fluid-round'), 'peek' => __('fluid.act_peek'),
            ];
        }
        if (! empty($src['icu']) && ($f = IntensiveCare::forNurse($business_id, $user))) {
            $items[] = ['key' => $f['key'], 'kind' => 'fluids', 'group' => 'now', 'id' => $f['key'], 'icon' => 'fa-heartbeat', 'color' => '#b42318', 'title' => $f['title'], 'sub' => $f['sub'],
                'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => $f['url'], 'peek' => __('icu.title')];
        }
        if (! empty($src['oxygen'])) {
            if ($src['oxygen'] === 'all' && OxygenCare::mayGive($user) && ($f = OxygenCare::forNurse($business_id, $user))) {
                $items[] = ['key' => $f['key'], 'kind' => 'fluids', 'group' => 'now', 'id' => $f['key'], 'icon' => 'fa-lungs', 'color' => $f['red'] ? '#b42318' : '#0e7490', 'title' => $f['title'], 'sub' => $f['names'],
                    'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => $f['url'], 'peek' => __('oxygen.title')];
            }
            if (OxygenCare::mayKeep($user) && ($f = OxygenCare::forKeeper($business_id))) {
                $items[] = ['key' => 'oxygenstock', 'kind' => 'fluids', 'group' => $f['red'] ? 'now' : 'unfinished', 'id' => 'oxygenstock', 'icon' => 'fa-lungs', 'color' => $f['red'] ? '#b42318' : '#b54708', 'title' => $f['title'], 'sub' => $f['sub'],
                    'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => url('oxygen/bottles'), 'peek' => __('oxygen.title'), 'snooze' => true];
            }
        }
        if (! empty($src['wardstock'])) {
            foreach (array_filter([WardStock::mayUse($user) ? WardStock::forNurse($business_id, $user) : null, WardStock::mayIssue($user) ? WardStock::forPharmacy($business_id) : null]) as $f) {
                $items[] = [
                    'key' => $f['key'], 'kind' => 'wardstock', 'group' => $f['urgent'] ? 'now' : 'progress', 'id' => $f['key'], 'icon' => 'fa-box-open', 'color' => $f['urgent'] ? '#b54708' : '#0e7490',
                    'title' => $f['title'], 'sub' => $f['sub'], 'action' => 'link', 'label' => __('wardstock.act_open'), 'url' => $f['url'], 'peek' => __('wardstock.act_peek'),
                    'snooze' => ! $f['urgent'],
                ];
            }
        }
        if (! empty($src['morgue_debts']) && ($f = BodyRelease::forBubble($user, (int) $business_id))) {
            $items[] = [
                'key' => $f['key'], 'kind' => 'morgue_debt', 'group' => 'unfinished', 'id' => $f['key'], 'icon' => 'fa-hand-holding-usd', 'color' => '#b54708',
                'title' => $f['title'], 'sub' => $f['sub'], 'action' => 'link', 'label' => __('morgue.al_open'), 'url' => $f['url'], 'peek' => __('morgue.al_peek'), 'snooze' => true,
            ];
        }
        if (! empty($src['theatre'])) {
            foreach (TheatreSafety::toPrepare($business_id, $user) as $b) {
                $items[] = [
                    'key' => 'opw'.$b->id, 'kind' => 'theatre', 'group' => 'now', 'id' => $b->id, 'icon' => 'fa-procedures', 'color' => $b->urgency === 'emergency' ? '#b42318' : '#0e7490',
                    'title' => __('theatre.al_prepare', ['name' => optional($b->patient)->name]),
                    'sub' => implode(' · ', array_filter([$b->scheduled_at->format($b->scheduled_at->isToday() ? 'H:i' : 'd/m H:i'), $b->procedure_name, optional(optional($b->admission)->ward)->name])),
                    'action' => 'link', 'label' => __('theatre.al_prepare_go'), 'url' => url('theatre/'.$b->id), 'peek' => __('theatre.al_prepare_peek'),
                ];
            }
        }
        foreach (array_merge(! empty($src['blood_ward']) ? BloodCare::forWard($business_id, $user) : [], ! empty($src['blood_bank']) ? BloodCare::forBank($business_id) : []) as $a) {
            $items[] = [
                'key' => $a['key'], 'kind' => 'blood', 'group' => 'now', 'id' => $a['key'], 'icon' => 'fa-tint', 'color' => $a['urgent'] ? '#b42318' : '#0e7490',
                'title' => $a['title'], 'sub' => $a['sub'], 'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => $a['url'], 'peek' => $a['title'],
            ];
        }
        foreach (! empty($src['registers']) ? Registers::alerts($business_id, $user) : [] as $a) {
            $items[] = [
                'key' => $a['key'], 'kind' => 'registers', 'group' => $a['urgent'] ? 'now' : 'progress', 'id' => $a['key'], 'icon' => 'fa-book-medical', 'color' => $a['urgent'] ? '#b42318' : '#0e7490',
                'title' => $a['title'], 'sub' => __('reg.menu'), 'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => $a['url'], 'peek' => $a['title'], 'snooze' => ! $a['urgent'],
            ];
        }
        foreach (! empty($src['acts']) ? ['dental' => DentalCare::alerts($business_id, $user), 'physio' => PhysioCare::alerts($business_id, $user), 'eye' => EyeCare::alerts($business_id, $user)] : [] as $k => $l) {
            foreach ($l as $a) {
                $items[] = [
                    'key' => $a['key'], 'kind' => 'acts', 'group' => $a['urgent'] ? 'now' : 'progress', 'id' => $a['key'], 'icon' => ['dental' => 'fa-tooth', 'physio' => 'fa-walking', 'eye' => 'fa-glasses'][$k], 'color' => $a['urgent'] ? '#b42318' : '#0e7490',
                    'title' => $a['title'], 'sub' => __($k.'.menu'), 'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => $a['url'], 'peek' => $a['title'], 'snooze' => ! $a['urgent'],
                ];
            }
        }
        foreach (! empty($src['referrals']) ? HospitalReferrals::alerts($business_id, $user) : [] as $a) {
            $items[] = [
                'key' => $a['key'], 'kind' => 'referrals', 'group' => $a['urgent'] ? 'now' : 'progress', 'id' => $a['key'], 'icon' => 'fa-ambulance', 'color' => $a['urgent'] ? '#b42318' : '#0e7490',
                'title' => $a['title'], 'sub' => __('refer.menu'), 'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => $a['url'], 'peek' => $a['title'], 'snooze' => ! $a['urgent'],
            ];
        }
        foreach (! empty($src['visiting']) ? VisitingDays::alerts($business_id) : [] as $a) {
            $items[] = [
                'key' => $a['key'], 'kind' => 'visiting', 'group' => $a['urgent'] ? 'now' : 'progress', 'id' => $a['key'], 'icon' => 'fa-user-md', 'color' => $a['urgent'] ? '#b42318' : '#0e7490',
                'title' => $a['title'], 'sub' => __('visiting.title'), 'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => $a['url'], 'peek' => $a['title'], 'snooze' => true,
            ];
        }
        foreach (! empty($src['campaigns']) ? Campaigns::alerts($business_id, $user) : [] as $a) {
            $items[] = [
                'key' => $a['key'], 'kind' => 'campaigns', 'group' => $a['urgent'] ? 'now' : 'progress', 'id' => $a['key'], 'icon' => 'fa-bullhorn', 'color' => $a['urgent'] ? '#b42318' : '#0e7490',
                'title' => $a['title'], 'sub' => __('campaign.menu'), 'action' => 'link', 'label' => __('wardcare.al_open'), 'url' => $a['url'], 'peek' => $a['title'], 'snooze' => ! $a['urgent'],
            ];
        }
        if (! empty($src['admit'])) {
            foreach (WardCare::toAdmit($business_id, 6) as $c) {
                $items[] = [
                    'key' => 'adm'.$c->id, 'kind' => 'admit', 'group' => 'now', 'id' => $c->id, 'icon' => 'fa-procedures', 'color' => '#6d28d9',
                    'title' => __('wardcare.al_admit', ['name' => optional($c->patient)->name]),
                    'sub' => trim(optional($c->consultedBy)->user_full_name).' · '.$c->created_at->format($c->created_at->isToday() ? 'H:i' : 'd/m H:i'),
                    'action' => 'link', 'label' => __('lang_v1.admit'),
                    'url' => WardCare::admitUrl($c), 'peek' => __('wardcare.al_peek_admit'),
                ];
            }
        }

        if (! empty($src['social'])) {
            $items = array_merge($items, SocialHelp::forBubble($user, $business_id));
        }

        if ($src['requests']) {
            $pending = $src['_pending'] ?? ClinicAppointments::pendingFor($business_id, $user);
            foreach (collect($pending['requests'] ?? [])->take(30)->all() as $r) {
                $ago = (int) ($r['minutes_ago'] ?? 0);
                $items[] = [
                    'key' => 'r'.$r['id'], 'kind' => 'request', 'group' => 'now', 'id' => $r['id'],
                    'icon' => 'fa-calendar-check', 'color' => '#7c3aed',
                    'title' => __('clinic.pr_one', ['name' => $r['patient']]),
                    'sub' => __('clinic.pr_sub', ['doctor' => $r['doctor'], 'date' => $r['date_label'] ?? $r['date'], 'time' => $r['start']])
                        .' · '.($ago < 1 ? __('clinic.pr_just_now') : __('clinic.pr_ago', ['n' => $ago])),
                    'tag' => ! empty($r['guest']) ? __('clinic.pr_guest') : null,
                    'action' => 'review', 'label' => __('clinic.pr_review'),
                    'peek' => __('clinic.act_new_request'),
                ];
            }
        }

        if ($src['waiting']) {
            $w = ClinicQueue::waitingFor($business_id, $user->id);
            $loud = empty($w['with_doctor']);
            foreach ($w['waiting'] as $i => $p) {
                $items[] = [
                    'key' => 'w'.$p['id'], 'kind' => 'waiting', 'group' => $loud ? 'now' : 'progress', 'id' => $p['id'],
                    'icon' => 'fa-user-clock', 'color' => '#d92d20',
                    'title' => __('clinic.wq_one', ['name' => $p['name']]),
                    'sub' => __('clinic.act_wait_sub', ['no' => $p['queue_no'], 'n' => $p['minutes']])
                        .(! $loud ? ' · '.__('clinic.wq_with_you', ['name' => implode(', ', $w['with_doctor'])]) : ''),
                    // the queue order is kept: the first one is called in from here, the others from the queue
                    'action' => $i === 0 ? 'call' : 'link',
                    'label' => $i === 0 ? __('clinic.act_call_in') : __('clinic.wq_open_queue'),
                    'url' => $i === 0 ? url('clinic/queue/'.$p['id'].'/start') : url('clinic/queue'),
                    'peek' => __('clinic.act_new_patient'),
                ];
            }
            if (! empty($w['unpaid'])) {
                $items[] = [
                    'key' => 'u', 'kind' => 'unpaid', 'group' => 'progress', 'icon' => 'fa-cash-register', 'color' => '#b54708',
                    'title' => __('clinic.act_unpaid', ['n' => $w['unpaid']]), 'sub' => __('clinic.act_unpaid_sub'),
                    'action' => 'link', 'label' => __('clinic.wq_open_queue'), 'url' => url('clinic/queue'),
                ];
            }
        }

        if ($src['resume']) {
            foreach (ClinicQueue::openConsultations($business_id, $user->id, 6) as $c) {
                $draft = $c['kind'] === 'draft';
                $items[] = [
                    'key' => 'c'.$c['visit_id'], 'kind' => 'resume', 'group' => 'unfinished', 'id' => $c['visit_id'],
                    'icon' => 'fa-stethoscope', 'color' => '#b54708',
                    'title' => __($draft ? 'clinic.rs_draft' : ($c['kind'] === 'procedure' ? 'procedures.rs_procedure' : 'clinic.rs_open')).' '.$c['name'],
                    'sub' => __($draft ? 'clinic.rs_saved_at' : 'clinic.rs_since', ['time' => $c['time']]),
                    'action' => 'link', 'label' => __('clinic.continue'), 'url' => $c['url'],
                ];
            }
        }

        // PosInnova: patients this doctor saw on earlier days without the system, still to record
        if ($src['waiting'] && $user->can('consultation.create')) {
            $n = ClinicQueue::notRecordedCount($business_id, $user->id);
            if ($n > 0) {
                $items[] = [
                    'key' => 'late', 'kind' => 'resume', 'group' => 'unfinished', 'icon' => 'fa-history', 'color' => '#b54708',
                    'title' => trans_choice('clinic.nr_act_t', $n, ['n' => $n]), 'sub' => __('clinic.nr_act_s'),
                    'action' => 'link', 'label' => __('clinic.nr_record'),
                    'url' => action([\App\Http\Controllers\ClinicQueueController::class, 'index']).'#cq_not_recorded', 'snooze' => true,
                ];
            }
        }

        // PosInnova: results this doctor still awaits from another facility (asked a week ago or more)
        if ($src['waiting'] && $user->can('consultation.create') && OutsideTests::available()) {
            $late = \App\ClinicOutsideTest::forBusiness($business_id)->where('status', 'awaited')->where('requested_by', $user->id)
                ->where('requested_at', '<=', now()->subDays(7))
                ->when(TissueCare::ready(), fn ($q) => $q->whereNotIn('id', \App\TissueSample::forBusiness($business_id)->whereNotNull('outside_test_id')->select('outside_test_id'))) // (they have their own day)
                ->count();
            if ($late > 0) {
                $items[] = [
                    'key' => 'out', 'kind' => 'resume', 'group' => 'unfinished', 'icon' => 'fa-vial', 'color' => '#b54708',
                    'title' => trans_choice('outside.act_title', $late, ['n' => $late]), 'sub' => __('outside.act_sub'),
                    'action' => 'link', 'label' => __('outside.act_open'), 'url' => url('clinic/outside-tests?mine=1'), 'snooze' => true,
                ];
            }
        }

        if (! empty($src['notify'])) {
            foreach (ClinicIcd10::toNotify($business_id, 10) as $d) {
                $items[] = [
                    'key' => 'n'.$d->id, 'kind' => 'notify', 'group' => 'now', 'id' => $d->id,
                    'icon' => 'fa-bullhorn', 'color' => '#b42318',
                    'title' => __('phealth.act_notify', ['disease' => __('phealth.mape_'.$d->mape), 'name' => $d->name]),
                    'sub' => $d->code.' · '.($d->certainty === 'suspected' ? __('phealth.dx_suspected') : __('phealth.dx_confirmed')).' · '.\Carbon::parse($d->diagnosed_at)->format('d/m H:i'),
                    'action' => 'link', 'label' => __('phealth.act_notify_open'),
                    'url' => action([\App\Http\Controllers\ConsultationController::class, 'show'], [$d->consultation_id]),
                    'peek' => __('phealth.act_notify_peek'),
                ];
            }
        }

        $needs = count(array_filter($items, fn ($i) => $i['group'] === 'now'));

        return ['items' => $items, 'needs' => $needs, 'total' => count($items)];
    }
}
