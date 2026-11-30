<?php

namespace App\Exports;

use App\Utils\MonthEndControl;
use App\Utils\TransactionUtil;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * PosInnova: the month pack (Reports > Month-end & control > Excel) — what the accountant asks for at the
 * end of a month, in one workbook: the summary and checklist, the sales, returns, purchases, expenses and
 * payments journals, cash at closing, the exceptions, who owes and who is owed, per member of staff.
 * Amounts are plain numbers so the spreadsheet can add them up.
 */
class MonthEndPack implements WithMultipleSheets
{
    protected $data;

    protected $tu;

    public function __construct(array $data, TransactionUtil $tu)
    {
        $this->data = $data;
        $this->tu = $tu;
    }

    public function sheets(): array
    {
        $d = $this->data['d'];
        $n = fn ($v) => $v === null ? null : round((float) $v, 2) + 0.0;
        $dt = fn ($c) => $c ? $c->format('Y-m-d') : '';
        $dtm = fn ($c) => $c ? $c->format('Y-m-d H:i') : '';
        $h = fn ($k) => __('control.x_' . $k);

        $j = (new MonthEndControl($this->tu))->journals(session('user.business_id'), $this->data['location_id'], $d['start'], $d['end'], auth()->user()->permitted_locations());

        // 1. summary
        $sum = [[__('control.title'), $this->data['biz']->name], [__('review.period'), $dt($d['start']) . ' – ' . $dt($d['end'])]];
        if ($this->data['location_name']) {
            $sum[] = [__('business.location'), $this->data['location_name']];
        }
        $sum[] = [__('review.generated', ['date' => now()->format('Y-m-d H:i')]), $this->data['prepared_by']];
        $sum[] = [];
        $sum[] = [$h('figure'), $h('amount')];
        $sum[] = [__('control.kpi_sales'), $n($d['sales']['total'])];
        $sum[] = [__('control.x_sales_n'), $d['sales']['n']];
        $sum[] = [__('control.sec_returns'), $n($d['returns']['total'])];
        $sum[] = [__('control.x_discounts_all'), $n($d['discounts']['total'])];
        $sum[] = [__('control.tax_collected'), $n($d['tax']['collected'])];
        $sum[] = [__('control.tax_paid'), $n($d['tax']['paid'])];
        $sum[] = [__('control.tax_net'), $n($d['tax']['net'])];
        $sum[] = [__('control.cash_short'), $n($d['cash']['short'])];
        $sum[] = [__('control.cash_over'), $n($d['cash']['over'])];
        $sum[] = [__('control.adj_lost'), $n($d['adjustments']['lost'])];
        $sum[] = [__('control.owed_by_customers'), $n($d['balances']['customer']['total'])];
        $sum[] = [__('control.owed_to_suppliers'), $n($d['balances']['supplier']['total'])];
        $sum[] = [];
        $sum[] = [__('control.sec_checklist'), $h('state')];
        foreach ($d['checklist'] as $c) {
            $sum[] = [$c['text'], __('control.state_' . $c['state'])];
        }

        $sheets = [new MonthEndSheet($h('s_summary'), $sum, false)];

        $sheets[] = new MonthEndSheet($h('s_sales'), array_merge([[$h('date'), $h('invoice'), $h('customer'), $h('location'), $h('by'), $h('before_tax'),
            $h('discount'), $h('tax'), $h('shipping'), $h('total'), $h('paid'), $h('due'), $h('status')]], $j['sales']));
        $sheets[] = new MonthEndSheet($h('s_returns'), array_merge([[$h('date'), $h('invoice'), $h('of_invoice'), $h('customer'), $h('location'), $h('by'),
            $h('tax'), $h('total'), $h('refunded')]], $j['returns']));
        $sheets[] = new MonthEndSheet($h('s_purchases'), array_merge([[$h('date'), $h('ref'), $h('supplier'), $h('location'), $h('status'), $h('by'),
            $h('before_tax'), $h('tax'), $h('total'), $h('paid'), $h('due'), $h('pay_status')]], $j['purchases']));
        $sheets[] = new MonthEndSheet($h('s_expenses'), array_merge([[$h('date'), $h('ref'), $h('kind'), $h('category'), $h('sub_category'), $h('location'),
            $h('for'), $h('by'), $h('note'), $h('tax'), $h('total'), $h('paid')]], $j['expenses']));
        $sheets[] = new MonthEndSheet($h('s_payments'), array_merge([[$h('date'), $h('ref'), $h('direction'), $h('method'), $h('amount'), $h('doc_type'),
            $h('document'), $h('contact'), $h('location'), $h('by'), $h('note')]], $j['payments']));

        // cash at closing
        $rows = [[$h('closed'), $h('opened'), $h('by'), $h('location'), $h('expected'), $h('counted'), $h('difference'), $h('count'), $h('note')]];
        foreach ($d['cash']['all'] as $r) {
            $rows[] = [$dtm($r['closed']), $dtm($r['opened']), $r['by'], $r['location'], $n($r['expected']), $n($r['counted']), $n($r['diff']),
                __('control.mode_' . ($r['mode'] ?: 'none')), (string) $r['note']];
        }
        foreach ($d['cash']['open'] as $r) {
            $rows[] = [__('control.still_open'), $dtm($r['opened']), $r['by'], $r['location'], $n($r['expected']), null, null, '', ''];
        }
        $sheets[] = new MonthEndSheet($h('s_cash'), $rows);

        // the exceptions, one list
        $rows = [[$h('kind'), $h('date'), $h('ref'), $h('by'), $h('amount'), $h('detail')]];
        foreach ($d['deleted']['all'] as $r) {
            $rows[] = [__('control.del_' . $r['kind']), $dtm($r['at']), $r['ref'] . ($r['of'] ? ' (' . $r['of'] . ')' : ''), $r['by'], $n($r['amount']), (string) $r['status']];
        }
        foreach ($d['edited']['all'] as $r) {
            $rows[] = [__('control.sec_edited'), $dtm($r['at']), $r['ref'], $r['by'], $n($r['change']), $n($r['before']) . ' → ' . $n($r['after'])];
        }
        foreach ($d['discounts']['all'] as $r) {
            $rows[] = [__('control.sec_discounts'), $dt($r['date']), $r['ref'], $r['by'], $n($r['discount']), number_format($r['pct'], 1) . '%'];
        }
        foreach ($d['below_cost']['all'] as $r) {
            $rows[] = [__('control.sec_below'), $dt($r['date']), $r['ref'], $r['by'], $n(-$r['loss']), (string) $r['product']];
        }
        foreach ($d['prices']['all'] as $r) {
            $rows[] = [__('control.sec_prices'), $dtm($r['at']), $r['name'], $r['by'], $n($r['to'] - $r['from']), $n($r['from']) . ' → ' . $n($r['to'])];
        }
        foreach ($d['adjustments']['all'] as $r) {
            $rows[] = [__('control.sec_adjustments'), $dt($r['date']), $r['ref'], $r['by'], $n(-$r['amount'] + $r['recovered']), (string) $r['note']];
        }
        foreach ($d['late']['all'] as $r) {
            $rows[] = [__('control.sec_late'), $dt($r['date']), $r['ref'], $r['by'], $n($r['amount']), __('control.late_days', ['n' => $r['days'], 'at' => $dtm($r['at'])])];
        }
        foreach ($d['sensitive']['all'] as $r) {
            $rows[] = [__('control.act_' . $r['what']), $dtm($r['at']), $r['about'], $r['by'], null, (string) $r['reason']];
        }
        $sheets[] = new MonthEndSheet($h('s_exceptions'), $rows);

        // who owes, who is owed
        foreach (['customer' => 's_debtors', 'supplier' => 's_creditors'] as $side => $title) {
            $rows = [[$h('contact'), $h('code'), $h('phone'), $h('invoices'), $h('oldest'), $h('days'), $h('due')]];
            foreach ($d['balances'][$side]['all'] as $r) {
                $rows[] = [$r['name'], $r['code'] ?? '', $r['mobile'] ?? '', $r['invoices'] ?? null, $r['oldest'] ?? '', $r['days'] ?? null, $n($r['due'])];
            }
            $sheets[] = new MonthEndSheet($h($title), $rows);
        }

        $rows = [[$h('by'), $h('sales_n'), $h('sales'), $h('discount'), $h('refunded'), $h('deleted'), $h('edited'), $h('below_cost'), $h('short'), $h('over'), $h('not_counted'), $h('late')]];
        foreach ($d['staff'] as $r) {
            $rows[] = [$r['name'], $r['sales_n'], $n($r['sales']), $n($r['discounts']), $n($r['refunds']), $r['deleted'], $r['edited'], $n($r['below_cost']),
                $n($r['short']), $n($r['over']), $r['not_counted'], $r['late']];
        }
        $sheets[] = new MonthEndSheet($h('s_staff'), $rows);

        return $sheets;
    }
}
