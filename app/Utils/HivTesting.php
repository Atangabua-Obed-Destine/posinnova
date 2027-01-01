<?php

namespace App\Utils;

use App\Contact;
use App\HivTest;
use App\Utils\Registers as R;
use App\Utils\TheatreException as Stop;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: the register of HIV tests. It fills itself from the laboratory's results; a test done in the ward,
 * at the antenatal clinic or for somebody who gives no name is written here.
 *
 * Positive only after three tests that are all positive, one after the other (the national rule with three tests). When
 * they do not agree: not clear, and tested again 14 days later. A result counts as told only when somebody wrote it.
 */
class HivTesting
{
    const POINTS = ['opd', 'ward', 'emergency', 'anc', 'labour', 'after_birth', 'tb', 'sti', 'asked', 'partner', 'exposure', 'child'];

    const RESULTS = ['neg', 'pos', 'unclear'];

    /** At a health campaign (App\Utils\Campaigns): the place, and a first test that reacts, to be confirmed: never called positive. */
    const AWAY = 'campaign';

    const TO_CONFIRM = 'react';

    // ------------------------------------------------------------------ from the laboratory

    const LAB = [
        'hiv' => ['codes' => ['HIV', 'HIV-CONF'], 'yes' => '/\b(hiv|vih|rvd|s[ée]rologie r[ée]tro\w*|retroviral)\b/iu', 'no' => '/viral load|charge virale|\bpcr\b|\bcd4\b/iu', 'like' => ['hiv', 'vih', 'rvd', 'retro', 'rétro']],
        'vl' => ['codes' => [], 'yes' => '/viral load|charge virale/iu', 'no' => '/hepat|h[ée]pat|hbv|hcv|vhb|vhc/iu', 'like' => ['viral load', 'charge virale']],
        'cd4' => ['codes' => [], 'yes' => '/\bcd4\b/iu', 'no' => '/%|percent|pourcent/iu', 'like' => ['cd4']],
        'sputum' => ['codes' => ['AFB'], 'yes' => '/\bafb\b|\bbk\b|\bbaar\b|ziehl|crachat|sputum/iu', 'no' => '/xpert|culture|antibio|gram\b/iu', 'like' => ['afb', 'bk', 'baar', 'ziehl', 'crachat', 'sputum']],
        'xpert' => ['codes' => ['XPERT'], 'yes' => '/xpert/iu', 'no' => '/covid|\bhiv\b|\bvih\b|hcv|hbv|viral/iu', 'like' => ['xpert']],
        'pcr' => ['codes' => [], 'yes' => '/\bpcr\b.*(hiv|vih)|(hiv|vih).*\bpcr\b|dna pcr|early infant/iu', 'no' => '/viral load|charge virale/iu', 'like' => ['pcr', 'early infant']],
        'hbelec' => ['codes' => ['HBELEC'], 'yes' => '/[ée]lectropho.*(h[ée]moglobin|\bhb\b)|(h[ée]moglobin|\bhb\b).*[ée]lectropho|genotyp|g[ée]notyp/iu', 'no' => '/prot[ée]in|hcv|hbv|\bhiv\b|\bvih\b|viral/iu', 'like' => ['lectropho', 'enotyp']],
    ];

    /** The results the laboratory gave for one kind of test: [line_id, contact_id, on, text, visit_id, consultation_id, by]. */
    public static function labLines($business_id, string $kind, Carbon $since, ?array $contacts = null)
    {
        $k = self::LAB[$kind];
        $shared = SharedTests::available();
        $q = DB::table('lab_request_lines as l')->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')->leftJoin('lab_tests as t', 't.id', '=', 'l.lab_test_id')
            ->where('r.business_id', $business_id)->whereNull('r.deleted_at')->whereNotNull('l.result_value')->where('l.result_value', '!=', '')
            ->where(fn ($w) => $w->where('l.resulted_at', '>=', $since)->orWhere(fn ($x) => $x->whereNull('l.resulted_at')->where('r.created_at', '>=', $since)))
            ->when($contacts !== null, fn ($w) => $w->whereIn('r.contact_id', $contacts))
            ->where(function ($w) use ($k, $shared) {
                foreach ($k['like'] as $x) {
                    $w->orWhere('l.test_name', 'like', '%'.$x.'%')->orWhere('t.code', 'like', '%'.$x.'%');
                }
                if ($shared && $k['codes']) {
                    $w->orWhereIn('t.shared_id', DB::table('shared_lab_tests')->whereIn('code', $k['codes'])->select('id'));
                }
            })->orderBy('l.id')
            ->get(['l.id', 'l.test_name', 'l.result_value', 'l.resulted_at', 'l.resulted_by', 'r.contact_id', 'r.visit_id', 'r.created_at', 't.code', 't.shared_id']);
        $codes = $shared && $k['codes'] ? DB::table('shared_lab_tests')->whereIn('code', $k['codes'])->pluck('id')->all() : [];

        return $q->filter(fn ($l) => ($l->shared_id && in_array($l->shared_id, $codes)) || (preg_match($k['yes'], $l->test_name.' '.$l->code) && ! preg_match($k['no'], $l->test_name)))
            ->map(fn ($l) => (object) ['id' => (int) $l->id, 'contact_id' => (int) $l->contact_id, 'on' => Carbon::parse($l->resulted_at ?: $l->created_at)->startOfDay(), 'text' => trim(strip_tags((string) $l->result_value)), 'visit_id' => $l->visit_id, 'by' => $l->resulted_by])->values();
    }

    /** "Négatif", "Non réactif", "Not detected" → neg; "Positive", "Réactif" → pos; null when it does not say. */
    public static function sign(string $t): ?string
    {
        $t = mb_strtolower(trim($t));
        if (preg_match('/\bneg|\bnég|non[ -]?r[ée]act|not (detected|reactive)|non[ -]?d[ée]tect|absen|^(-|nr|0)$/u', $t)) {
            return 'neg';
        }

        return preg_match('/\bpos|r[ée]act|detected|d[ée]tect|pr[ée]sen|^\+|^r$/u', $t) ? 'pos' : null;
    }

    /** Is this a test for HIV? (its result is not shown on the patient's own pages) */
    public static function isHiv(?string $name): bool
    {
        return $name && preg_match('/\b(hiv|vih)\b/iu', $name);
    }

    /** The tests of the laboratory come into the register by themselves. */
    public static function sync($business_id): int
    {
        $new = 0;
        $lines = self::labLines($business_id, 'hiv', now()->subDays(120));
        if ($lines->isEmpty()) {
            return 0;
        }
        $had = HivTest::forBusiness($business_id)->whereIn('lab_line_id', $lines->pluck('id'))->get()->keyBy('lab_line_id');
        foreach ($lines as $l) {
            $result = self::sign($l->text) ?: 'unclear';
            if ($row = $had->get($l->id)) {
                if ($row->result !== $result && ! $row->t1 && ! $row->voided_at) {   // put right in the laboratory
                    $row->update(['result' => $result, 'told_on' => null, 'told_by' => null]);
                }
                continue;
            }
            $near = HivTest::forBusiness($business_id)->valid()->where('contact_id', $l->contact_id)->whereBetween('tested_on', [$l->on->copy()->subDays(3)->toDateString(), $l->on->copy()->addDays(3)->toDateString()])->orderByDesc('id')->first();
            if ($near) {   // the confirmation of the same day, or a test already written by hand: one line, not two
                if (! $near->lab_line_id) {
                    $near->update(['lab_line_id' => $l->id]);
                } elseif ($near->lab_line_id < $l->id && ! $near->t1) {
                    $near->update(['lab_line_id' => $l->id] + ($near->result !== $result ? ['result' => $result, 'told_on' => null, 'told_by' => null] : []));
                }
                continue;
            }
            $c = Contact::with('patientDetails')->find($l->contact_id);
            $again = $result === 'unclear' ? $l->on->copy()->addDays(14)->toDateString() : null;
            try {
                HivTest::create(['business_id' => $business_id, 'contact_id' => $l->contact_id, 'sex' => R::sex($c), 'age' => R::age($c, $l->on), 'tested_on' => $l->on->toDateString(), 'point' => self::pointOf($business_id, $l), 'result' => $result, 'again_on' => $again, 'lab_line_id' => $l->id, 'created_by' => $l->by]);
                $new++;
            } catch (\Illuminate\Database\QueryException $e) {
                // somebody else opened the page at the same moment
            }
        }

        return $new;
    }

    /** Where the person was when the test was asked. */
    protected static function pointOf($business_id, $l): string
    {
        $type = $l->visit_id ? DB::table('visits')->where('id', $l->visit_id)->value('type') : null;
        if ($type === 'emergency') {
            return 'emergency';
        }
        if (DB::table('antenatal_records')->where('business_id', $business_id)->where('contact_id', $l->contact_id)->whereNull('deleted_at')->where('status', 'active')->exists()) {
            return 'anc';
        }
        if (DB::table('admissions')->where('business_id', $business_id)->where('contact_id', $l->contact_id)->whereNull('deleted_at')->where('admission_date', '<=', $l->on->copy()->endOfDay())->where(fn ($w) => $w->whereNull('discharge_date')->orWhere('discharge_date', '>=', $l->on))->exists()) {
            return 'ward';
        }

        return 'opd';
    }

    // ------------------------------------------------------------------ written by hand

    /** What the three tests say together; null when they are not finished. */
    public static function reading(?string $t1, ?string $t2, ?string $t3): ?string
    {
        if ($t1 === 'neg') {
            return 'neg';
        }
        if ($t1 !== 'pos' || ! $t2) {
            return null;
        }
        if ($t2 === 'neg') {
            return 'unclear';
        }

        return $t3 ? ($t3 === 'pos' ? 'pos' : 'unclear') : null;
    }

    public static function record($business_id, array $in, $user_id): HivTest
    {
        $err = $ask = [];
        $who = R::one($in, 'who', ['patient', 'code']);
        $p = $who === 'patient' ? R::patient($business_id, $in['contact_id'] ?? null) : null;
        $code = $who === 'code' ? R::text($in, 'code', 40) : null;
        if (! $who) {
            $err['who'] = __('theatre.e_answer');
        } elseif ($who === 'patient' && ! $p) {
            $err['contact_id'] = __('reg.e_patient');
        } elseif ($who === 'code' && ! $code) {
            $err['code'] = __('reg.e_code');
        }
        $on = R::past($in, 'tested_on', $err, true, $p ? R::born($p) : null);
        $point = R::one($in, 'point', self::POINTS);
        if (! $point) {
            $err['point'] = __('theatre.e_answer');
        }
        $t = [];
        foreach (['t1', 't2', 't3'] as $k) {
            $t[$k] = R::one($in, $k, ['neg', 'pos']);
        }
        if ($t['t1'] === 'neg') {
            $t['t2'] = $t['t3'] = null;   // nothing is done after a first negative test
        }
        $result = R::one($in, 'result', self::RESULTS);
        if (! $result) {
            $err['result'] = __('reg.e_result');
        }
        $told = null;
        if (! empty($in['told'])) {
            $told = R::past($in, 'told_on', $err, false, $on) ?: (empty($err['told_on']) ? today() : null);
        }
        $again = R::coming($in, 'again_on', $err, $on);
        $sex = $p ? R::sex($p) : R::one($in, 'sex', ['M', 'F']);
        $age = $p ? R::age($p, $on) : R::amount($in, 'age', 0, 110, $err);
        if ($err) {
            throw Stop::items($err);
        }
        $says = self::reading($t['t1'], $t['t2'], $t['t3']);
        if ($result === 'pos' && $says !== 'pos') {
            $ask[] = __('reg.q_not_three');
        } elseif ($says && $says !== $result) {
            $ask[] = __('reg.q_reading', ['tests' => __('reg.r_'.$says), 'result' => __('reg.r_'.$result)]);
        }
        if ($result === 'pos' && $age !== null && $p && R::born($p) && R::born($p)->diffInMonths($on) < 18) {
            $ask[] = __('reg.q_under_18m');
        }
        if ($p && HivTest::forBusiness($business_id)->valid()->where('contact_id', $p->id)->whereDate('tested_on', $on->toDateString())->exists()) {
            $ask[] = __('reg.q_same_day_test', ['name' => $p->name]);
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }
        if ($result === 'unclear' && ! $again) {
            $again = $on->copy()->addDays(14);
        }

        return HivTest::create(['business_id' => $business_id, 'contact_id' => optional($p)->id, 'code' => $code, 'sex' => $sex, 'age' => $age, 'tested_on' => $on, 'point' => $point, 'result' => $result, 'told_on' => $told, 'told_by' => $told ? $user_id : null,
            'again_on' => $again, 'note' => R::text($in, 'note', 250), 'created_by' => $user_id, ] + $t);
    }

    public static function find($business_id, $id): HivTest
    {
        return HivTest::forBusiness($business_id)->with('patient.patientDetails')->findOrFail($id);
    }

    public static function told(HivTest $t, $user_id): void
    {
        $t->update(['told_on' => today(), 'told_by' => $user_id]);
    }

    public static function void(HivTest $t, array $in, $user_id): void
    {
        $why = R::text($in, 'void_reason', 190);
        if (mb_strlen((string) $why) < 4) {
            throw Stop::items(['void_reason' => __('theatre.e_why_words')]);
        }
        $t->update(['voided_at' => now(), 'voided_by' => $user_id, 'void_reason' => $why]);
    }

    // ------------------------------------------------------------------ the register

    /** Positive or not clear, and nobody has spoken to the person yet. */
    public static function toTell($business_id)
    {
        return HivTest::forBusiness($business_id)->valid()->whereNotNull('contact_id')->whereNull('told_on')->where('result', '!=', 'neg')->where('tested_on', '>=', today()->subDays(120)->toDateString())
            ->whereDoesntHave('patient.patientDetails', fn ($q) => $q->whereNotNull('deceased_at'));
    }

    /** Not clear: the day to test again has come, and they have not been tested since. */
    public static function again($business_id)
    {
        return HivTest::forBusiness($business_id)->valid()->whereNotNull('contact_id')->whereNotNull('again_on')->where('again_on', '<=', today()->toDateString())->where('again_on', '>=', today()->subDays(180)->toDateString())
            ->with('patient.patientDetails')->orderBy('again_on')->get()
            ->filter(fn ($t) => ! R::dead($t->patient) && ! HivTest::forBusiness($business_id)->valid()->where('contact_id', $t->contact_id)->where('tested_on', '>', $t->tested_on->toDateString())->exists());
    }

    public static function page($business_id, array $f)
    {
        return HivTest::forBusiness($business_id)->with(['patient.patientDetails', 'by'])
            ->when($f['result'] ?? null, fn ($q, $x) => $q->where('result', $x))->when($f['point'] ?? null, fn ($q, $x) => $q->where('point', $x))
            ->when(trim((string) ($f['q'] ?? '')), fn ($q, $x) => $q->where(fn ($w) => $w->where('code', 'like', "%$x%")->orWhereHas('patient', fn ($c) => $c->where('name', 'like', "%$x%"))))
            ->when($f['from'] ?? null, fn ($q, $x) => $q->where('tested_on', '>=', $x))->when($f['to'] ?? null, fn ($q, $x) => $q->where('tested_on', '<=', $x))
            ->orderByDesc('tested_on')->orderByDesc('id');
    }

    /** The numbers of a period, without names. */
    public static function figures($business_id, Carbon $from, Carbon $to): array
    {
        $l = HivTest::forBusiness($business_id)->valid()->whereBetween('tested_on', [$from->toDateString(), $to->toDateString()])->get();
        $group = fn ($t) => $t->age === null ? 'no_age' : ($t->age < 15 ? 'a0' : ($t->age < 25 ? 'a15' : ($t->age < 50 ? 'a25' : 'a50')));
        $line = fn ($s) => ['all' => $s->count(), 'pos' => $s->where('result', 'pos')->count(), 'told' => $s->whereNotNull('told_on')->count()];

        return $line($l) + ['unclear' => $l->where('result', 'unclear')->count(), 'react' => $l->where('result', self::TO_CONFIRM)->count(), 'points' => collect(array_merge(self::POINTS, [self::AWAY]))->mapWithKeys(fn ($p) => [$p => $line($l->where('point', $p))])->filter(fn ($x) => $x['all']),
            'ages' => collect(['a0', 'a15', 'a25', 'a50', 'no_age'])->mapWithKeys(fn ($a) => [$a => ['M' => $line($l->filter(fn ($t) => $group($t) === $a && $t->sex === 'M')), 'F' => $line($l->filter(fn ($t) => $group($t) === $a && $t->sex === 'F')), 'U' => $line($l->filter(fn ($t) => $group($t) === $a && ! $t->sex))]])->filter(fn ($x) => $x['M']['all'] + $x['F']['all'] + $x['U']['all']), ];
    }
}
