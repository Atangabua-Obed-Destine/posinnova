<?php

namespace App\Utils;

use App\BusinessLocation;
use App\Ledger\Ledger;
use App\Ledger\Models\ChartOfAccount;
use App\Ledger\Models\DefaultAccountMapping;
use App\Ledger\Services\LedgerSetup;
use App\Ledger\Services\SyscohadaChart;
use App\Payroll\PayrollRules;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hotel: the books of a hotel, ready from its first day. Each part of the house has its own income account
 * (rooms, restaurant, bar, gym, pressing), the tourist tax goes to what is owed to the council; the cash desk, Mobile
 * Money and the bank are accounts with a balance that every payment moves; the usual expenses of a hotel each have
 * their account. Create-only and safe to run again: what the accountant changed stays as it is.
 */
class HotelBooks
{
    /** part => [code, name, name_fr, type, category of the chart] */
    const ACCOUNTS = [
        'rooms' => ['70611', 'Rooms', 'Hébergement'],
        'food' => ['70612', 'Restaurant', 'Restauration'],
        'bar' => ['70111', 'Bar and drinks', 'Bar et boissons'],
        'gym' => ['70613', 'Gym', 'Salle de sport'],
        'pressing' => ['70614', 'Pressing', 'Pressing'],
        'stay' => ['70615', 'Other services to guests', 'Autres services aux clients'],
        'hall' => ['70616', 'Hall hire', 'Location de salles'],
    ];

    /** What it is, in the chart already: the council's money, never the hotel's income. */
    const TAX = '442';

    /** key => [English, French, account] */
    const EXPENSES = [
        'food' => ['Food for the kitchen', 'Vivres pour la cuisine', '604'],
        'gas' => ['Kitchen gas', 'Gaz de cuisine', '6053'],
        'electricity' => ['Electricity', 'Électricité', '6052'],
        'water' => ['Water', 'Eau', '6051'],
        'fuel' => ['Fuel for the generator', 'Carburant du groupe électrogène', '6053'],
        'cleaning' => ['Cleaning and laundry products', 'Produits de nettoyage et de lessive', '6054'],
        'rooms' => ['Linen and things for the rooms', 'Linge et articles des chambres', '6056'],
        'repairs' => ['Repairs and maintenance', 'Entretien et réparations', '624'],
        'internet' => ['Internet, TV and telephone', 'Internet, télévision et téléphone', '628'],
        'guards' => ['Security', 'Gardiennage', '637'],
        'transport' => ['Transport', 'Transport', '618'],
        'advert' => ['Advertising', 'Publicité', '627'],
        'taxes' => ['Taxes and licences', 'Impôts et patente', '641'],
        'rent' => ['Rent', 'Loyer', '622'],
        'bank' => ['Bank and Mobile Money charges', 'Frais de banque et de Mobile Money', '631'],
        'other' => ['Other expenses', 'Autres dépenses', '658'],
    ];

    /** key => [English, French, number, account of the books, the ways of paying that reach it] */
    const MONEY = [
        'cash' => ['Cash desk', 'Caisse', 'CASH-01', '571', ['cash']],
        'momo' => ['Mobile Money', 'Mobile Money', 'MOMO-01', '552', ['custom_pay_1']],
        'bank' => ['Bank account', 'Compte bancaire', 'BANK-01', '521', ['bank_transfer', 'cheque', 'card']],
    ];

    /** Everything, for a hotel whose rooms, menu and services are in. Returns what was made. */
    public static function open(int $bid, int $user_id, string $lang = 'fr'): array
    {
        $made = ['new' => ! Ledger::isSetUp($bid)];
        LedgerSetup::install($bid, $user_id);
        self::parts($bid, $user_id);
        $made['parts'] = DB::table('default_account_mappings')->where('business_id', $bid)->where('mapping_type', 'sale_part')->count();
        $made['money'] = self::money($bid, $user_id, $lang);
        $made['expenses'] = self::expenses($bid, $user_id, $lang);
        if (class_exists(PayrollRules::class)) {
            PayrollRules::ensureDefaults($bid);
        }

        return $made;
    }

    /** The menu's categories changed (Hotel setup › Website): a new one gets its account; those already linked stay. */
    public static function follow(int $bid, ?int $user_id): void
    {
        if (Ledger::enabledFor($bid) && DB::table('default_account_mappings')->where('business_id', $bid)->where('mapping_type', 'sale_part')->exists()) {
            self::parts($bid, $user_id);
        }
    }

    /** An income account for each part of the house the business has. Only accounts the books do not use yet. */
    public static function parts(int $bid, ?int $user_id): int
    {
        return Ledger::forBusiness($bid, function () use ($bid, $user_id) {
            $mods = (array) json_decode((string) DB::table('business')->where('id', $bid)->value('enabled_modules'), true);
            $want = array_values(array_filter(array_keys(self::ACCOUNTS), fn ($p) => in_array($p, ['gym', 'pressing', 'hall'], true) ? in_array($p === 'hall' ? 'halls' : $p, $mods, true) : in_array('hotel', $mods, true)));
            $under = ChartOfAccount::where('account_code', '70')->value('id');
            $ids = ChartOfAccount::withTrashed()->pluck('id', 'account_code');
            $n = 0;
            $link = function ($key, $account) use ($bid, $user_id, &$n) {
                if ($account && ! DefaultAccountMapping::where('mapping_type', 'sale_part')->where('category_key', $key)->exists()) {
                    DefaultAccountMapping::create(['business_id' => $bid, 'mapping_type' => 'sale_part', 'category_key' => $key, 'debit_account_id' => $account, 'credit_account_id' => $account, 'status' => 1, 'created_by' => $user_id]);
                    $n++;
                }
            };
            $made = [];
            foreach ($want as $i => $p) {
                [$code, $en, $fr] = self::ACCOUNTS[$p];
                $made[$p] = $ids[$code] ?? ChartOfAccount::create(['business_id' => $bid, 'account_code' => $code, 'account_name' => $en, 'account_name_fr' => $fr, 'parent_id' => $under, 'class_number' => 7,
                    'account_type' => 'revenue', 'account_category' => 'detail', 'cash_flow_category' => SyscohadaChart::cashFlowCategory($code), 'normal_balance' => 'credit', 'is_active' => true, 'is_system' => false,
                    'display_order' => 700 + $i, 'created_by' => $user_id])->id;
                if (! in_array($p, ['food', 'bar'], true)) {
                    $link($p, $made[$p]);
                }
            }
            if (in_array('hotel', $mods, true)) {
                $link('tax', $ids[self::TAX] ?? null);
                foreach (HotelIncome::categories($bid) as $cat => $p) {
                    $link('cat:'.$cat, $made[$p] ?? null);
                }
            }

            return $n;
        });
    }

    /** The cash desk, Mobile Money and the bank, and which way of paying reaches which. */
    private static function money(int $bid, int $user_id, string $lang): int
    {
        $loc = BusinessLocation::where('business_id', $bid)->orderBy('id')->first();
        $pay = (array) json_decode((string) $loc->default_payment_accounts, true);
        $n = 0;
        foreach (self::MONEY as [$en, $fr, $no, $code, $methods]) {
            $todo = array_filter($methods, fn ($m) => empty($pay[$m]['account']));
            if (! $todo) {
                continue;
            }
            $id = DB::table('accounts')->where('business_id', $bid)->where('account_number', $no)->whereNull('deleted_at')->value('id');
            if (! $id) {
                $coa = Ledger::forBusiness($bid, fn () => ChartOfAccount::where('account_code', $code)->value('id'));
                $id = DB::table('accounts')->insertGetId(['business_id' => $bid, 'name' => $lang === 'fr' ? $fr : $en, 'account_number' => $no, 'created_by' => $user_id, 'is_closed' => 0,
                    'chart_of_account_id' => $coa, 'created_at' => now(), 'updated_at' => now()]);
                $n++;
            }
            foreach ($todo as $m) {
                $pay[$m] = ['account' => (string) $id] + (array) ($pay[$m] ?? []);
            }
        }
        $loc->update(['default_payment_accounts' => json_encode($pay)]);

        return $n;
    }

    /** The usual expenses of a hotel. A hotel that already has its own list keeps it. */
    private static function expenses(int $bid, int $user_id, string $lang): int
    {
        if (DB::table('expense_categories')->where('business_id', $bid)->whereNull('deleted_at')->whereNull('parent_id')->count() > 3) {
            return 0;
        }

        return Ledger::forBusiness($bid, function () use ($bid, $user_id, $lang) {
            $n = 0;
            foreach (self::EXPENSES as [$en, $fr, $code]) {
                $name = $lang === 'fr' ? $fr : $en;
                $id = DB::table('expense_categories')->where('business_id', $bid)->where('name', $name)->whereNull('deleted_at')->value('id');
                if (! $id) {
                    $id = DB::table('expense_categories')->insertGetId(['name' => $name, 'business_id' => $bid, 'created_at' => now(), 'updated_at' => now()]);
                    $n++;
                }
                $acc = ChartOfAccount::where('account_code', $code)->value('id');
                if ($acc && ! DefaultAccountMapping::where('mapping_type', 'expense_category')->where('category_key', (string) $id)->exists()) {
                    DefaultAccountMapping::create(['business_id' => $bid, 'mapping_type' => 'expense_category', 'category_key' => (string) $id, 'debit_account_id' => $acc, 'credit_account_id' => $acc, 'status' => 1, 'created_by' => $user_id]);
                }
            }

            return $n;
        });
    }
}
