<?php

namespace App\Exports;

use App\Utils\AuditReader;
use App\Utils\AuditReview;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** PosInnova: Reports > Activity log for the auditor: one line per action with its before and after, then one per person. */
class ActivityLogExport implements WithMultipleSheets
{
    const MAX = 10000;

    protected $reader;

    protected $filters;

    protected $about;

    public function __construct(AuditReader $reader, array $filters, array $about)
    {
        $this->reader = $reader;
        $this->filters = $filters;
        $this->about = $about;
    }

    public function sheets(): array
    {
        $r = $this->reader;
        $h = fn ($k) => __('audit.' . $k);
        $log = [[$h('x_date'), $h('h_who'), $h('h_what'), $h('x_kind'), $h('d_number'), $h('d_contact'), $h('f_location'), $h('h_amount'), $h('x_check'), $h('x_flags'), $h('x_changes'), $h('d_other'), $h('x_device'), $h('x_ip'), $h('r_state'), $h('r_by'), $h('r_note')]];
        $n = 0;
        $total = $r->query($this->filters)->count();
        $r->query($this->filters)->select('activity_log.*')->selectRaw(AuditReader::levelSql() . ' as lv')->orderByDesc('activity_log.id')->limit(self::MAX)->get()->chunk(500)
            ->each(function ($rows) use ($r, &$log, &$n) {
                $r->prime($rows);
                $marks = AuditReview::last($rows->pluck('id')->all());
                foreach ($rows as $row) {
                    $l = $r->line($row);
                    $n++;
                    $mark = $marks[$l['id']] ?? null;
                    $facts = [];
                    foreach ($l['facts'] as $k => $v) {
                        $facts[] = $k . ': ' . $v;
                    }
                    $log[] = array_map([self::class, 'cell'], [$l['at']->format('Y-m-d H:i:s'), $l['who'], $l['title'], $l['kind'], $l['no'] . ($l['of'] !== '' ? ' (' . $l['of'] . ')' : ''), $l['about'], $l['location'], $l['amount'],
                        $l['level'] >= 3 ? __('messages.yes') : '', implode('; ', array_column($l['flags'], 't')), implode('; ', array_map([AuditReader::class, 'text'], $l['changes'])),
                        implode('; ', array_filter(array_merge([$l['note']], $facts))), $l['ctx']['device'] ?? '', $l['ctx']['ip'] ?? '',
                        $mark ? __('audit.r_' . $mark['state']) : '', $mark ? $mark['who'] . ', ' . substr((string) $mark['at'], 0, 16) : '', $mark['note'] ?? '', ]);
                }
            });

        $s = $r->summary($this->filters);
        $sum = $this->about;
        if ($total > self::MAX) {
            $sum[] = [__('audit.x_cut', ['n' => self::MAX])];
        }
        $sum[] = [];
        $sum[] = [$h('person'), $h('p_attention'), $h('p_deleted'), $h('p_deleted_value'), $h('p_changed'), $h('p_lowered'), $h('c_payments'), $h('c_prices'), $h('p_actions'), $h('p_last')];
        foreach ($s['people'] as $p) {
            $sum[] = [self::cell($p->name), (int) $p->attention, (int) $p->deleted, round((float) $p->deleted_value, 2), (int) $p->changed, round((float) $p->lowered, 2), (int) $p->payments, (int) $p->prices, (int) $p->n, substr((string) $p->last_at, 0, 16)];
        }

        return [new MonthEndSheet($h('by_person'), $sum, false), new MonthEndSheet($h('x_log'), $log)];
    }

    /** Typed text never becomes a formula in the spreadsheet, and fits in a cell. */
    protected static function cell($v)
    {
        if (! is_string($v)) {
            return $v;
        }

        return mb_substr(preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, 0, 32000);
    }
}
