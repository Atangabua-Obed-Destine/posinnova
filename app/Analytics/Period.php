<?php

namespace App\Analytics;

use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * PosInnova dashboards: the dates a dashboard covers, the dates it is compared with, and how the time axis is cut
 * (by hour for one day, by day up to a month, by week up to four months, else by month).
 */
class Period
{
    const PRESETS = ['today', 'yesterday', 'this_week', 'this_month', 'last_month', 'this_quarter', 'this_year', 'last_year', 'custom'];

    const COMPARES = ['previous', 'last_year', 'none'];

    /** @var Carbon */
    public $start;

    /** @var Carbon */
    public $end;

    /** @var Carbon|null */
    public $cstart;

    /** @var Carbon|null */
    public $cend;

    public $preset;

    public $compare;

    public $by;

    public function __construct(Carbon $start, Carbon $end, $preset = 'custom', $compare = 'previous')
    {
        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }
        if ($start->diffInDays($end) > 1100) { // at most 3 years at a time
            $start = $end->copy()->subDays(1100);
        }
        $this->start = $start->copy()->startOfDay();
        $this->end = $end->copy()->startOfDay();
        $this->preset = $preset;
        $this->compare = in_array($compare, self::COMPARES, true) ? $compare : 'previous';
        $days = $this->days();
        $this->by = $days <= 2 ? 'hour' : ($days <= 31 ? 'day' : ($days <= 124 ? 'week' : 'month'));
        [$this->cstart, $this->cend] = $this->comparedWith();
    }

    public static function fromRequest(Request $request, Carbon $today = null)
    {
        $t = ($today ?: Carbon::today())->copy();
        $preset = (string) $request->input('period', 'this_month');
        $preset = in_array($preset, self::PRESETS, true) ? $preset : 'this_month';
        $compare = (string) $request->input('compare', 'previous');
        if ($preset === 'custom') {
            try {
                $s = Carbon::parse((string) $request->input('start'));
                $e = Carbon::parse((string) $request->input('end'));
            } catch (\Throwable $ex) {
                return self::preset('this_month', $compare, $t);
            }

            return new self($s, $e, 'custom', $compare);
        }

        return self::preset($preset, $compare, $t);
    }

    public static function preset($preset, $compare = 'previous', Carbon $today = null)
    {
        $t = ($today ?: Carbon::today())->copy();
        $q = (int) ceil($t->month / 3);
        $qs = Carbon::create($t->year, ($q - 1) * 3 + 1, 1);
        switch ($preset) {
            case 'today': return new self($t->copy(), $t->copy(), $preset, $compare);
            case 'yesterday': return new self($t->copy()->subDay(), $t->copy()->subDay(), $preset, $compare);
            case 'this_week': return new self($t->copy()->startOfWeek(), $t->copy(), $preset, $compare);
            case 'last_month': return new self($t->copy()->subMonthNoOverflow()->startOfMonth(), $t->copy()->subMonthNoOverflow()->endOfMonth(), $preset, $compare);
            case 'this_quarter': return new self($qs, $t->copy(), $preset, $compare);
            case 'this_year': return new self($t->copy()->startOfYear(), $t->copy(), $preset, $compare);
            case 'last_year': return new self($t->copy()->subYear()->startOfYear(), $t->copy()->subYear()->endOfYear(), $preset, $compare);
            default: return new self($t->copy()->startOfMonth(), $t->copy(), 'this_month', $compare);
        }
    }

    public function days()
    {
        return $this->start->diffInDays($this->end) + 1;
    }

    /** The dates compared with: the same dates last year, or as long just before (a month to date: the same days of the month before). */
    protected function comparedWith()
    {
        if ($this->compare === 'none') {
            return [null, null];
        }
        if ($this->compare === 'last_year') {
            return [$this->start->copy()->subYearNoOverflow(), $this->end->copy()->subYearNoOverflow()];
        }
        switch ($this->preset) {
            case 'this_month':
                return [$this->start->copy()->subMonthNoOverflow(), $this->end->copy()->subMonthNoOverflow()];
            case 'last_month':
                $s = $this->start->copy()->subMonthNoOverflow();

                return [$s, $s->copy()->endOfMonth()->startOfDay()];
            case 'this_quarter':
                return [$this->start->copy()->subMonths(3), $this->end->copy()->subMonthsNoOverflow(3)];
            case 'this_year':
            case 'last_year':
                return [$this->start->copy()->subYear(), $this->end->copy()->subYearNoOverflow()];
            case 'this_week':
                return [$this->start->copy()->subWeek(), $this->end->copy()->subWeek()];
        }
        $days = $this->days();

        return [$this->start->copy()->subDays($days), $this->start->copy()->subDay()];
    }

    /**
     * The time axis: [['key' => 'Y-m-d'|'Y-m-d H'|..., 'from' => Carbon, 'to' => Carbon, 'label' => '...'], ...]; $compare = the
     * same cut over the dates compared with (as many buckets, matched by position).
     */
    public function buckets($compare = false)
    {
        $s = $compare ? $this->cstart : $this->start;
        $e = $compare ? $this->cend : $this->end;
        if (! $s) {
            return [];
        }
        $out = [];
        if ($this->by === 'hour') {
            for ($d = $s->copy(); $d->lte($e); $d->addDay()) {
                for ($h = 0; $h < 24; $h++) {
                    $out[] = ['key' => $d->format('Y-m-d') . ' ' . sprintf('%02d', $h), 'from' => $d->copy(), 'to' => $d->copy(), 'hour' => $h,
                        'label' => ($this->days() > 1 ? $d->translatedFormat('D') . ' ' : '') . sprintf('%02d', $h) . 'h'];
                }
            }

            return $out;
        }
        $cur = $s->copy();
        while ($cur->lte($e)) {
            if ($this->by === 'day') {
                $from = $cur->copy();
                $to = $cur->copy();
                $label = $from->translatedFormat('j M');
            } elseif ($this->by === 'week') {
                $from = $cur->copy();
                $to = $cur->copy()->addDays(6)->min($e);
                $label = $from->translatedFormat('j M');
            } else {
                $from = $cur->copy();
                $to = $cur->copy()->endOfMonth()->startOfDay()->min($e);
                $label = $from->translatedFormat($s->year === $e->year ? 'M' : 'M y');
            }
            $out[] = ['key' => $from->format('Y-m-d'), 'from' => $from, 'to' => $to, 'label' => $label];
            $cur = $to->copy()->addDay();
        }

        return $out;
    }

    /** Sums per day (['Y-m-d' => value] or ['Y-m-d H' => value] by hour) into the buckets, by position. */
    public function fold(array $per_day, $compare = false)
    {
        $out = [];
        foreach ($this->buckets($compare) as $b) {
            if ($this->by === 'hour') {
                $out[] = (float) ($per_day[$b['key']] ?? 0);
                continue;
            }
            $sum = 0;
            for ($d = $b['from']->copy(); $d->lte($b['to']); $d->addDay()) {
                $sum += (float) ($per_day[$d->format('Y-m-d')] ?? 0);
            }
            $out[] = $sum;
        }

        return $out;
    }

    public function label()
    {
        if ($this->start->eq($this->end)) {
            return $this->start->translatedFormat('j F Y');
        }

        return $this->start->translatedFormat($this->start->year === $this->end->year ? 'j M' : 'j M Y') . ' – ' . $this->end->translatedFormat('j M Y');
    }

    public function compareLabel()
    {
        if (! $this->cstart) {
            return null;
        }
        if ($this->cstart->eq($this->cend)) {
            return $this->cstart->translatedFormat('j F Y');
        }

        return $this->cstart->translatedFormat($this->cstart->year === $this->cend->year ? 'j M' : 'j M Y') . ' – ' . $this->cend->translatedFormat('j M Y');
    }

    public function key()
    {
        return implode('|', [$this->start->format('Ymd'), $this->end->format('Ymd'), $this->compare, $this->preset]);
    }

    public function toArray()
    {
        return ['preset' => $this->preset, 'compare' => $this->compare, 'by' => $this->by,
            'start' => $this->start->format('Y-m-d'), 'end' => $this->end->format('Y-m-d'), 'label' => $this->label(),
            'cstart' => $this->cstart ? $this->cstart->format('Y-m-d') : null, 'cend' => $this->cend ? $this->cend->format('Y-m-d') : null,
            'compare_label' => $this->compareLabel()];
    }
}
