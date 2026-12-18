<?php

namespace App\Utils;

use App\ComaScore as Reading;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the coma score, with the pupils and a weak side.
 *
 * Glasgow (adults, children who talk): eyes 1-4, words 1-5, movement 1-6 = 3 to 15. Eyes swollen shut or a tube in the
 * throat: that part "could not be tested" (kept as 0) and there is no total, only the parts (E– V3 M5).
 * Blantyre (young children, cerebral malaria): eyes 0-1, cry 0-2, movement 0-2 = 0 to 5; 2 or less is a coma.
 * Offered first for a child under 5.
 *
 * Every reading is kept (the door, the visit's vitals, the consultation, the ward): the doctor is called when a patient
 * in our hands is first found deep (Glasgow 8 or less, Blantyre 2 or less), when the score falls (2 points of Glasgow,
 * 1 of Blantyre, or the movement 1 point) since the reading before (24 h), when a pupil stops reacting or a side
 * becomes weak. A patient who stays at the same low score does not call again at every reading.
 */
class ComaScore
{
    const SCALES = ['glasgow', 'blantyre'];

    /** score => word key, best first. 0 for Glasgow eyes and words: could not be tested. */
    const PARTS = [
        'glasgow' => ['eyes' => [4, 3, 2, 1, 0], 'words' => [5, 4, 3, 2, 1, 0], 'moves' => [6, 5, 4, 3, 2, 1]],
        'blantyre' => ['eyes' => [1, 0], 'words' => [2, 1, 0], 'moves' => [2, 1, 0]],
    ];

    const MAX = ['glasgow' => 15, 'blantyre' => 5];

    const PUPILS = ['reacts', 'slow', 'fixed'];

    const SIZES = ['equal', 'right_big', 'left_big'];

    const LIMBS = ['normal', 'weak_left', 'weak_right', 'weak_legs'];

    /** a fall that calls the doctor */
    const FALL = ['glasgow' => 2, 'blantyre' => 1];

    /** within this many hours, a reading is compared with the one before */
    const COMPARE_HOURS = 24;

    const ALERT_HOURS = 12;

    private static $ready;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('coma_scores');
    }

    /** Blantyre first for a child under 5. */
    public static function scaleFor($date_of_birth): string
    {
        return $date_of_birth && Carbon::parse($date_of_birth)->age < 5 ? 'blantyre' : 'glasgow';
    }

    /**
     * What the picker sent ($p = prefix of its fields, "gcs_"): null when nothing was given, else the reading's fields.
     * $err gets the words of what is wrong.
     */
    public static function read(array $in, ?string &$err, string $p = 'gcs_'): ?array
    {
        $err = null;
        $scale = in_array($in[$p.'scale'] ?? '', self::SCALES, true) ? $in[$p.'scale'] : 'glasgow';
        $k = $scale === 'blantyre' ? 'b' : 'g';
        $d = ['scale' => $scale];
        $given = 0;
        foreach (self::PARTS[$scale] as $part => $allowed) {
            $raw = $in[$p.$k.'_'.$part] ?? null;
            if ($raw === null || $raw === '') {
                $d[$part] = null;

                continue;
            }
            if (! is_numeric($raw) || ! in_array((int) $raw, $allowed, true)) {
                $err = __('coma.err_value');

                return null;
            }
            $d[$part] = (int) $raw;
            $given++;
        }
        foreach (['pupil_r' => self::PUPILS, 'pupil_l' => self::PUPILS, 'pupil_size' => self::SIZES, 'limbs' => self::LIMBS] as $f => $allowed) {
            $v = $in[$p.$f] ?? null;
            $d[$f] = in_array($v, $allowed, true) ? $v : null;
        }
        if ($given && $given < 3) {
            $err = __('coma.err_all_three');

            return null;
        }
        if (! $given && ! $d['pupil_r'] && ! $d['pupil_l'] && ! $d['pupil_size'] && ! $d['limbs']) {
            return null;
        }
        $d['total'] = $given ? self::total($scale, $d['eyes'], $d['words'], $d['moves']) : null;

        return $d;
    }

    public static function total(string $scale, $e, $v, $m): ?int
    {
        if ($e === null || $v === null || $m === null) {
            return null;
        }
        if ($scale === 'glasgow' && ((int) $e === 0 || (int) $v === 0)) {
            return null; // a part could not be tested
        }

        return (int) $e + (int) $v + (int) $m;
    }

    /** Was the score itself given (not only the pupils)? */
    public static function scored($r): bool
    {
        return $r && $r->eyes !== null && $r->words !== null && $r->moves !== null;
    }

    /** Deep: Glasgow 8 or less, Blantyre 2 or less. */
    public static function deep($r): bool
    {
        if (! $r || $r->total === null) {
            // Glasgow without a total: movement alone tells (bending or worse)
            return $r && $r->scale === 'glasgow' && $r->moves !== null && (int) $r->moves <= 3;
        }

        return $r->scale === 'blantyre' ? (int) $r->total <= 2 : (int) $r->total <= 8;
    }

    /** severe | moderate | mild (Glasgow), coma | drowsy | normal (Blantyre), or null. */
    public static function band($r): ?string
    {
        if (! $r || $r->total === null) {
            return self::deep($r) ? ($r->scale === 'blantyre' ? 'coma' : 'severe') : null;
        }
        $t = (int) $r->total;
        if ($r->scale === 'blantyre') {
            return $t <= 2 ? 'coma' : ($t <= 4 ? 'drowsy' : 'normal');
        }

        return $t <= 8 ? 'severe' : ($t <= 12 ? 'moderate' : 'mild');
    }

    /** colour of the band: red, orange, green */
    public static function colour($r): string
    {
        $b = self::band($r);

        return in_array($b, ['severe', 'coma'], true) ? '#b42318' : (in_array($b, ['moderate', 'drowsy'], true) ? '#b54708' : ($b ? '#067647' : '#475467'));
    }

    /** "9/15" or "E– V3 M5" or "" (pupils only). */
    public static function short($r): string
    {
        if (! self::scored($r)) {
            return '';
        }
        if ($r->total !== null) {
            return $r->total.'/'.self::MAX[$r->scale];
        }

        return self::parts($r);
    }

    /** "E2 V3 M4" (Glasgow, – where it could not be tested) or "E0 V1 M1" (Blantyre). */
    public static function parts($r): string
    {
        $g = $r->scale === 'glasgow';
        $one = fn ($l, $v) => $l.(($g && (int) $v === 0 && $l !== 'M') ? '–' : (int) $v);

        return $one('E', $r->eyes).' '.$one('V', $r->words).' '.$one('M', $r->moves);
    }

    /** "Glasgow 9/15 (E2 V3 M4) · pupils: right reacts, left fixed, right bigger · weak left side". */
    public static function line($r): string
    {
        if (! $r) {
            return '';
        }
        $out = [];
        if (self::scored($r)) {
            $name = __('coma.scale_'.$r->scale);
            $out[] = $r->total !== null ? $name.' '.$r->total.'/'.self::MAX[$r->scale].' ('.self::parts($r).')'
                : $name.' '.self::parts($r).' ('.__('coma.not_tested_total').')';
        }
        if ($p = self::pupilsLine($r)) {
            $out[] = $p;
        }
        if ($r->limbs && $r->limbs !== 'normal') {
            $out[] = __('coma.limbs_'.$r->limbs);
        }

        return implode(' · ', $out);
    }

    public static function pupilsLine($r): string
    {
        $p = [];
        if ($r->pupil_r) {
            $p[] = __('coma.right').' '.__('coma.pupil_'.$r->pupil_r);
        }
        if ($r->pupil_l) {
            $p[] = __('coma.left').' '.__('coma.pupil_'.$r->pupil_l);
        }
        if ($r->pupil_size && $r->pupil_size !== 'equal') {
            $p[] = __('coma.size_'.$r->pupil_size);
        }

        return $p ? __('coma.pupils').': '.implode(', ', $p) : '';
    }

    /**
     * Records a reading. $links: visit_id, admission_id, consultation_id, nursing_vital_id, theatre_booking_id.
     */
    public static function record($business_id, $contact_id, array $d, array $links, $user_id, $at = null): Reading
    {
        return Reading::create(array_intersect_key($d, array_flip(['scale', 'eyes', 'words', 'moves', 'total', 'pupil_r', 'pupil_l', 'pupil_size', 'limbs'])) + [
            'business_id' => $business_id, 'contact_id' => $contact_id,
            'visit_id' => $links['visit_id'] ?? null, 'admission_id' => $links['admission_id'] ?? null,
            'consultation_id' => $links['consultation_id'] ?? null, 'nursing_vital_id' => $links['nursing_vital_id'] ?? null,
            'observed_at' => $at ?: now(), 'recorded_by' => $user_id,
        ] + (isset($links['theatre_booking_id']) ? ['theatre_booking_id' => $links['theatre_booking_id']] : []));
    }

    /**
     * The doctor's reading in a consultation: one per consultation, changed when the consultation is continued,
     * taken away when the doctor clears it.
     */
    public static function forConsultation($consultation, ?array $d, $user_id): ?Reading
    {
        if (! self::ready()) {
            return null;
        }
        $have = Reading::where('business_id', $consultation->business_id)->where('consultation_id', $consultation->id)->first();
        if (! $d) {
            if ($have) {
                $have->delete();
            }

            return null;
        }
        $fields = array_intersect_key($d, array_flip(['scale', 'eyes', 'words', 'moves', 'total', 'pupil_r', 'pupil_l', 'pupil_size', 'limbs']));
        if ($have) {
            $have->fill($fields);
            if ($have->isDirty()) {
                $have->recorded_by = $user_id;
                $have->observed_at = now();
                $have->save();
            }

            return $have;
        }

        return self::record($consultation->business_id, $consultation->contact_id, $d, ['visit_id' => $consultation->visit_id, 'consultation_id' => $consultation->id], $user_id);
    }

    /** The reading before this one, for the same patient, within 24 h (also for one not kept yet). */
    public static function before(Reading $r): ?Reading
    {
        return Reading::where('business_id', $r->business_id)->where('contact_id', $r->contact_id)
            ->where(fn ($q) => $r->id ? $q->where('observed_at', '<', $r->observed_at)->orWhere(fn ($w) => $w->where('observed_at', $r->observed_at)->where('id', '<', $r->id))
                : $q->where('observed_at', '<', $r->observed_at)) // not kept yet (asked before saving): what came before it
            ->where('observed_at', '>=', $r->observed_at->copy()->subHours(self::COMPARE_HOURS))
            ->orderByDesc('observed_at')->orderByDesc('id')->first();
    }

    /**
     * What is worrying in this reading, compared with the one before: [code => words]. Codes: deep, fell, pupil, side.
     */
    public static function worries($r, $before = null): array
    {
        $out = [];
        $same = $before && $before->scale === $r->scale;
        if (self::deep($r) && ! ($same && self::deep($before))) {
            $out['deep'] = __('coma.w_deep', ['score' => self::short($r)]);
        }
        if ($same && self::scored($r) && self::scored($before)) {
            if ($r->total !== null && $before->total !== null && (int) $before->total - (int) $r->total >= self::FALL[$r->scale]) {
                $out['fell'] = __('coma.w_fell', ['from' => $before->total, 'to' => $r->total]);
            } elseif ($r->scale === 'glasgow' && (int) $before->moves - (int) $r->moves >= 1) {
                $out['fell'] = __('coma.w_moves', ['from' => 'M'.$before->moves, 'to' => 'M'.$r->moves]);
            }
        }
        foreach (['pupil_r' => 'right', 'pupil_l' => 'left'] as $f => $side) {
            if ($r->{$f} === 'fixed' && ! ($before && $before->{$f} === 'fixed')) {
                $out['pupil'] = __('coma.w_pupil', ['side' => __('coma.'.$side.'_lower')]);
            }
        }
        if ($r->pupil_size && $r->pupil_size !== 'equal' && ! ($before && $before->pupil_size === $r->pupil_size) && ! isset($out['pupil'])) {
            $out['pupil'] = __('coma.w_unequal', ['what' => mb_strtolower(__('coma.size_'.$r->pupil_size))]);
        }
        if (in_array($r->limbs, ['weak_left', 'weak_right', 'weak_legs'], true) && ! ($before && $before->limbs === $r->limbs)) {
            $out['side'] = __('coma.w_side', ['what' => mb_strtolower(__('coma.limbs_'.$r->limbs))]);
        }

        return $out;
    }

    /** The words the nurse sees after saving: "Tell the doctor now: …", or null. */
    public static function tellNow(Reading $r): ?string
    {
        $w = self::worries($r, self::before($r));

        return $w ? __('coma.tell_now', ['what' => implode(' · ', $w)]) : null;
    }

    /** The latest reading of a visit (the door, the vitals, the consultation). */
    public static function latestForVisit($visit_id): ?Reading
    {
        return self::ready() && $visit_id ? Reading::where('visit_id', $visit_id)->orderByDesc('observed_at')->orderByDesc('id')->first() : null;
    }

    /** The patient's latest reading since $hours ago (for the consultation: the door's or the ward's). */
    public static function latestFor($business_id, $contact_id, $hours = 12): ?Reading
    {
        return self::ready() ? Reading::where('business_id', $business_id)->where('contact_id', $contact_id)
            ->where('observed_at', '>=', now()->subHours($hours))->orderByDesc('observed_at')->orderByDesc('id')->first() : null;
    }

    /** Readings of a stay (and of the visit it came from), oldest first. */
    public static function forStay($admission)
    {
        if (! self::ready()) {
            return collect();
        }

        return Reading::where('business_id', $admission->business_id)->where('contact_id', $admission->contact_id)
            ->where(fn ($q) => $q->where('admission_id', $admission->id)->when($admission->visit_id, fn ($w) => $w->orWhere('visit_id', $admission->visit_id)))
            ->with('recordedBy')->orderBy('observed_at')->orderBy('id')->get();
    }

    /** [readings] of the patient's own visit, oldest first. */
    public static function forVisit($visit_id)
    {
        return self::ready() && $visit_id ? Reading::where('visit_id', $visit_id)->with('recordedBy')->orderBy('observed_at')->orderBy('id')->get() : collect();
    }

    /**
     * For the doctor's alerts (WardCare::forDoctor): the latest reading of each patient in our hands (in a bed, or an
     * emergency still open) whose doctor is this one or nobody, when it worries.
     */
    public static function forDoctor($business_id, $user_id, $seen): array
    {
        if (! self::ready()) {
            return [];
        }
        $last = DB::table('coma_scores')->select(DB::raw('MAX(id) as id'))->where('business_id', $business_id)
            ->where('observed_at', '>=', now()->subHours(self::ALERT_HOURS))->groupBy('contact_id');
        $rows = Reading::joinSub($last, 'x', 'x.id', '=', 'coma_scores.id')->with('patient')->get(['coma_scores.*']);
        $out = [];
        foreach ($rows as $r) {
            $key = 'gcs'.$r->id;
            if (isset($seen[$key])) {
                continue;
            }
            $where = self::inOurHands($business_id, $r, $user_id);
            if (! $where) {
                continue;
            }
            $w = self::worries($r, self::before($r));
            if (! $w) {
                continue;
            }
            $out[] = ['key' => $key, 'kind' => 'coma', 'urgent' => true, 'icon' => 'fa-brain',
                'title' => __('coma.al_title', ['name' => optional($r->patient)->name]),
                'sub' => implode(' · ', $w).' · '.$where.' · '.$r->observed_at->format('H:i')];
        }

        return $out;
    }

    /** Where the patient is (ward name, "Emergency"), when in a bed or an open emergency and this doctor answers; else null. */
    private static function inOurHands($business_id, Reading $r, $user_id): ?string
    {
        $stay = DB::table('admissions as a')->leftJoin('wards as w', 'w.id', '=', 'a.ward_id')->leftJoin('visits as v', 'v.id', '=', 'a.visit_id')
            ->where('a.business_id', $business_id)->where('a.contact_id', $r->contact_id)->where('a.status', 'active')->whereNull('a.deleted_at')
            ->select('a.admitting_doctor_id', 'v.doctor_id', 'w.name')->first();
        if ($stay) {
            $mine = (! $stay->admitting_doctor_id && ! $stay->doctor_id) || (int) $stay->admitting_doctor_id === (int) $user_id || (int) $stay->doctor_id === (int) $user_id;

            return $mine ? ($stay->name ?: __('coma.in_bed')) : null;
        }
        $visit = DB::table('visits')->where('business_id', $business_id)->where('contact_id', $r->contact_id)->where('type', 'emergency')
            ->where('status', 'open')->whereNull('deleted_at')->orderByDesc('id')->first(['doctor_id']);
        if ($visit && (! $visit->doctor_id || (int) $visit->doctor_id === (int) $user_id)) {
            return __('coma.in_emergency');
        }

        return null;
    }

    /** Where an alert leads: the stay's vital signs, or the visit. */
    public static function openUrl($business_id, $id): ?string
    {
        $r = Reading::where('business_id', $business_id)->find($id);
        if (! $r) {
            return null;
        }
        $stay = DB::table('admissions')->where('business_id', $business_id)->where('contact_id', $r->contact_id)->where('status', 'active')->whereNull('deleted_at')->value('id');
        if ($stay) {
            return url('admissions/'.$stay).'#adm_vitals';
        }
        $visit = $r->visit_id ?: DB::table('visits')->where('business_id', $business_id)->where('contact_id', $r->contact_id)->orderByDesc('id')->value('id');

        return $visit ? url('visits/'.$visit) : null;
    }

    /** The picker's starting values from a reading (or the old input after a refusal). */
    public static function values($r): array
    {
        if (! $r) {
            return [];
        }
        $k = $r->scale === 'blantyre' ? 'b' : 'g';

        return ['scale' => $r->scale, $k.'_eyes' => $r->eyes, $k.'_words' => $r->words, $k.'_moves' => $r->moves,
            'pupil_r' => $r->pupil_r, 'pupil_l' => $r->pupil_l, 'pupil_size' => $r->pupil_size, 'limbs' => $r->limbs];
    }
}
