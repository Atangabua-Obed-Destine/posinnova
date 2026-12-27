<?php

namespace App\Console\Commands;

use App\Business;
use App\BusinessLocation;
use App\Demo\FurnitureSim;
use App\EdutrustPay\Filer;
use App\EdutrustPay\Models\Setting;
use App\EdutrustPay\Models\SisterMove;
use App\EdutrustPay\OutboxService;
use App\EdutrustPay\Trade\Moves;
use App\EdutrustPay\Trade\Sender;
use App\Ledger\Ledger;
use App\Ledger\Models\AccountingSetting;
use App\Ledger\Models\ChartOfAccount;
use App\Ledger\Models\DefaultAccountMapping;
use App\Ledger\Services\LedgerSetup;
use App\Ledger\Services\LedgerSync;
use App\Payroll\PayrollBook;
use App\Payroll\PayrollRules;
use App\System;
use App\User;
use App\Utils\BusinessTypes;
use App\Utils\InnovaSetup;
use App\Utils\ProductAssistant;
use App\Utils\ReadyRoles;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * php artisan innova:demo-furniture --password=...            the two shops, with their months of trade
 * php artisan innova:demo-furniture                           (again, any day, any hour) what happened since, up to now
 * php artisan innova:demo-furniture --keep                    the same, every hour by itself; nothing at all where there is no demonstration
 * php artisan innova:demo-furniture --connect --keys=file     to the group console: the history, the day, the stock
 * php artisan innova:demo-furniture --moves                   goods between the two shops: one short, one on the way, one asked
 * php artisan innova:demo-furniture --warehouse --password=.. the warehouse both shops are served from (a third business, which never sells)
 * php artisan innova:demo-furniture --warehouse --moves       (after --connect) one delivery on the road from it, one asked of it
 *
 * For showing an owner with several furniture shops how the group is run. Each shop is a business of its own, as when
 * each branch has its own local install; they meet only in the group console. Same products and codes in both, their own
 * people, suppliers, tills, deposits, deliveries, expenses, wages and accounts (App\Demo\FurnitureSim writes the days), and
 * a few things on purpose for the console to find: a sofa asleep in one shop and finished in the other, a mattress about to
 * run out, a till short twice, heavy discounts by one seller, a sale below cost, a late delivery, one shop slowing down.
 *
 * Invented names and figures only. It never touches another business.
 */
class InnovaDemoFurniture extends Command
{
    protected $signature = 'innova:demo-furniture {--password= : the password of every demo account (to create them)} {--name=Maison Bois Royal} {--cities=Douala,Yaoundé : the two shops}
        {--prefix=mbr : the start of the sign-in names} {--from=2026-06 : first month of the history} {--lang=en : language of the accounts and products (en or fr)}
        {--connect : link both shops to the group console and send everything} {--keys= : JSON file [{name, institution_ref, key_id, secret}]} {--endpoint= : the console (default: the configured one)}
        {--keep : only carry on the shops that exist (for the scheduler)}
        {--warehouse : the warehouse beside the two shops, instead of the shops themselves}
        {--moves : put goods in movement between the two shops (after --connect)}
        {--retire : set the demonstration shops aside (renamed, sign-ins off, no longer sending; nothing deleted)}';

    protected $description = 'Create the two demonstration furniture shops, keep them up to date, and link them to the group console';

    /** code => [en, fr, category, cost, price, alert, supplier, weight in each shop, first stock in each shop] */
    const PRODUCTS = [
        'SOFA-GR' => ['3-seater sofa, grey fabric', 'Canapé 3 places, tissu gris', 'living', 145000, 245000, 2, 'import', [9, 7], [5, 4]],
        'SOFA-BG' => ['3-seater sofa, beige fabric', 'Canapé 3 places, tissu beige', 'living', 145000, 245000, 2, 'import', [4, 9], [6, 5]],
        'SOFA-ANGLE' => ['Corner sofa 7 places, brown leather', 'Salon d’angle 7 places, cuir marron', 'living', 380000, 620000, 1, 'import', [4, 3], [3, 2]],
        'FAUTEUIL' => ['Velvet armchair', 'Fauteuil velours', 'living', 62000, 110000, 2, 'import', [5, 4], [5, 4]],
        'TAB-BASSE' => ['Coffee table, glass and wood', 'Table basse, verre et bois', 'living', 38000, 68000, 3, 'wood', [7, 6], [8, 6]],
        'MEUBLE-TV' => ['TV cabinet 1.60 m', 'Meuble TV 1,60 m', 'living', 72000, 125000, 2, 'wood', [6, 5], [5, 4]],
        'BIBLIO' => ['Bookshelf, 5 shelves', 'Bibliothèque 5 étagères', 'living', 45000, 80000, 2, 'wood', [3, 3], [4, 4]],
        'LIT-160' => ['Solid wood bed 160 x 200', 'Lit bois massif 160 x 200', 'bedroom', 110000, 185000, 2, 'wood', [9, 8], [6, 5]],
        'LIT-180' => ['Upholstered bed 180 x 200', 'Lit capitonné 180 x 200', 'bedroom', 165000, 280000, 1, 'wood', [4, 3], [3, 2]],
        'LIT-ENF' => ['Children’s bunk bed', 'Lit superposé enfant', 'bedroom', 95000, 160000, 1, 'wood', [3, 3], [3, 3]],
        'MAT-160' => ['Foam mattress 160 x 200', 'Matelas mousse 160 x 200', 'bedroom', 52000, 85000, 5, 'foam', [10, 11], [15, 14]],
        'MAT-180' => ['Orthopaedic mattress 180 x 200', 'Matelas orthopédique 180 x 200', 'bedroom', 88000, 145000, 3, 'foam', [5, 4], [7, 6]],
        'MAT-090' => ['Foam mattress 90 x 190', 'Matelas mousse 90 x 190', 'bedroom', 24000, 42000, 5, 'foam', [4, 4], [12, 10]],
        'ARMOIRE-3' => ['Wardrobe, 3 doors', 'Armoire 3 portes', 'bedroom', 135000, 230000, 1, 'wood', [5, 4], [4, 3]],
        'ARMOIRE-4' => ['Wardrobe, 4 doors with mirror', 'Armoire 4 portes avec miroir', 'bedroom', 185000, 310000, 1, 'wood', [3, 2], [3, 2]],
        'CHEVET' => ['Bedside table', 'Table de chevet', 'bedroom', 14000, 28000, 4, 'wood', [4, 4], [12, 10]],
        'COIFFEUSE' => ['Dressing table with mirror', 'Coiffeuse avec miroir', 'bedroom', 58000, 98000, 1, 'wood', [3, 3], [3, 3]],
        'TAB-6' => ['Dining table, 6 places', 'Table à manger 6 places', 'dining', 120000, 210000, 1, 'wood', [5, 4], [4, 3]],
        'TAB-8' => ['Dining table, 8 places, marble effect', 'Table à manger 8 places, effet marbre', 'dining', 230000, 390000, 1, 'import', [2, 2], [2, 2]],
        'CHAISE' => ['Dining chair, padded', 'Chaise de salle à manger rembourrée', 'dining', 14500, 27000, 12, 'import', [5, 5], [48, 36]],
        'BUFFET' => ['Sideboard, 3 doors', 'Buffet 3 portes', 'dining', 105000, 180000, 1, 'wood', [3, 2], [3, 2]],
        'BUREAU' => ['Office desk 1.40 m', 'Bureau 1,40 m', 'office', 68000, 115000, 2, 'wood', [5, 5], [4, 4]],
        'BUR-DIR' => ['Executive desk', 'Bureau de direction', 'office', 155000, 265000, 1, 'import', [2, 3], [2, 2]],
        'FAUT-BUR' => ['Swivel office chair', 'Fauteuil de bureau pivotant', 'office', 42000, 75000, 2, 'import', [5, 6], [6, 6]],
        'CLASSEUR' => ['Metal filing cabinet, 4 drawers', 'Classeur métallique 4 tiroirs', 'office', 65000, 110000, 1, 'import', [1, 2], [2, 3]],
        'JARDIN' => ['Garden set, table and 4 chairs', 'Salon de jardin, table et 4 chaises', 'garden', 130000, 225000, 1, 'import', [2, 1], [2, 2]],
        'TAPIS' => ['Carpet 2 x 3 m', 'Tapis 2 x 3 m', 'deco', 28000, 52000, 2, 'import', [4, 4], [6, 5]],
        'RIDEAU' => ['Pair of curtains', 'Paire de rideaux', 'deco', 11000, 22000, 4, 'import', [4, 4], [12, 10]],
        'LAMPE' => ['Floor lamp', 'Lampadaire', 'deco', 15000, 30000, 2, 'import', [3, 3], [6, 5]],
        'MIROIR' => ['Wall mirror, wooden frame', 'Miroir mural, cadre bois', 'deco', 17000, 34000, 2, 'wood', [3, 3], [6, 5]],
        'MONTAGE' => ['Assembly at home', 'Montage à domicile', 'service', 0, 10000, 0, null, [0, 0], [0, 0]],
    ];

    /** The warehouse, beside shops 0 and 1. */
    const STORE = 2;

    const CATEGORIES = ['living' => ['Living room', 'Salon'], 'bedroom' => ['Bedroom', 'Chambre'], 'dining' => ['Dining room', 'Salle à manger'], 'office' => ['Office', 'Bureau'],
        'garden' => ['Garden', 'Jardin'], 'deco' => ['Decoration', 'Décoration'], 'service' => ['Services', 'Services']];

    const SUPPLIERS = ['wood' => 'Scierie et Ébénisterie du Wouri (demo)', 'foam' => 'Confort Mousse Cameroun (demo)', 'import' => 'Littoral Import Meubles (demo)'];

    /** role key, sign-in name, first and last name in each shop, monthly pay, post [en, fr] */
    const PEOPLE = [
        'manager' => ['manager', [['Sandrine', 'Ebongue'], ['Patrick', 'Mbida']], 280000, ['Branch manager', 'Responsable de boutique']],
        'sales1' => ['seller', [['Boris', 'Kouam'], ['Nadège', 'Owona']], 130000, ['Salesperson', 'Vendeur']],
        'sales2' => ['seller', [['Carine', 'Talla'], ['Serge', 'Nguema']], 120000, ['Salesperson', 'Vendeur']],
        'store' => ['storekeeper', [['Didier', 'Fotso'], ['Honorine', 'Bella']], 125000, ['Storekeeper', 'Magasinier']],
        'delivery' => ['delivery', [['Hervé', 'Njoya'], ['Willy', 'Zang']], 95000, ['Delivery and assembly', 'Livraison et montage']],
    ];

    const EXPENSES = ['rent' => ['Shop rent', 'Loyer', '622'], 'power' => ['Electricity', 'Électricité', '6052'], 'net' => ['Internet and phone', 'Internet et téléphone', '628'],
        'ads' => ['Advertising', 'Publicité', '627'], 'fuel' => ['Delivery fuel', 'Carburant livraisons', '612']];

    private bool $fr = false;

    public function handle(): int
    {
        $this->fr = $this->option('lang') === 'fr';
        $cities = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('cities')))));
        if (count($cities) !== 2) {
            $this->error('--cities takes two places: Douala,Yaoundé');

            return 1;
        }
        $names = array_map(fn ($c) => $this->option('name').' '.$c.' (demo)', $cities);
        $store = $this->option('name').' '.$this->word(['Warehouse', 'Entrepôt']).' (demo)';
        if ($this->option('retire')) {
            return $this->retire($this->option('warehouse') ? [$store] : array_merge($names, [$store]));
        }
        if ($this->option('connect')) {
            return $this->connect($this->option('warehouse') ? [$store] : $names);
        }
        if ($this->option('warehouse')) {
            return $this->option('moves') ? $this->storeMoves($store, $names) : $this->store($store, $cities[0]);
        }
        if ($this->option('moves')) {
            return $this->moves($names);
        }
        if ($this->option('keep') && Business::whereIn('name', $names)->where('is_active', 1)->count() !== 2) {
            return 0;
        }
        app(\Spatie\Activitylog\ActivityLogStatus::class)->disable(); // months of history at once: nobody "did" this today
        foreach ($cities as $i => $city) {
            if (! $this->shop($i, $names[$i], $city)) {
                return 1;
            }
        }

        return 0;
    }

    private function word(array $w): string
    {
        return $w[$this->fr ? 1 : 0];
    }

    private static function code(string $city): string
    {
        $s = Str::slug($city);

        return ['douala' => 'dla', 'yaounde' => 'yde', 'bafoussam' => 'baf', 'bamenda' => 'bda', 'buea' => 'bue', 'limbe' => 'lbe', 'kribi' => 'kbi', 'garoua' => 'gra', 'ngaoundere' => 'ngd'][$s] ?? substr(str_replace('-', '', $s), 0, 4);
    }

    // ------------------------------------------------------------------ one shop

    private function shop(int $i, string $name, string $city): bool
    {
        $this->line("== $name");
        $user = fn ($k) => $this->option('prefix').'.'.self::code($city).'.'.$k;
        $biz = Business::where('name', $name)->first();
        $start = Carbon::createFromFormat('!Y-m', (string) $this->option('from'))->startOfMonth();
        if (! $biz) {
            $pw = (string) $this->option('password');
            if (mb_strlen($pw) < 8) {
                $this->error('Give --password (8 characters or more) to create the shops.');

                return false;
            }
            if (User::whereIn('username', array_map($user, array_merge(['owner'], array_keys(self::PEOPLE))))->exists()) {
                $this->error('One of the sign-in names is taken: choose another --prefix.');

                return false;
            }
            $biz = $this->create($i, $name, $city, $pw, $user, $start);
        }
        $bid = $biz->id;
        $now = Carbon::now('Africa/Douala')->shiftTimezone(config('app.timezone'));
        // written up to what moment? only what came since is added
        $after = System::getProperty('demo_furniture_until_'.$bid)
            ?: DB::table('transactions')->where('business_id', $bid)->whereIn('type', ['sell', 'purchase', 'expense', 'sales_order'])->where('transaction_date', '<=', $now)->max('transaction_date');
        $after = $after ? Carbon::parse($after) : null;
        $from = ($after ?: $start)->copy()->startOfDay();
        if ($after && $after->gte($now)) {
            $this->info("  #$bid is up to date.");

            return true;
        }
        $sim = new FurnitureSim($bid, $this->shape($i, $bid, $city, $user, $now), $now, $after);
        $sim->run($from, $now->copy());
        System::addProperty('demo_furniture_until_'.$bid, $now->toDateTimeString());
        $this->info('  '.($after ?: $from)->toDateTimeString().' to now: '.json_encode($sim->n));
        DB::table('users')->where('business_id', $bid)->where('created_at', '>', $start)->whereIn('username', array_map($user, array_merge(['owner'], array_keys(self::PEOPLE))))->update(['created_at' => $start]); // they were there from the first day
        $this->wages($bid, $from, $now);
        $this->books($bid, $start);

        return true;
    }

    /** What makes each shop itself: its pace, its costs, what no longer sells, and the things to find. */
    private function shape(int $i, int $bid, string $city, callable $user, Carbon $now): array
    {
        $acc = DB::table('accounts')->where('business_id', $bid)->pluck('id', 'account_number');
        $cats = DB::table('expense_categories')->where('business_id', $bid)->pluck('id', 'code');
        $sup = DB::table('contacts')->where('business_id', $bid)->where('type', 'supplier')->pluck('id', 'supplier_business_name');
        $products = [];
        foreach (self::PRODUCTS as $code => [, , , $cost, $price, $alert, $supplier, $w]) {
            $products[$code] = ['sku' => $code, 'price' => $price, 'cost' => $cost, 'alert' => $alert, 'weight' => $w[$i], 'supplier' => $supplier ? $sup[self::SUPPLIERS[$supplier]] : null];
        }
        $common = [
            'key' => $city, 'city' => $city, 'products' => $products, 'firm' => $i, 'phones' => $i ? 5000 : 1000,
            'people' => array_combine(array_keys(self::PEOPLE), array_map($user, array_keys(self::PEOPLE))),
            'accounts' => ['cash' => $acc['CASH-01'], 'bank' => $acc['BANK-01'], 'momo' => $acc['MOMO-01']], 'expense_categories' => collect(self::EXPENSES)->map(fn ($x, $k) => $cats[$k])->all(),
            'broken' => $this->word(['Damaged while moving it', 'Abîmé pendant une manutention']),
            'areas' => $i ? ['Bastos', 'Essos', 'Mvan', 'Odza', 'Biyem-Assi', 'Nkolbisson', 'Mendong'] : ['Akwa', 'Bonapriso', 'Bonamoussadi', 'Makepe', 'Deido', 'Logpom', 'Bonanjo'],
        ];

        return $this->story($i, $now) + $common;
    }

    /** The first shop grows and has a sofa nobody wants there; the second slows down, and its control needs a look. */
    private function story(int $i, Carbon $now): array
    {
        $ago = fn ($d) => $now->copy()->subDays($d)->toDateString();
        $note = $this->word(['Display model, last piece', 'Modèle d’exposition, dernière pièce']);

        return $i === 0 ? [
            'rate' => 3.0, 'growth' => 0.38, 'drop' => null, 'costs' => ['rent' => 450000, 'power' => 78000, 'ads' => 60000], 'first_restock' => '2026-06-23',
            'quiet' => [['SOFA-BG', $ago(96)]], 'no_restock' => [['SOFA-BG', $ago(100)]], 'heavy_discounts' => false, 'shorts' => [],
            'plan' => [
                ['ago' => 5, 'h' => 16, 'do' => 'planSale', 'who' => 'sales2', 'lines' => ['TAB-BASSE' => 1], 'unit' => ['TAB-BASSE' => 30000], 'note' => $note],
                ['ago' => 5, 'h' => 12, 'do' => 'planSale', 'who' => 'sales1', 'lines' => ['ARMOIRE-3' => 1, 'CHEVET' => 2], 'deliver' => true, 'late' => true, 'in' => 2, 'pay' => 'all'],
                ['ago' => 1, 'h' => 15, 'do' => 'planSale', 'who' => 'sales1', 'lines' => ['LIT-160' => 1, 'MAT-160' => 1], 'deliver' => true, 'in' => 2, 'pay' => 'half'],
                ['ago' => 4, 'h' => 9, 'do' => 'planBuy', 'lines' => ['MAT-160' => 14]], // enough here to help the other shop
            ],
        ] : [
            'rate' => 2.6, 'growth' => 0.04, 'drop' => 0.58, 'costs' => ['rent' => 350000, 'power' => 61000, 'ads' => 40000], 'first_restock' => '2026-06-23',
            'quiet' => [], 'no_restock' => [['SOFA-BG', $ago(45)], ['MAT-160', $ago(24)]], 'heavy_discounts' => true, 'shorts' => [['sales2', 3, 45000], ['sales2', 11, 30000]],
            'plan' => [
                ['ago' => 13, 'h' => 11, 'do' => 'planSale', 'who' => 'manager', 'lines' => ['SOFA-BG' => 'all but'], 'keep' => 0, 'firm' => true, 'pay' => 'firm', 'deliver' => true, 'in' => 1],
                ['ago' => 6, 'h' => 10, 'do' => 'planSale', 'who' => 'manager', 'lines' => ['MAT-160' => 'all but'], 'keep' => 4, 'firm' => true, 'pay' => 'firm', 'deliver' => true, 'in' => 1],
                ['ago' => 11, 'h' => 16, 'do' => 'planSale', 'who' => 'sales2', 'lines' => ['LAMPE' => 1], 'pay' => 'all'],
                ['ago' => 3, 'h' => 16, 'do' => 'planSale', 'who' => 'sales2', 'lines' => ['MIROIR' => 1], 'pay' => 'all'],
                ['ago' => 3, 'h' => 17, 'do' => 'planVoid', 'who' => 'sales2', 'code' => 'TAB-BASSE'],
                ['ago' => 1, 'h' => 12, 'do' => 'planSale', 'who' => 'sales1', 'lines' => ['BUREAU' => 1, 'FAUT-BUR' => 1], 'deliver' => true, 'in' => 2, 'pay' => 'all'],
            ],
        ];
    }

    private function create(int $i, string $name, string $city, string $pw, callable $user, Carbon $start): Business
    {
        $lang = $this->fr ? 'fr' : 'en';
        app()->setLocale($lang);
        $biz = InnovaSetup::createClientBusiness(
            ['name' => $name, 'currency_id' => InnovaSetup::defaultCurrencyId(), 'time_zone' => 'Africa/Douala', 'country' => 'Cameroon', 'city' => $city],
            ['first_name' => 'Martin', 'last_name' => 'Ewane', 'username' => $user('owner'), 'password' => $pw, 'language' => $lang]
        );
        $bid = $biz->id;
        $mods = array_values(array_unique(array_merge((array) $biz->enabled_modules, BusinessTypes::modules('furniture'), ['account', 'accounting', 'payroll'])));
        Business::where('id', $bid)->update(array_merge([
            'business_type' => 'furniture', 'enabled_modules' => json_encode($mods), 'date_format' => 'd/m/Y', 'time_format' => 24, 'currency_symbol_placement' => 'after',
            'slug' => BusinessTypes::uniqueSlug(Str::slug($this->option('name').' '.$city.' demo')), 'login_tagline' => $city.' · Demonstration', 'created_at' => $start->toDateTimeString(), 'start_date' => $start->toDateString(),
        ], BusinessTypes::settings('furniture')));
        $loc = BusinessLocation::where('business_id', $bid)->orderBy('id')->first();
        $loc->update(['name' => $this->option('name').' '.$city, 'landmark' => $i ? 'Bastos' : 'Akwa', 'city' => $city, 'state' => $city, 'mobile' => $i ? '600 00 20 02' : '600 00 10 01']);
        $owner = User::find($biz->owner_id);
        $this->info("  #$bid created.");

        // ---- the people
        foreach (self::PEOPLE as $k => [$role, $who]) {
            $u = User::create(['first_name' => $who[$i][0], 'last_name' => $who[$i][1], 'username' => $user($k), 'password' => bcrypt($pw), 'language' => $lang, 'business_id' => $bid, 'user_type' => 'user',
                'status' => 'active', 'allow_login' => 1, 'cmmsn_percent' => 0]);
            $u->syncRoles([ReadyRoles::add($bid, $role, $lang)]);
            $u->givePermissionTo('location.'.$loc->id);
        }

        // ---- what it sells, and from whom it buys
        foreach (self::SUPPLIERS as $k => $s) {
            \App\Contact::create(['business_id' => $bid, 'type' => 'supplier', 'supplier_business_name' => $s, 'name' => $s, 'contact_id' => 'SUP-'.strtoupper($k), 'mobile' => '60000300'.(strlen($k) + $i), 'city' => 'Douala',
                'created_by' => $owner->id, 'pay_term_number' => 30, 'pay_term_type' => 'days', 'contact_status' => 'active']);
        }
        $this->products($bid, $owner, $loc, $i);
        // on the shelf the evening before the first day
        DB::table('transactions')->whereIn('id', DB::table('transactions')->where('business_id', $bid)->where('type', 'opening_stock')->pluck('id'))->update(['transaction_date' => $start->copy()->subDay()->setTime(18, 0)->toDateTimeString()]);

        // ---- money and books
        $eve = $start->copy()->subDay()->setTime(8, 0);
        LedgerSetup::install($bid, $owner->id);
        $coa = fn ($code) => Ledger::forBusiness($bid, fn () => ChartOfAccount::where('account_code', $code)->value('id'));
        $acc = [];
        foreach (['cash' => [['Cash box', 'Caisse'], 'CASH-01', '571', 400000], 'bank' => [['Bank current account', 'Compte bancaire'], 'BANK-01', '521', $i ? 6500000 : 9000000], 'momo' => [['Mobile Money', 'Mobile Money'], 'MOMO-01', '552', 350000]] as $k => [$n, $no, $code, $has]) {
            $acc[$k] = DB::table('accounts')->insertGetId(['business_id' => $bid, 'name' => $this->word($n), 'account_number' => $no, 'created_by' => $owner->id, 'is_closed' => 0, 'chart_of_account_id' => $coa($code),
                'created_at' => $eve, 'updated_at' => $eve]);
            \App\AccountTransaction::createAccountTransaction(['amount' => $has, 'account_id' => $acc[$k], 'type' => 'credit', 'sub_type' => 'opening_balance', 'operation_date' => $eve, 'created_by' => $owner->id]);
        }
        $pay = (array) json_decode((string) $loc->fresh()->default_payment_accounts, true);
        foreach (['cash' => 'cash', 'custom_pay_1' => 'momo', 'bank_transfer' => 'bank', 'cheque' => 'bank', 'card' => 'bank'] as $m => $a) {
            $pay[$m] = ['is_enabled' => 1, 'account' => $acc[$a]];
        }
        foreach (['custom_pay_2', 'custom_pay_3', 'custom_pay_4', 'custom_pay_5', 'custom_pay_6', 'custom_pay_7', 'other'] as $m) {
            unset($pay[$m]['is_enabled']);
        }
        $loc->update(['default_payment_accounts' => json_encode($pay)]);
        $labels = (array) json_decode((string) DB::table('business')->where('id', $bid)->value('custom_labels'), true);
        $labels['payments'] = ['custom_pay_1' => 'Mobile Money'] + (array) ($labels['payments'] ?? []);
        DB::table('business')->where('id', $bid)->update(['custom_labels' => json_encode($labels)]);
        foreach (self::EXPENSES as $k => [$en, $f, $code]) {
            $id = DB::table('expense_categories')->insertGetId(['name' => $this->fr ? $f : $en, 'business_id' => $bid, 'code' => $k, 'created_at' => $eve, 'updated_at' => $eve]);
            Ledger::forBusiness($bid, fn () => DefaultAccountMapping::create(['business_id' => $bid, 'mapping_type' => 'expense_category', 'category_key' => (string) $id, 'debit_account_id' => $coa($code), 'credit_account_id' => $coa($code),
                'status' => 1, 'created_by' => $owner->id]));
        }
        PayrollRules::ensureDefaults($bid);
        $people = ['owner' => [500000, ['General manager', 'Directeur général']]] + array_map(fn ($p) => [$p[2], $p[3]], self::PEOPLE);
        foreach ($people as $k => [$salary, $post]) {
            $uid = (int) User::where('username', $user($k))->value('id');
            DB::table('payroll_staff')->insert(['business_id' => $bid, 'user_id' => $uid, 'basic_salary' => $salary, 'pay_type' => 'monthly', 'job_title' => $this->word($post), 'joining_date' => $start->copy()->subYear()->toDateString(),
                'payment_account_id' => $acc['bank'], 'bank_name' => 'Demo Bank', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->budget($bid, $owner, $i);

        return $biz->fresh();
    }

    private function products(int $bid, User $owner, BusinessLocation $loc, int $i): void
    {
        // the product assistant works inside a signed-in session
        Auth::login($owner);
        $sess = app('session')->driver();
        $sess->start();
        request()->setLaravelSession($sess);
        $biz = Business::find($bid);
        $sess->put('user.business_id', $bid);
        $sess->put('user.id', $owner->id);
        $sess->put('business', $biz->toArray());
        $sess->put('currency', ['id' => $biz->currency_id, 'code' => 'XAF', 'symbol' => 'FCFA', 'thousand_separator' => ',', 'decimal_separator' => '.']);
        $sess->put('financial_year', ['start' => Carbon::now()->startOfYear()->toDateString(), 'end' => Carbon::now()->endOfYear()->toDateString()]);
        $unit = (int) DB::table('units')->where('business_id', $bid)->whereNull('base_unit_id')->orderBy('id')->value('id');
        $pa = new ProductAssistant();
        $n = 0;
        foreach (self::PRODUCTS as $code => [$en, $fr, $cat, $cost, $price, $alert, , $weight, $qty]) {
            if ($i === self::STORE) { // the warehouse: about six weeks of both shops, two pieces it has run out of, no service
                if ($cat === 'service') {
                    continue;
                }
                $qty[$i] = ['SOFA-GR' => 0, 'LIT-160' => 2][$code] ?? array_sum($weight) * ($code === 'CHAISE' ? 6 : 1);
            }
            $r = $pa->create($owner, $bid, ['name' => $this->fr ? $fr : $en, 'kind' => $cat === 'service' ? 'service' : 'stock', 'sku' => $code, 'category_new' => $this->word(self::CATEGORIES[$cat]), 'unit_id' => $unit,
                'price' => $price, 'cost' => $cost ?: null, 'qty' => $qty[$i] ?: null, 'alert' => $alert ?: null, 'location_id' => $loc->id]);
            empty($r['ok']) ? $this->warn("  $code: ".json_encode($r['errors'] ?? $r, JSON_UNESCAPED_UNICODE)) : $n++;
        }
        $this->info("  $n products.");
        Auth::logout();
    }

    /** Six months of a shop like this one, doubled: the year's budget the console compares with. */
    private function budget(int $bid, User $owner, int $i): void
    {
        Ledger::forBusiness($bid, function () use ($owner, $i) {
            Auth::login($owner);
            if (! \App\Ledger\Models\BudgetLine::count()) {
                app(\App\Http\Controllers\Ledger\BudgetLineController::class)->standard();
            }
            $y = (int) Carbon::today()->year;
            $b = \App\Ledger\Models\Budget::create(['title' => (string) $y, 'type' => 'annual', 'is_institutional' => true, 'start_date' => $y.'-01-01', 'end_date' => $y.'-12-31', 'opening_balance' => $i ? 7250000 : 9750000,
                'total_amount' => 0, 'status' => 'approved', 'fiscal_year' => (string) $y, 'created_by' => $owner->id]);
            $k = $i ? 0.8 : 1.0;
            $spent = 0;
            foreach (['701' => 128000000, '707' => 2400000, '601' => 74000000, '605' => 600000, '612' => 1100000, '622' => 3200000, '627' => 900000, '628' => 260000, '661' => 9500000, '664' => 1500000] as $code => $amount) {
                $line = \App\Ledger\Models\BudgetLine::where('code', $code)->where('is_header', 0)->first();
                if (! $line) {
                    continue;
                }
                \App\Ledger\Models\BudgetAllocation::create(['budget_id' => $b->id, 'budget_line_id' => $line->id, 'allocated_amount' => round($amount * $k, -4), 'title' => $line->name, 'is_active' => true, 'created_by' => $owner->id]);
                $spent += in_array($line->section, ['expenditure', 'capital'], true) ? round($amount * $k, -4) : 0;
            }
            $b->update(['total_amount' => $spent, 'allocated_amount' => $spent, 'remaining_amount' => $spent]);
            Auth::logout();
        });
    }

    /** Wages of each finished month, paid from the bank on the 28th. */
    private function wages(int $bid, Carbon $from, Carbon $now): void
    {
        $owner = (int) DB::table('business')->where('id', $bid)->value('owner_id');
        $bank = (int) DB::table('accounts')->where('business_id', $bid)->where('account_number', 'BANK-01')->value('id');
        $n = 0;
        DB::transaction(function () use ($bid, $from, $now, $owner, $bank, &$n) {
            for ($m = $from->copy()->startOfMonth(); $m->copy()->day(28)->lte($now); $m->addMonth()) {
                foreach (DB::table('payroll_staff')->where('business_id', $bid)->pluck('user_id') as $uid) {
                    if (DB::table('payrolls')->where('business_id', $bid)->where('user_id', $uid)->where('salary_month', $m->toDateString())->exists()) {
                        continue;
                    }
                    $start = PayrollBook::startingLines($bid, $uid, $m);
                    $p = PayrollBook::save($bid, $uid, $m->copy(), $start['allowances'], $start['deductions'], $owner);
                    PayrollBook::pay(PayrollBook::approve($p, $owner), $m->copy()->day(28)->toDateString(), $bank, null, $owner);
                    $n++;
                }
            }
        });
        $this->info("  $n payslips.");
    }

    /** Everything goes into the books, as the regular sync does it. */
    private function books(int $bid, Carbon $start): void
    {
        $r = Ledger::forBusiness($bid, function () use ($start) {
            if (AccountingSetting::getValue('post_from_date') !== $start->copy()->subDay()->toDateString()) {
                AccountingSetting::setValue('post_from_date', $start->copy()->subDay()->toDateString());
                AccountingSetting::setValue('books_opened_at', $start->copy()->subDay()->setTime(8, 0)->toDateTimeString());
            }

            $sync = new LedgerSync();
            $done = $sync->sweep(); // document by document: the other businesses' books wait for no one
            $sync->openingFromHistory(); // nothing was owed the day the books start: said once, so the ledger check is all green

            return $done;
        });
        $this->info('  books: '.json_encode($r));
    }

    // ------------------------------------------------------------------ the group console

    private function connect(array $names): int
    {
        $file = (string) $this->option('keys');
        $keys = $file !== '' ? json_decode((string) @file_get_contents($file), true) : [];
        if ($file !== '' && ! is_array($keys)) {
            $this->error('The keys file cannot be read.');

            return 1;
        }
        $bids = [];
        foreach ($names as $name) {
            $bid = (int) Business::where('name', $name)->value('id');
            if (! $bid) {
                $this->error("$name: not made yet.");

                return 1;
            }
            $s = Setting::forBusiness($bid);
            $k = collect($keys)->first(fn ($x) => trim((string) ($x['name'] ?? '')) === $name || trim((string) ($x['name'] ?? '')) === trim(str_replace('(demo)', '', $name)));
            if ($k) {
                $s->fill(['enabled' => true, 'endpoint' => rtrim((string) ($this->option('endpoint') ?: config('edutrustpay.default_endpoint')), '/'), 'institution_ref' => strtolower($k['institution_ref']), 'key_id' => $k['key_id']]);
                $s->secret_ciphertext = $k['secret'];
                $s->save();
            } elseif (! $s->isConfigured()) {
                $this->error("$name: no key for it in the file.");

                return 1;
            }
            $bids[$name] = $bid;
        }
        $filer = app(Filer::class);
        $out = app(OutboxService::class);
        foreach ($bids as $name => $bid) {
            $this->line("== $name (#$bid)");
            $filer->heartbeat($bid);
            for ($m = Carbon::parse((string) DB::table('business')->where('id', $bid)->value('created_at'))->startOfMonth(); $m->lte(now()); $m->addMonth()) {
                $kinds = [];
                foreach ($filer->file($bid, $m->format('Y-m')) as $kind => $r) {
                    $kinds[] = $kind.' '.$r['status'].(in_array($r['status'], ['error', 'invalid'], true) ? ' ('.($r['note'] ?? '').')' : '');
                }
                $this->line('  '.$m->format('Y-m').': '.implode(', ', $kinds).' · '.json_encode($out->flush($bid)));
            }
            $this->line('  the shop: '.json_encode(app(Sender::class)->run($bid, true)));
        }
        // each hears about the other once both have sent their stock
        foreach ($bids as $name => $bid) {
            $this->line("  $name: ".app(Sender::class)->listen($bid).', '.DB::table('sister_stock')->where('business_id', $bid)->count().' products seen in the other shop');
        }

        return 0;
    }

    /** One movement that arrived short, one on the way, one asked and waiting: each to be seen or finished during the visit. */
    private function moves(array $names): int
    {
        $moves = app(Moves::class);
        $sender = app(Sender::class);
        $b = [];
        foreach ($names as $k => $name) {
            $bid = (int) Business::where('name', $name)->value('id');
            if (! $bid || ! Moves::sisters($bid)) {
                $this->error("$name does not see the other shop yet: run --connect first (and let the shops see each other's stock in the console).");

                return 1;
            }
            $u = fn ($r) => User::where('business_id', $bid)->where('username', 'like', '%.'.$r)->first();
            $b[$k] = ['bid' => $bid, 'loc' => (int) DB::table('business_locations')->where('business_id', $bid)->value('id'), 'store' => $u('store'), 'manager' => $u('manager'), 'to' => array_key_first(Moves::sisters($bid)),
                'vid' => DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $bid)->pluck('v.id', 'v.sub_sku')];
        }
        if (SisterMove::where('business_id', $b[0]['bid'])->whereIn('state', ['asked', 'sent'])->exists()) {
            $this->info('Goods are already on the way between the shops: nothing added.');

            return 0;
        }
        app()->setLocale($this->fr ? 'fr' : 'en');
        $go = function (int $k) use ($b, $sender) {
            app(OutboxService::class)->flush($b[$k]['bid'], Sender::KINDS);
            $sender->listen($b[1 - $k]['bid']);
        };
        [$d, $y] = $b;
        $m = $moves->send($y['bid'], $y['store'], $y['loc'], $y['to'], [$y['vid']['CHAISE'] => 6], $this->word(['With the morning truck', 'Avec le camion du matin']));
        $go(1);
        $there = SisterMove::where('business_id', $d['bid'])->where('uuid', $m->uuid)->first();
        $moves->receive($there, $d['store'], $d['loc'], ['CHAISE' => 5], $this->word(['One chair came with a broken leg, the driver took it back', 'Une chaise est arrivée avec un pied cassé, le chauffeur l’a reprise']));
        $go(0);
        $moves->ask($y['bid'], $y['manager'], $y['loc'], $y['to'], [['sku' => 'SOFA-BG', 'qty' => 2]], $this->word(['A customer is waiting for two', 'Un client en attend deux']));
        $go(1);
        $moves->send($d['bid'], $d['store'], $d['loc'], $d['to'], [$d['vid']['MAT-160'] => 4], null);
        $go(0);
        $this->info('Between the shops: 6 chairs sent and 5 arrived, 2 beige sofas asked for, 4 mattresses on the way.');
        foreach ($b as $x) {
            $sender->run($x['bid'], true);
        }

        return 0;
    }

    // ------------------------------------------------------------------ the warehouse

    /** A business that buys and sends, and never sells: its storekeeper, its suppliers, its goods and its last purchases. */
    private function store(string $name, string $city): int
    {
        $this->line("== $name");
        if (Business::where('name', $name)->exists()) {
            $this->info('  is there already.');

            return 0;
        }
        $pw = (string) $this->option('password');
        $user = fn ($k) => $this->option('prefix').'.wh.'.$k;
        if (mb_strlen($pw) < 8 || User::whereIn('username', [$user('owner'), $user('store')])->exists()) {
            $this->error('Give --password (8 characters or more), and a --prefix whose sign-in names are free.');

            return 1;
        }
        $lang = $this->fr ? 'fr' : 'en';
        app()->setLocale($lang);
        $biz = InnovaSetup::createClientBusiness(
            ['name' => $name, 'currency_id' => InnovaSetup::defaultCurrencyId(), 'time_zone' => 'Africa/Douala', 'country' => 'Cameroon', 'city' => $city],
            ['first_name' => 'Martin', 'last_name' => 'Ewane', 'username' => $user('owner'), 'password' => $pw, 'language' => $lang]
        );
        $bid = $biz->id;
        $start = Carbon::today()->subDays(45);
        Business::where('id', $bid)->update(['business_type' => BusinessTypes::clean('warehouse'), 'enabled_modules' => json_encode(array_merge(BusinessTypes::modules('warehouse'), ['account', 'accounting'])), 'date_format' => 'd/m/Y',
            'time_format' => 24, 'currency_symbol_placement' => 'after', 'slug' => BusinessTypes::uniqueSlug(Str::slug($name)), 'login_tagline' => 'Demonstration', 'created_at' => $start, 'start_date' => $start->toDateString()]);
        $loc = BusinessLocation::where('business_id', $bid)->orderBy('id')->first();
        $loc->update(['name' => $this->option('name').' '.$this->word(['Warehouse', 'Entrepôt']), 'landmark' => 'Bassa', 'city' => $city, 'state' => $city, 'mobile' => '600 00 30 03']);
        $owner = User::find($biz->owner_id);
        $keeper = User::create(['first_name' => 'Élise', 'last_name' => 'Ndongo', 'username' => $user('store'), 'password' => bcrypt($pw), 'language' => $lang, 'business_id' => $bid, 'user_type' => 'user', 'status' => 'active', 'allow_login' => 1, 'cmmsn_percent' => 0]);
        $keeper->syncRoles([ReadyRoles::add($bid, 'storekeeper', $lang)]);
        $keeper->givePermissionTo('location.'.$loc->id);
        $sup = [];
        foreach (self::SUPPLIERS as $k => $s) {
            $sup[$k] = \App\Contact::create(['business_id' => $bid, 'type' => 'supplier', 'supplier_business_name' => $s, 'name' => $s, 'contact_id' => 'SUP-'.strtoupper($k), 'mobile' => '60000300'.strlen($k), 'city' => 'Douala',
                'created_by' => $owner->id, 'pay_term_number' => 30, 'pay_term_type' => 'days', 'contact_status' => 'active'])->id;
        }
        LedgerSetup::install($bid, $owner->id);
        $this->products($bid, $owner, $loc, self::STORE);
        DB::table('transactions')->where('business_id', $bid)->where('type', 'opening_stock')->update(['transaction_date' => $start->copy()->setTime(8, 0)]);
        // the last deliveries of the suppliers, half paid
        Auth::login($owner);
        $rows = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $bid)->get(['v.id', 'v.sub_sku', 'p.unit_id'])->keyBy('sub_sku');
        foreach ([[24, 'foam', ['MAT-160' => 12, 'MAT-090' => 6]], [11, 'import', ['CHAISE' => 24, 'FAUT-BUR' => 6]], [3, 'wood', ['TAB-BASSE' => 6, 'CHEVET' => 8]]] as $n => [$ago, $who, $items]) {
            $lines = [];
            $total = 0;
            foreach ($items as $code => $q) {
                $lines[] = ['vid' => $rows[$code]->id, 'qty' => $q, 'unit_id' => $rows[$code]->unit_id, 'cost' => self::PRODUCTS[$code][3]];
                $total += $q * self::PRODUCTS[$code][3];
            }
            $r = (new \App\Utils\PurchaseAssistant())->create($owner, $bid, ['supplier_id' => $sup[$who], 'location_id' => $loc->id, 'date' => Carbon::today()->subDays($ago)->toDateString(), 'lines' => $lines, 'pay' => 'part', 'amount' => round($total / 2, -3),
                'method' => 'cash', 'ref' => 'BL-'.(1040 + $n * 17)], '1', 'demo');
            empty($r['ok']) ? $this->warn('  '.json_encode($r, JSON_UNESCAPED_UNICODE)) : null;
        }
        Auth::logout();
        $this->books($bid, $start);
        $this->info("  #$bid created: ".$user('owner').', '.$user('store'));

        return 0;
    }

    /** One delivery on the road from the warehouse to the second shop, one asked of it by the first. */
    private function storeMoves(string $store, array $names): int
    {
        $sender = app(Sender::class);
        $moves = app(Moves::class);
        $w = (int) Business::where('name', $store)->value('id');
        [$a, $b] = array_map(fn ($n) => (int) Business::where('name', $n)->value('id'), $names);
        foreach (array_filter([$w, $a, $b]) as $x) {
            $sender->run($x, true);
        }
        $ref = fn ($x) => strtolower((string) Setting::forBusiness($x)->institution_ref);
        if (! $w || ! isset(Moves::sisters($w)[$ref($b)], Moves::sisters($a)[$ref($w)])) {
            $this->error('The warehouse and the shops do not see each other yet: run --connect first.');

            return 1;
        }
        app()->setLocale($this->fr ? 'fr' : 'en');
        if (SisterMove::where('business_id', $w)->whereIn('state', ['asked', 'sent'])->exists()) {
            $this->info('Goods are already on the way from the warehouse: nothing added.');

            return 0;
        }
        $loc = fn ($x) => (int) DB::table('business_locations')->where('business_id', $x)->orderBy('id')->value('id');
        $who = fn ($x, $r) => User::where('business_id', $x)->where('username', 'like', '%.'.$r)->first();
        $vid = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $w)->pluck('v.id', 'v.sub_sku');
        $moves->send($w, $who($w, 'store'), $loc($w), $ref($b), [$vid['MAT-160'] => 6, $vid['CHAISE'] => 12], $this->word(['With the evening truck', 'Avec le camion du soir']));
        $moves->ask($a, $who($a, 'manager'), $loc($a), $ref($w), [['sku' => 'ARMOIRE-3', 'qty' => 2], ['sku' => 'TAB-6', 'qty' => 1]], $this->word(['A customer comes on Saturday', 'Un client passe samedi']));
        foreach ([$w, $a, $b, $w] as $x) {
            $sender->run($x, true);
        }
        $this->info('From the warehouse: 6 mattresses and 12 chairs on the road, 2 wardrobes and a table asked for.');

        return 0;
    }

    private function retire(array $names): int
    {
        foreach ($names as $name) {
            $biz = Business::where('name', $name)->first();
            if (! $biz) {
                $this->info("No business named \"$name\".");

                continue;
            }
            foreach (User::where('business_id', $biz->id)->get() as $u) {
                DB::table('users')->where('id', $u->id)->update(['username' => 'retired'.$biz->id.'.'.$u->username, 'allow_login' => 0, 'status' => 'inactive']);
            }
            Setting::where('business_id', $biz->id)->update(['enabled' => 0]);
            Business::where('id', $biz->id)->update(['name' => $name.' (set aside #'.$biz->id.')', 'slug' => 'retired-demo-'.$biz->id]);
            $this->info("$name set aside.");
        }

        return 0;
    }
}
