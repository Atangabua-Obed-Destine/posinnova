<?php

namespace App\Console\Commands;

use App\Business;
use App\EdutrustPay\Filer;
use App\EdutrustPay\Indicators\Catalogue;
use App\EdutrustPay\Indicators\Fetcher;
use App\EdutrustPay\Indicators\Month;
use App\EdutrustPay\Models\Setting;
use App\EdutrustPay\OutboxService;
use App\Ledger\Ledger;
use App\Ledger\Models\AccountingSetting;
use App\Ledger\Services\LedgerSync;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * php artisan innova:demo-network --password=... [--keys=file.json] [--from=2026-06] [--report]
 *
 * A network of demonstration facilities for a rehearsal of the diocesan statistics: two hospitals and three health
 * centres, invented ("(demo)" in their names), each a business of its own made like the St Blaise demo
 * (innova:demo-hospital), started on --from, then months of daily work simulated in their records:
 * outpatients and diagnoses (malaria rising with the rains), the laboratory (RDT and thick film, species), antenatal
 * care (IPTp, nets, haemoglobin), deliveries (caesareans, stillbirths, low weight), admissions and bed days, theatre,
 * referrals, deaths (newborn, maternal: rare), a cholera cluster in the Wum district in October, dispensing (malaria
 * free for under-5s), weekly purchases, losses and stock-outs. Its lab tests, medicines and roles are matched to the
 * Ministry's lists.
 *
 * --report: connects each facility to the diocesan console (--keys: [{name, institution_ref, key_id, secret}]),
 * gets its list, confirms every finished month and sends the monthly reports, oldest first.
 *
 * Invented people and data only; it never touches another business. Building is skipped for a facility that already
 * has its history.
 */
class InnovaDemoNetwork extends Command
{
    protected $signature = 'innova:demo-network {--password= : the password of every demo account} {--from=2026-06 : first month of the history}
        {--keys= : JSON file of the console keys [{name, institution_ref, key_id, secret}]} {--endpoint= : the console (default: the configured one)}
        {--report : connect to the console, confirm the finished months and send the reports}
        {--announce : with --report: only send this month again (provisional, figures unchanged) so the console records the contract version spoken here} {--only= : one facility (its name)}';

    protected $description = 'Create the demonstration network of facilities with months of simulated work, and report it';

    /** [name, prefix, kind, city, landmark, slug, file prefix, district, outpatients a day, deliveries a month, new pregnancies a month] */
    const NETWORK = [
        ['St Martin Demo Hospital', 'sm.', 'hospital', 'Bamenda', 'Nkwen', 'st-martin-demo', 'SMH', 'Bamenda', 22, 38, 34],
        ['Holy Family Demo Health Centre', 'hf.', 'centre', 'Bamenda', 'Mile 4 Nkwen', 'holy-family-demo', 'HFC', 'Bamenda', 9, 12, 18],
        ['Our Lady Demo Health Centre', 'ol.', 'centre', 'Bamenda', 'Bambui', 'our-lady-demo', 'OLC', 'Bamenda', 8, 10, 16],
        ['St Luke Demo Hospital', 'sl.', 'hospital', 'Wum', 'Wum town', 'st-luke-demo', 'SLH', 'Wum', 18, 30, 28],
        ['St Theresa Demo Health Centre', 'st.', 'centre', 'Wum', 'Wum', 'st-theresa-demo', 'STC', 'Wum', 8, 9, 15],
    ];

    /** Planned stock-outs (no delivery between the dates): [facility prefix, medicine key, from, to]. */
    const STOCKOUTS = [
        ['st.', 'coartem', '2026-09-04', '2026-09-26'],
        ['ol.', 'amox', '2026-10-12', '2026-10-31'],
        ['sm.', 'sp', '2026-08-03', '2026-08-20'],
        ['hf.', 'ors', '2026-07-10', '2026-07-22'],
    ];

    /** Rainy-season malaria (and slightly more patients). */
    const MALARIA = ['06' => 1.0, '07' => 1.2, '08' => 1.45, '09' => 1.65, '10' => 1.5, '11' => 1.15, '12' => 1.0];

    const PRODUCTS = [
        'coartem' => 'Artemether + Lumefantrine 20/120mg (Coartem) tablet', 'asaq' => 'ASAQ 100/270mg tablet', 'artesunate' => 'Artesunate 60mg injection',
        'quinine_inj' => 'Quinine 600mg injection', 'quinine' => 'Quinine 300mg tablet', 'sp' => 'Sulfadoxine + Pyrimethamine 500/25mg tablet',
        'llin' => 'Long-lasting insecticidal net', 'pcm' => 'Paracetamol 500mg tablet', 'pcm_syrup' => 'Paracetamol 125mg/5ml syrup',
        'amox' => 'Amoxicillin 500mg capsule', 'amox_susp' => 'Amoxicillin 250mg/5ml suspension', 'cotri' => 'Cotrimoxazole 480mg tablet',
        'metro' => 'Metronidazole 250mg tablet', 'cipro' => 'Ciprofloxacin 500mg tablet', 'ors' => 'Oral Rehydration Salts sachet', 'zinc' => 'Zinc 20mg dispersible tablet',
        'amlo' => 'Amlodipine 5mg tablet', 'metformin' => 'Metformin 500mg tablet', 'glib' => 'Glibenclamide 5mg tablet', 'iron' => 'Ferrous sulfate + Folic acid tablet',
        'omep' => 'Omeprazole 20mg capsule', 'ibu' => 'Ibuprofen 400mg tablet', 'doxy' => 'Doxycycline 100mg capsule', 'ceftri' => 'Ceftriaxone 1g injection',
        'oxy' => 'Oxytocin 10 IU injection', 'mgso4' => 'Magnesium sulfate 50% injection', 'rl' => 'Ringer lactate 500ml', 'ns' => 'Sodium chloride 0.9% 500ml',
        'albend' => 'Albendazole 400mg tablet', 'salbu' => 'Salbutamol 100mcg inhaler', 'gloves' => 'Examination gloves (pair)', 'syringe' => 'Syringe 5ml',
    ];

    /** Medicine key => [product tags], and the words of its tracer line in the Ministry's list. */
    const PRODUCT_TAGS = [
        'coartem' => [['act', 'al'], 'artemether_lumefantrine_20_120_6x4'], 'asaq' => [['act', 'asaq'], 'asaq_100_270_6x1'],
        'artesunate' => [['antimalarial_injectable'], 'artesunate_inj_60_mg_not_free'], 'quinine_inj' => [['antimalarial_injectable'], 'quinine_injectable'],
        'quinine' => [[], 'quinine_300'], 'sp' => [['sp_iptp'], 'sulfadoxine_pyrimethamine_500_25_mg'], 'llin' => [['llin'], 'long_lasting'],
        'pcm' => [[], 'paracetamol_500'], 'pcm_syrup' => [[], 'paracetamol_120'], 'amox' => [[], 'amoxicillin_500'], 'amox_susp' => [[], 'amoxicillin_250'],
        'metro' => [[], 'metronidazole_250'], 'ors' => [[], 'oral_rehydration'], 'metformin' => [[], 'metformin_500'], 'glib' => [[], 'glibenclamide_5'],
        'iron' => [[], 'iron_folic_acid'], 'omep' => [[], 'omeprazole_20'], 'ibu' => [[], 'ibuprofen_400'], 'doxy' => [[], 'doxycycline_100'],
        'ceftri' => [[], 'ceftriaxone_1_g'], 'oxy' => [[], 'oxytocin_10'], 'mgso4' => [[], 'magnesium_sulfate_1_5'], 'rl' => [[], 'ringer_lactate'],
    ];

    const FIRST_F = ['Grace', 'Mary', 'Comfort', 'Blessing', 'Esther', 'Joy', 'Mercy', 'Faith', 'Linda', 'Brenda', 'Ruth', 'Judith', 'Sandrine', 'Vivian', 'Glory', 'Prisca', 'Doris', 'Clarisse', 'Eunice', 'Patience'];

    const FIRST_M = ['John', 'Peter', 'Emmanuel', 'Samuel', 'Divine', 'Ernest', 'Paul', 'Moses', 'Francis', 'Collins', 'Elvis', 'Brice', 'Kevin', 'Godlove', 'Martin', 'Joseph', 'Daniel', 'Felix', 'Valentine', 'Cyprian'];

    const LAST = ['Ambe', 'Ngwa', 'Fru', 'Che', 'Tita', 'Nkeng', 'Fon', 'Bih', 'Lum', 'Nchang', 'Ndi', 'Tanyi', 'Achu', 'Mbah', 'Nfor', 'Awah', 'Ngum', 'Fomba', 'Akwa', 'Tebo', 'Ndze', 'Kum', 'Nji', 'Wirba', 'Chia', 'Sama', 'Mua', 'Ayuk',
        'Ngong', 'Anye', 'Tamfu', 'Ndifor', 'Kima', 'Ngwang', 'Fonyuy', 'Nsom', 'Bongjo', 'Tangwa', 'Yuh', 'Asongwe', 'Neba', 'Zama', 'Nkwain', 'Fobi', 'Tem', 'Vukeh', 'Muma',
        'Awasom', 'Ngala', 'Ateh', 'Nyuyki', 'Akuro', 'Ndong', 'Kfuban', 'Nfon', 'Shu', 'Atanga', 'Mbinglo', 'Ndikum', 'Fuh', 'Ngoh', 'Nkwenti', 'Bih', 'Jumbo', 'Teke'];

    private array $b = [];     // the facility being simulated: ids, users, products, stock, counters

    private array $icd = [];

    public function handle(): int
    {
        $only = (string) $this->option('only');
        if ($this->option('report')) {
            return $this->reportAll($only);
        }
        $pw = (string) $this->option('password');
        if (mb_strlen($pw) < 8) {
            $this->error('Give --password (8 characters or more).');

            return 1;
        }
        $from = Carbon::createFromFormat('!Y-m', (string) $this->option('from'));
        $this->icd = DB::table('icd10_codes')->where('business_id', 0)->get(['code', 'title_en', 'report_group', 'mape'])->keyBy('code')->all();
        foreach (self::NETWORK as $spec) {
            if ($only !== '' && $spec[0] !== $only) {
                continue;
            }
            $this->build($spec, $pw, $from);
        }

        return 0;
    }

    // ------------------------------------------------------------------ one facility

    private function build(array $spec, string $pw, Carbon $from): void
    {
        [$name, $prefix, $kind, $city, $landmark, $slug, $filePrefix] = $spec;
        $name .= ' (demo)';
        $this->line("== $name");
        Artisan::call('innova:demo-hospital', ['--password' => $pw, '--name' => $name, '--prefix' => $prefix, '--city' => $city, '--landmark' => $landmark,
            '--slug' => $slug, '--file-prefix' => $filePrefix, '--kind' => $kind]);
        $bid = (int) Business::where('name', $name)->value('id');
        if (! $bid) {
            $this->error('  not created: '.trim(Artisan::output()));

            return;
        }
        if (DB::table('visits')->where('business_id', $bid)->exists()) {
            $this->info("  #$bid already has its history: left as it is.");

            return;
        }
        if (DB::table('lab_tests')->where('business_id', $bid)->exists() || DB::table('health_indicator_mappings')->where('business_id', $bid)->exists()) {
            $this->error("  #$bid was set up by an earlier run that did not finish: not built again over it.");

            return;
        }
        $start = $from->copy()->startOfMonth();
        // the business started on the first month of the history (the reports never go before it)
        DB::table('business')->where('id', $bid)->update(['created_at' => $start->toDateTimeString()]);
        DB::table('transactions')->where('business_id', $bid)->where('type', 'opening_stock')->update(['transaction_date' => $start->copy()->subDay()->setTime(18, 0)->toDateTimeString()]);

        mt_srand(crc32($name));
        $this->b = $this->setUp($bid, $spec);
        $this->match();
        $this->simulate($start, Carbon::yesterday());
        $this->closeStock();
        $t0 = microtime(true);
        // the books: everything since the start is posted (opening stock included), as the daily sync does
        $ledger = Ledger::forBusiness($bid, function () use ($start) {
            AccountingSetting::setValue('post_from_date', $start->copy()->subDay()->toDateString());
            AccountingSetting::setValue('books_opened_at', $start->copy()->subDay()->setTime(8, 0)->toDateTimeString());

            // one transaction (no disk sync per entry), and no activity-log rows for each balance update of a catch-up
            app(\Spatie\Activitylog\ActivityLogStatus::class)->disable();
            try {
                return DB::transaction(fn () => (new LedgerSync())->sweep());
            } finally {
                app(\Spatie\Activitylog\ActivityLogStatus::class)->enable();
            }
        });
        $this->line('  books: '.json_encode($ledger).sprintf(' in %ds', microtime(true) - $t0));
        $this->info(sprintf('  #%d: %d outpatients, %d deliveries, %d admissions, %d sales, %d stock-out days', $bid,
            $this->b['n']['opd'], $this->b['n']['deliv'], $this->b['n']['adm'], $this->b['n']['sales'], $this->b['n']['out']));
    }

    /** Lab tests, wards and beds, theatre procedures, the people, the medicines (ids, prices, stock). */
    private function setUp(int $bid, array $spec): array
    {
        [, $prefix, $kind, , , , $filePrefix, $district, $opd, $deliv, $anc] = $spec;
        $now = now();
        $loc = (int) DB::table('business_locations')->where('business_id', $bid)->orderBy('id')->value('id');
        $owner = (int) DB::table('business')->where('id', $bid)->value('owner_id');
        $user = fn ($u) => (int) DB::table('users')->where('username', $prefix.$u)->where('business_id', $bid)->value('id');
        $people = ['director' => $user('director'), 'reception' => $user('reception'), 'cashier' => $user('cashier'), 'pharmacy' => $user('pharmacy'),
            'drche' => $user('drche'), 'drfon' => $user('drfon'), 'drngwa' => $user('drngwa'), 'nurse' => $user('nurse'), 'lab' => $user('lab'), 'midwife' => $user('midwife')];
        foreach (['director' => 'male', 'reception' => 'female', 'cashier' => 'female', 'pharmacy' => 'male', 'drche' => 'male', 'drfon' => 'female', 'drngwa' => 'male',
            'nurse' => 'female', 'lab' => 'male', 'midwife' => 'female'] as $k => $g) {
            DB::table('users')->where('id', $people[$k])->update(['gender' => $g]);
        }

        // the laboratory
        $hospital = $kind === 'hospital';
        $labs = [
            'rdt' => ['Malaria RDT (TDR)', 'TDR', 'Parasitology', 1000], 'hb' => ['Haemoglobin', 'HB', 'Haematology', 1000], 'fbc' => ['Full blood count (NFS)', 'NFS', 'Haematology', 3500],
            'hiv' => ['HIV rapid test', 'HIV', 'Serology', 1000], 'glu' => ['Blood glucose', 'GLY', 'Biochemistry', 1000], 'uri' => ['Urinalysis', 'URI', 'Biochemistry', 1000],
            'widal' => ['Widal test', 'WID', 'Serology', 2000], 'stool' => ['Stool examination', 'KOP', 'Parasitology', 1500],
        ];
        if ($hospital) {
            $labs['ge'] = ['Thick film (goutte épaisse)', 'GE', 'Parasitology', 1500];
            $labs['ecbu'] = ['Urine culture (ECBU)', 'ECBU', 'Bacteriology', 5000];
        }
        $labIds = [];
        foreach ($labs as $k => [$n, $code, $cat, $fee]) {
            $labIds[$k] = DB::table('lab_tests')->insertGetId(['business_id' => $bid, 'name' => $n, 'code' => $code, 'category' => $cat, 'fee' => $fee, 'is_active' => 1,
                'created_by' => $owner, 'created_at' => $now, 'updated_at' => $now]);
        }
        // the shared list of tests knows them (App\Utils\SharedTests)
        if (\App\Utils\SharedTests::available()) {
            \App\Utils\SharedTests::linkExisting($bid);
        }

        // wards and beds
        $wardDefs = $hospital ? ['medical' => ['Medical ward', 20], 'paeds' => ['Paediatric ward', 15], 'maternity' => ['Maternity ward', 15], 'surgical' => ['Surgical ward', 12]]
            : ['medical' => ['General ward', 6], 'maternity' => ['Maternity', 4]];
        $wards = [];
        foreach ($wardDefs as $k => [$n, $beds]) {
            $wid = DB::table('wards')->insertGetId(['business_id' => $bid, 'name' => $n, 'location_id' => $loc, 'total_beds' => $beds, 'daily_rate' => $hospital ? 3000 : 2000,
                'admission_fee' => 0, 'is_active' => 1, 'created_by' => $owner, 'created_at' => $now, 'updated_at' => $now]);
            $bedIds = [];
            for ($i = 1; $i <= $beds; $i++) {
                $bedIds[] = DB::table('beds')->insertGetId(['business_id' => $bid, 'ward_id' => $wid, 'bed_number' => strtoupper(substr($k, 0, 1)).$i, 'status' => 'available',
                    'daily_rate' => $hospital ? 3000 : 2000, 'created_at' => $now, 'updated_at' => $now]);
            }
            $wards[$k] = ['id' => $wid, 'beds' => $bedIds];
        }
        if (! $hospital) {
            $wards['paeds'] = $wards['surgical'] = $wards['medical'];
        }

        $procs = [];
        if ($hospital) {
            foreach (['cs' => ['Caesarean section', 'obstetric'], 'lap' => ['Laparotomy', 'surgery'], 'hernia' => ['Herniorrhaphy', 'surgery'], 'appendix' => ['Appendicectomy', 'surgery'],
                'id' => ['Incision and drainage', 'other'], 'suture' => ['Wound suturing', 'other'], 'circ' => ['Circumcision', 'other']] as $k => [$n, $cat]) {
                $procs[$k] = ['id' => DB::table('procedures')->insertGetId(['business_id' => $bid, 'name' => $n, 'category' => $cat, 'fee' => 0, 'is_active' => 1, 'created_by' => $owner,
                    'created_at' => $now, 'updated_at' => $now]), 'name' => $n];
            }
        }

        // the medicines: ids, price, cost, opening stock
        $products = [];
        foreach (self::PRODUCTS as $k => $pname) {
            $p = DB::table('products as p')->join('variations as v', 'v.product_id', '=', 'p.id')->where('p.business_id', $bid)->where('p.name', $pname)
                ->first(['p.id', 'v.id as vid', 'v.sell_price_inc_tax as price', 'v.dpp_inc_tax as cost']);
            if (! $p) {
                continue;
            }
            $stock = (float) DB::table('variation_location_details')->where('variation_id', $p->vid)->sum('qty_available');
            $products[$k] = ['id' => (int) $p->id, 'vid' => (int) $p->vid, 'price' => (float) $p->price, 'cost' => (float) $p->cost ?: (float) $p->price * 0.55, 'stock' => $stock, 'used' => []];
        }
        $supplier = (int) DB::table('contacts')->where('business_id', $bid)->where('type', 'supplier')->value('id');

        return ['id' => $bid, 'prefix' => $prefix, 'kind' => $kind, 'hospital' => $hospital, 'district' => $district, 'loc' => $loc, 'owner' => $owner, 'people' => $people,
            'doctors' => array_values(array_filter([$people['drche'], $people['drfon'], $people['drngwa']])), 'labs' => $labIds, 'wards' => $wards, 'procs' => $procs,
            'products' => $products, 'supplier' => $supplier, 'opd' => $opd, 'deliv' => $deliv, 'anc' => $anc, 'file' => $filePrefix,
            'seq' => ['patient' => 0, 'visit' => 0, 'cons' => 0, 'lab' => 0, 'sale' => 0, 'adm' => 0, 'doc' => 0, 'theatre' => 0, 'anc' => 0, 'deliv' => 0, 'po' => 0],
            'patients' => [], 'pregnancies' => [], 'bedsBusy' => [], 'n' => ['opd' => 0, 'deliv' => 0, 'adm' => 0, 'sales' => 0, 'out' => 0], 'outDays' => []];
    }

    /** The hospital's own matching, as it would do it on the Matching page. */
    private function match(): void
    {
        $bid = $this->b['id'];
        $rows = [];
        $add = function ($kind, $ref, $tag) use (&$rows, $bid) {
            $rows[] = ['business_id' => $bid, 'kind' => $kind, 'ref_id' => $ref, 'tag' => $tag, 'created_at' => now(), 'updated_at' => now()];
        };
        $l = $this->b['labs'];
        foreach (['malaria_rdt', 'malaria_test', 'malaria'] as $t) {
            $add('lab_test', $l['rdt'], $t);
        }
        if (isset($l['ge'])) {
            foreach (['malaria_microscopy', 'malaria_test', 'malaria'] as $t) {
                $add('lab_test', $l['ge'], $t);
            }
        }
        $add('lab_test', $l['hb'], 'hb');
        $add('lab_test', $l['fbc'], 'fbc');
        $add('lab_test', $l['hiv'], 'hiv');
        foreach (['rdt' => 'parasitology', 'ge' => 'parasitology', 'stool' => 'parasitology', 'hb' => 'haematology', 'fbc' => 'haematology', 'hiv' => 'serology', 'widal' => 'serology',
            'glu' => 'biochemistry', 'uri' => 'biochemistry', 'ecbu' => 'bacteriology'] as $k => $d) {
            if (isset($l[$k])) {
                $add('lab_discipline', $l[$k], $d);
            }
        }
        // medicines: their own tags, and the tracer line of the Ministry's list
        $meds = json_decode((string) file_get_contents(base_path('database/data/health_indicators_rma2_2026.json')), true);
        $tracer = [];
        foreach ($meds['datasets'] as $d) {
            foreach ($d['indicators'] as $i) {
                if (($i['rule']['kind'] ?? '') === 'stock') {
                    $tracer[$i['rule']['product_tag']] = true;
                }
            }
        }
        foreach (self::PRODUCT_TAGS as $k => [$tags, $needle]) {
            if (empty($this->b['products'][$k])) {
                continue;
            }
            $pid = $this->b['products'][$k]['id'];
            foreach ($tags as $t) {
                $add('product', $pid, $t);
            }
            if ($t = self::tracerFor(array_keys($tracer), $needle)) {
                $add('product', $pid, $t);
            }
        }
        // roles: the Ministry's staff categories and the diocese's
        $bid4 = '#'.$bid;
        foreach (['Doctor' => ['gp', 'doctor'], 'Nurse' => ['nurse_general', 'nurse'], 'Midwife' => ['midwife'], 'Lab Technician' => ['lab_tech', 'lab'],
            'Pharmacist' => ['pharmacist', 'pharmacy'], 'Receptionist' => ['non_clinical', 'other'], 'Cashier' => ['non_clinical', 'other']] as $role => $tags) {
            $rid = DB::table('roles')->where('name', $role.$bid4)->value('id');
            foreach ($rid ? $tags : [] as $t) {
                $add('staff_role', $rid, $t);
            }
        }
        foreach (['id', 'suture', 'circ'] as $k) {
            if (isset($this->b['procs'][$k])) {
                $add('procedure', $this->b['procs'][$k]['id'], 'minor');
            }
        }
        DB::table('health_indicator_mappings')->insert($rows);
    }

    // ------------------------------------------------------------------ the months

    private function simulate(Carbon $from, Carbon $to): void
    {
        // pregnant women already followed when the history starts
        for ($i = 0; $i < (int) round($this->b['anc'] * 4); $i++) {
            $this->newPregnancy($from->copy()->addDays(mt_rand(0, 27)), mt_rand(10, 37), true);
        }
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            if ($day->day === 1) {
                $this->line('  '.$day->format('Y-m').' ('.now()->format('H:i').')');
            }
            $m = self::MALARIA[$day->format('m')] ?? 1.0;
            $dow = (int) $day->dayOfWeekIso;
            $wd = $dow === 7 ? 0.35 : ($dow === 6 ? 0.65 : 1.0);
            DB::transaction(function () use ($day, $m, $wd) {
                if ($day->dayOfWeekIso === 1 || $day->day === 1) {
                    $this->restock($day);
                }
                $n = $this->poisson($this->b['opd'] * $wd * (0.9 + 0.3 * ($m - 1)));
                for ($i = 0; $i < $n; $i++) {
                    $this->outpatient($day, $m);
                }
                // new pregnancies, the antenatal visits due, the deliveries
                if (mt_rand(0, 999) < $this->b['anc'] / 30 * 1000 * $wd) {
                    $this->newPregnancy($day->copy(), mt_rand(8, 30));
                }
                $this->antenatalDay($day);
                $unbooked = $this->b['deliv'] * 0.25 / 30;
                if (mt_rand(0, 999) < $unbooked * 1000) {
                    $this->delivery($day, null);
                }
                $this->cholera($day);
                $this->theatreDay($day);
                if ($day->day === 28) {
                    $this->losses($day);
                }
            });
        }
    }

    private function poisson(float $l): int
    {
        $L = exp(-$l);
        $k = 0;
        $p = 1.0;
        do {
            $k++;
            $p *= mt_rand() / mt_getrandmax();
        } while ($p > $L && $k < 500);

        return $k - 1;
    }

    private function pick(array $weights)
    {
        $sum = array_sum($weights);
        $r = mt_rand() / mt_getrandmax() * $sum;
        foreach ($weights as $k => $w) {
            $r -= $w;
            if ($r <= 0) {
                return $k;
            }
        }

        return array_key_last($weights);
    }

    private function chance(float $p): bool
    {
        return mt_rand() / mt_getrandmax() < $p;
    }

    private function at(Carbon $day, int $h1 = 8, int $h2 = 17): string
    {
        return $day->copy()->setTime(mt_rand($h1, $h2 - 1), mt_rand(0, 59), 0)->toDateTimeString();
    }

    /** A patient: a new one, or one seen before (35%). Ages as an outpatient department sees them. */
    private function patient(Carbon $day, ?string $sex = null, ?array $age = null): array
    {
        if (! $age && ! $sex && count($this->b['patients']) >= 60 && $this->chance(0.35)) {
            return $this->b['patients'][array_rand($this->b['patients'])];
        }
        $sex ??= $this->chance(0.55) ? 'F' : 'M';
        [$a1, $a2] = $age ?? [[0, 0], [1, 4], [5, 14], [15, 24], [25, 49], [50, 85]][$this->pick([8, 17, 15, 15, 30, 15])];
        $dob = $day->copy()->subYears(mt_rand($a1, $a2))->subDays(mt_rand(0, $a1 === 0 && $a2 === 0 ? 300 : 360));
        $first = $sex === 'F' ? self::FIRST_F[array_rand(self::FIRST_F)] : self::FIRST_M[array_rand(self::FIRST_M)];
        $last = self::LAST[array_rand(self::LAST)];
        if ($this->chance(0.4)) {
            $last = self::LAST[array_rand(self::LAST)].' '.$last;
        }
        $n = ++$this->b['seq']['patient'];
        $code = $this->b['file'].'-'.str_pad((string) $n, 5, '0', STR_PAD_LEFT);
        $id = DB::table('contacts')->insertGetId(['business_id' => $this->b['id'], 'type' => 'customer', 'name' => $first.' '.$last, 'first_name' => $first, 'last_name' => $last,
            'is_patient' => 1, 'contact_id' => $code, 'mobile' => '6'.mt_rand(50000000, 99999999), 'created_by' => $this->b['people']['reception'], 'contact_status' => 'active',
            'created_at' => $day->copy()->setTime(8, 0), 'updated_at' => $day->copy()->setTime(8, 0)]);
        DB::table('patient_details')->insert(['business_id' => $this->b['id'], 'contact_id' => $id, 'file_number' => $code, 'sex' => $sex, 'date_of_birth' => $dob->toDateString(),
            'created_at' => $day->copy()->setTime(8, 0), 'updated_at' => $day->copy()->setTime(8, 0)]);
        $p = ['id' => $id, 'sex' => $sex, 'dob' => $dob->toDateString()];
        if ($age === null) {
            $this->b['patients'][] = $p;
        }

        return $p;
    }

    private function years(array $p, Carbon $day): int
    {
        return Carbon::parse($p['dob'])->diffInYears($day);
    }

    private function visit(array $p, Carbon $day, string $when, string $type = 'opd', ?int $doctor = null): int
    {
        $n = ++$this->b['seq']['visit'];

        return DB::table('visits')->insertGetId(['business_id' => $this->b['id'], 'contact_id' => $p['id'], 'location_id' => $this->b['loc'],
            'doctor_id' => $doctor ?? $this->b['doctors'][array_rand($this->b['doctors'])], 'queue_no' => $n % 200 + 1, 'queue_status' => 'seen',
            'checked_in_at' => $when, 'called_at' => $when, 'seen_at' => $when, 'type' => $type, 'status' => 'closed', 'visit_date' => $day->toDateString(),
            'ref_no' => $this->b['file'].'-V'.$n, 'opened_by' => $this->b['people']['reception'], 'closed_at' => $when, 'created_at' => $when, 'updated_at' => $when]);
    }

    private function consultation(array $p, int $visit, string $when, int $doctor, string $complaint, array $dx, ?int $pregnant = null): int
    {
        $n = ++$this->b['seq']['cons'];
        $id = DB::table('consultations')->insertGetId(['business_id' => $this->b['id'], 'visit_id' => $visit, 'contact_id' => $p['id'], 'consulted_by' => $doctor,
            'consultation_type' => 'general', 'location_id' => $this->b['loc'], 'ref_no' => $this->b['file'].'-C'.$n, 'chief_complaint' => $complaint,
            'diagnosis' => implode('; ', array_map(fn ($d) => $this->icd[$d[0]]->title_en ?? $d[0], $dx)), 'status' => 'final', 'pregnant' => $pregnant,
            'consulted_at' => $when, 'created_at' => $when, 'updated_at' => $when, 'fee_charged' => 1]);
        foreach ($dx as $i => [$code, $certainty]) {
            $icd = $this->icd[$code] ?? null;
            if (! $icd) {
                continue;
            }
            $key = $p['id'].'|'.substr($code, 0, 3);
            $new = ! isset($this->b['seenCodes'][$key]) || Carbon::parse($this->b['seenCodes'][$key])->diffInDays(Carbon::parse($when)) > 28;
            $this->b['seenCodes'][$key] = $when;
            DB::table('consultation_diagnoses')->insert(['business_id' => $this->b['id'], 'consultation_id' => $id, 'visit_id' => $visit, 'contact_id' => $p['id'],
                'code' => $code, 'title' => $icd->title_en, 'report_group' => $icd->report_group, 'mape' => $icd->mape, 'is_primary' => $i === 0 ? 1 : 0,
                'certainty' => $certainty, 'is_new_case' => $new ? 1 : 0, 'diagnosed_at' => $when, 'diagnosed_by' => $doctor, 'created_at' => $when, 'updated_at' => $when]);
        }

        return $id;
    }

    private function lab(array $p, ?int $visit, ?int $cons, string $when, string $test, string $result): void
    {
        if (empty($this->b['labs'][$test])) {
            return;
        }
        $n = ++$this->b['seq']['lab'];
        $done = Carbon::parse($when)->addMinutes(mt_rand(25, 120))->toDateTimeString();
        $rid = DB::table('lab_requests')->insertGetId(['business_id' => $this->b['id'], 'visit_id' => $visit, 'consultation_id' => $cons, 'contact_id' => $p['id'],
            'requested_by' => $this->b['doctors'][0], 'location_id' => $this->b['loc'], 'ref_no' => $this->b['file'].'-L'.$n, 'status' => 'validated', 'fee_charged' => 1,
            'requested_at' => $when, 'resulted_at' => $done, 'validated_by' => $this->b['people']['lab'], 'created_at' => $when, 'updated_at' => $done]);
        DB::table('lab_request_lines')->insert(['lab_request_id' => $rid, 'lab_test_id' => $this->b['labs'][$test], 'test_name' => $test, 'result_value' => $result,
            'resulted_by' => $this->b['people']['lab'], 'resulted_at' => $done, 'created_at' => $when, 'updated_at' => $done]);
    }

    /** A sale of medicines; a medicine out of stock is not sold (the patient buys it elsewhere). $free: given at no charge. */
    private function sell(array $p, string $when, array $lines, array $free = []): void
    {
        $out = [];
        $total = 0;
        foreach ($lines as $k => $qty) {
            $pr = $this->b['products'][$k] ?? null;
            if (! $pr || $qty <= 0) {
                continue;
            }
            if ($pr['stock'] < $qty) {
                $this->b['products'][$k]['missed'] = ($pr['missed'] ?? 0) + 1;

                continue;
            }
            $this->b['products'][$k]['stock'] -= $qty;
            $this->b['products'][$k]['used'][substr($when, 0, 10)] = ($pr['used'][substr($when, 0, 10)] ?? 0) + $qty;
            $price = in_array($k, $free, true) ? 0 : $pr['price'];
            $total += $price * $qty;
            $out[] = ['product_id' => $pr['id'], 'variation_id' => $pr['vid'], 'quantity' => $qty, 'unit_price_before_discount' => $price, 'unit_price' => $price,
                'unit_price_inc_tax' => $price, 'item_tax' => 0, 'created_at' => $when, 'updated_at' => $when];
        }
        if (! $out) {
            return;
        }
        $n = ++$this->b['seq']['sale'];
        $t = DB::table('transactions')->insertGetId(['business_id' => $this->b['id'], 'location_id' => $this->b['loc'], 'type' => 'sell', 'status' => 'final',
            'payment_status' => 'paid', 'contact_id' => $p['id'], 'invoice_no' => $this->b['file'].'-S'.$n, 'transaction_date' => $when, 'total_before_tax' => $total,
            'final_total' => $total, 'created_by' => $this->b['people']['pharmacy'], 'created_at' => $when, 'updated_at' => $when]);
        foreach ($out as &$o) {
            $o['transaction_id'] = $t;
        }
        DB::table('transaction_sell_lines')->insert($out);
        if ($total > 0) {
            DB::table('transaction_payments')->insert(['transaction_id' => $t, 'business_id' => $this->b['id'], 'amount' => $total, 'method' => 'cash', 'paid_on' => $when,
                'created_by' => $this->b['people']['pharmacy'], 'payment_for' => $p['id'], 'created_at' => $when, 'updated_at' => $when]);
        }
        $this->b['n']['sales']++;
    }

    /** An admission with a bed, its nights, and how it ended. */
    private function admit(array $p, Carbon $day, string $ward, int $nights, string $outcome = 'recovered', ?int $visit = null, ?string $end = null): void
    {
        $w = $this->b['wards'][$ward] ?? $this->b['wards']['medical'];
        $bed = $w['beds'][array_rand($w['beds'])];
        $in = $this->at($day, 7, 20);
        $out = $end ?? Carbon::parse($in)->addDays(max(0, $nights))->setTime(mt_rand(9, 15), mt_rand(0, 59))->toDateTimeString();
        $n = ++$this->b['seq']['adm'];
        $aid = DB::table('admissions')->insertGetId(['business_id' => $this->b['id'], 'visit_id' => $visit, 'contact_id' => $p['id'], 'ward_id' => $w['id'], 'bed_id' => $bed,
            'admitted_by' => $this->b['people']['nurse'], 'admitting_doctor_id' => $this->b['doctors'][array_rand($this->b['doctors'])], 'admission_date' => $in,
            'discharge_date' => $out, 'status' => 'discharged', 'discharge_outcome' => $outcome, 'ref_no' => $this->b['file'].'-A'.$n, 'created_at' => $in, 'updated_at' => $out]);
        $rows = [];
        for ($d = Carbon::parse($in)->startOfDay(); $d->lt(Carbon::parse($out)->startOfDay()); $d->addDay()) {
            $rows[] = ['business_id' => $this->b['id'], 'admission_id' => $aid, 'day_key' => $d->toDateString(), 'ward_id' => $w['id'], 'bed_id' => $bed, 'rate' => 3000,
                'created_at' => $in, 'updated_at' => $in];
        }
        if ($rows) {
            DB::table('admission_bed_days')->insert($rows);
        }
        $this->b['n']['adm']++;
    }

    private function refer(array $p, string $when, ?int $visit, ?int $cons): void
    {
        $n = ++$this->b['seq']['doc'];
        DB::table('clinic_documents')->insert(['business_id' => $this->b['id'], 'type' => 'referral', 'number' => $this->b['file'].'-R'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'contact_id' => $p['id'], 'visit_id' => $visit, 'consultation_id' => $cons, 'data' => json_encode(['to' => 'Regional Hospital Bamenda']),
            'issued_by' => $this->b['doctors'][0], 'issued_at' => $when, 'created_at' => $when, 'updated_at' => $when]);
    }

    /** One outpatient: complaint, diagnosis, tests, medicines; sometimes admitted or referred. */
    private function outpatient(Carbon $day, float $m): void
    {
        $p = $this->patient($day);
        $age = $this->years($p, $day);
        $when = $this->at($day);
        $emergency = $this->chance(0.04);
        $doctor = $this->b['doctors'][array_rand($this->b['doctors'])];
        $visit = $this->visit($p, $day, $when, $emergency ? 'emergency' : 'opd', $doctor);
        $this->b['n']['opd']++;
        $preg = null;
        if ($p['sex'] === 'F' && $age >= 15 && $age <= 45) {
            $preg = $this->chance(0.07) ? 1 : 0;
        }
        $u5 = $age < 5;

        // fever / suspected malaria, more in the rains
        if ($this->chance(min(0.6, 0.28 * $m))) {
            $tested = $this->chance(0.85);
            $positive = $tested && $this->chance(min(0.7, 0.32 + 0.12 * $m));
            $severe = $positive && $this->chance($u5 ? 0.12 : 0.05);
            $dx = $positive ? [[$severe ? 'B50.8' : 'B50.9', 'confirmed']] : ($tested ? [[['J06.9', 'A01.0', 'N39.0', 'R50.9'][mt_rand(0, 3)], 'confirmed']] : [['B54', 'suspected']]);
            $cons = $this->consultation($p, $visit, $when, $doctor, 'Fever', $dx, $preg);
            if ($tested) {
                $micro = isset($this->b['labs']['ge']) && $this->chance(0.45);
                $result = ! $positive ? 'Negative'
                    : ($micro ? ['P. falciparum trophozoites +', 'P. falciparum trophozoites ++', 'P. falciparum and P. malariae seen', 'P. ovale seen', 'P. vivax seen'][$this->pick([70, 22, 4, 2, 2])]
                        : ['Positive (Pf)', 'Positive (Pf + Pan)', 'Positive (Pan)'][$this->pick([88, 9, 3])]);
                $this->lab($p, $visit, $cons, $when, $micro ? 'ge' : 'rdt', $result);
            }
            if ($positive && $severe) {
                $this->sell($p, $when, ['artesunate' => $u5 ? 3 : 6, 'pcm' => 6, 'ns' => 2], $u5 ? ['artesunate'] : []);
                if ($this->b['hospital']) {
                    $this->lab($p, $visit, $cons, $when, 'hb', number_format(mt_rand(55, 105) / 10, 1).' g/dl');
                    $died = $this->chance($u5 ? 0.03 : 0.02);
                    $this->admit($p, $day, $u5 ? 'paeds' : 'medical', mt_rand(2, 5), $died ? 'died' : 'recovered', $visit);
                } else {
                    $this->refer($p, $when, $visit, $cons);
                }
            } elseif ($positive) {
                $act = $this->chance(0.7) ? 'coartem' : 'asaq';
                $this->sell($p, $when, [$act => $act === 'coartem' ? ($u5 ? 12 : 24) : ($u5 ? 3 : 6), 'pcm' => 10], $u5 ? [$act] : []);
            } else {
                $this->sell($p, $when, ['pcm' => 10, 'amox' => $this->chance(0.3) ? 15 : 0]);
            }

            return;
        }

        $w = ['J06.9' => 18, 'J18.9' => $u5 ? 9 : 4, 'A09.9' => $u5 ? 14 : 8, 'I10' => $age >= 40 ? 18 : 0, 'E11.9' => $age >= 40 ? 8 : 0, 'N39.0' => $p['sex'] === 'F' ? 8 : 3,
            'A01.0' => 4, 'K29.7' => $age >= 15 ? 7 : 0, 'D50.9' => 3, 'S61.9' => 3, 'T14.9' => 3, 'K02.9' => 2, 'H66.9' => $u5 ? 4 : 1, 'B35.9' => 2, 'B82.9' => $age < 15 ? 5 : 1,
            'A64' => $age >= 18 ? 2 : 0, 'F32.9' => $age >= 18 ? 1 : 0, 'M17.9' => $age >= 50 ? 4 : 0, 'E44.0' => $u5 ? 1.2 : 0, 'J45.9' => 1, 'A15.0' => 0.25, 'B24' => $age >= 15 ? 0.6 : 0];
        $code = $this->pick($w);
        $cons = $this->consultation($p, $visit, $when, $doctor, ['J06.9' => 'Cough and catarrh', 'J18.9' => 'Cough and fast breathing', 'A09.9' => 'Diarrhoea', 'I10' => 'Headache',
            'E11.9' => 'Thirst, frequent urination', 'N39.0' => 'Burning urination', 'A01.0' => 'Fever and abdominal pain', 'K29.7' => 'Epigastric pain', 'D50.9' => 'Weakness',
            'S61.9' => 'Cut on the hand', 'T14.9' => 'Injury', 'K02.9' => 'Toothache', 'H66.9' => 'Ear pain', 'B35.9' => 'Itching skin', 'B82.9' => 'Abdominal pain',
            'A64' => 'Discharge', 'F32.9' => 'Low mood, poor sleep', 'M17.9' => 'Knee pain', 'E44.0' => 'Weight loss', 'J45.9' => 'Wheezing', 'A15.0' => 'Chronic cough', 'B24' => 'Weight loss'][$code] ?? 'Complaint',
            [[$code, 'confirmed']], $preg);
        $tests = ['A09.9' => 'stool', 'E11.9' => 'glu', 'N39.0' => 'uri', 'A01.0' => 'widal', 'D50.9' => 'hb', 'B24' => 'hiv'];
        if (isset($tests[$code])) {
            $this->lab($p, $visit, $cons, $when, $tests[$code], $code === 'D50.9' ? number_format(mt_rand(60, 115) / 10, 1).' g/dl' : ($code === 'B24' ? 'Reactive' : 'Abnormal'));
        }
        if ($this->chance(0.08)) {
            $this->lab($p, $visit, $cons, $when, 'fbc', 'Done');
        }
        if ($this->chance(0.04)) {
            $this->lab($p, $visit, $cons, $when, 'hiv', $this->chance(0.04) ? 'Reactive' : 'Non reactive');
        }
        $meds = ['J06.9' => ['pcm' => 10, 'amox' => $this->chance(0.4) ? 15 : 0], 'J18.9' => $u5 ? ['amox_susp' => 1, 'pcm_syrup' => 1] : ['amox' => 21, 'ceftri' => $this->chance(0.3) ? 3 : 0],
            'A09.9' => ['ors' => 4, 'zinc' => $u5 ? 10 : 0, 'metro' => $u5 ? 0 : 15], 'I10' => ['amlo' => 30], 'E11.9' => ['metformin' => 60, 'glib' => $this->chance(0.4) ? 30 : 0],
            'N39.0' => ['cipro' => 10], 'A01.0' => ['cipro' => 14, 'pcm' => 10], 'K29.7' => ['omep' => 14], 'D50.9' => ['iron' => 30], 'S61.9' => ['pcm' => 10], 'T14.9' => ['ibu' => 10],
            'K02.9' => ['ibu' => 10, 'amox' => 15], 'H66.9' => $u5 ? ['amox_susp' => 1] : ['amox' => 15], 'B82.9' => ['albend' => 1], 'A64' => ['doxy' => 14],
            'J45.9' => ['salbu' => 1], 'M17.9' => ['ibu' => 20], 'F32.9' => [], 'B35.9' => [], 'E44.0' => ['iron' => 30], 'A15.0' => [], 'B24' => ['cotri' => 30]][$code] ?? ['pcm' => 10];
        if ($this->chance(0.88)) {
            $this->sell($p, $when, $meds);
        }
        if ($code === 'J18.9' && $this->chance($u5 ? 0.25 : 0.12)) {
            $this->b['hospital'] ? $this->admit($p, $day, $u5 ? 'paeds' : 'medical', mt_rand(2, 6), $this->chance($age >= 60 ? 0.08 : 0.015) ? 'died' : 'recovered', $visit)
                : $this->refer($p, $when, $visit, $cons);
        } elseif (in_array($code, ['A01.0', 'E44.0', 'A15.0', 'B24'], true) && $this->chance(0.15)) {
            $this->b['hospital'] ? $this->admit($p, $day, 'medical', mt_rand(3, 8), $this->chance(0.05) ? 'died' : 'improved', $visit) : $this->refer($p, $when, $visit, $cons);
        } elseif ($this->chance($this->b['hospital'] ? 0.012 : 0.03)) {
            $this->refer($p, $when, $visit, $cons);
        }
        if ($this->b['hospital'] && in_array($code, ['S61.9', 'T14.9'], true) && $this->chance(0.5)) {
            $this->operate($p, $day, 'suture', $visit);
        }
    }

    // ------------------------------------------------------------------ mothers and babies

    private function newPregnancy(Carbon $first, int $ga, bool $followedBefore = false): void
    {
        $age = [[14, 14], [15, 19], [20, 24], [25, 34], [35, 42]][$this->pick([2, 18, 30, 38, 12])];
        $p = $this->patient($first, 'F', $age);
        $lmp = $first->copy()->subWeeks($ga)->subDays(mt_rand(0, 6));
        $n = ++$this->b['seq']['anc'];
        $rec = DB::table('antenatal_records')->insertGetId(['business_id' => $this->b['id'], 'contact_id' => $p['id'], 'ref_no' => $this->b['file'].'-ANC'.$n,
            'lmp' => $lmp->toDateString(), 'edd' => $lmp->copy()->addDays(280)->toDateString(), 'gravida' => mt_rand(1, 6), 'para' => mt_rand(0, 4),
            'hiv_status' => 'negative', 'status' => 'active', 'created_by' => $this->b['people']['midwife'], 'created_at' => $first->copy()->setTime(9, 0), 'updated_at' => $first->copy()->setTime(9, 0)]);
        // a woman already followed when the history starts has had her earlier visits (and IPTp doses); one who
        // comes during the history is at her first contact here (ANC1), whatever her weeks
        $this->b['pregnancies'][] = ['p' => $p, 'rec' => $rec, 'lmp' => $lmp->toDateString(), 'next' => $first->toDateString(),
            'visits' => $followedBefore ? max(0, intdiv($ga - 8, 7)) : 0, 'sp' => $followedBefore ? max(0, intdiv(max(0, $ga - 13), 6)) : 0, 'deliver' => $this->chance(0.78), 'bp_high' => $this->chance(0.07)];
    }

    private function antenatalDay(Carbon $day): void
    {
        $d = $day->toDateString();
        foreach ($this->b['pregnancies'] as $i => &$pr) {
            if (! empty($pr['done'])) {
                continue;
            }
            $ga = Carbon::parse($pr['lmp'])->diffInDays($day) / 7;
            if ($ga >= 38.5 && ($ga >= 41 || $this->chance(0.25))) {
                $pr['done'] = true;
                DB::table('antenatal_records')->where('id', $pr['rec'])->update(['status' => 'delivered']);
                if ($pr['deliver']) {
                    $this->delivery($day, $pr);
                }

                continue;
            }
            if ($pr['next'] !== $d || $day->isSunday()) {
                if ($pr['next'] === $d) {
                    $pr['next'] = $day->copy()->addDay()->toDateString();
                }

                continue;
            }
            $pr['visits']++;
            $when = $this->at($day, 8, 13);
            $high = $pr['bp_high'] && $ga >= 20;
            DB::table('antenatal_visits')->insert(['antenatal_record_id' => $pr['rec'], 'visit_number' => $pr['visits'], 'visit_date' => $d, 'attended_by' => $this->b['people']['midwife'],
                'gestational_age_weeks' => (int) floor($ga), 'weight' => mt_rand(550, 850) / 10, 'bp_systolic' => $high ? mt_rand(140, 165) : mt_rand(100, 135),
                'bp_diastolic' => $high ? mt_rand(90, 105) : mt_rand(60, 85), 'fundal_height' => max(0, floor($ga) - 2), 'fetal_heart_rate' => $ga >= 20 ? mt_rand(120, 160) : null,
                'next_visit_date' => $day->copy()->addWeeks(4)->toDateString(), 'created_at' => $when, 'updated_at' => $when]);
            if ($pr['visits'] <= 2 && $this->chance(0.8)) {
                $this->lab($pr['p'], null, null, $when, 'hb', number_format(mt_rand(85, 135) / 10, 1).' g/dl');
            }
            $meds = ['iron' => 30];
            if ($ga >= 13 && $pr['sp'] < 5 && $this->chance(0.9)) {
                $meds['sp'] = 3;
            }
            if ($pr['visits'] === 1 || ($pr['visits'] === 2 && empty($pr['net']))) {
                $meds['llin'] = 1;
                $pr['net'] = true;
            }
            $before = $this->b['products']['sp']['stock'] ?? 0;
            $this->sell($pr['p'], $when, $meds, ['sp', 'llin', 'iron']);
            if (isset($meds['sp']) && ($this->b['products']['sp']['stock'] ?? 0) < $before) {
                $pr['sp']++;
            }
            $pr['next'] = $day->copy()->addDays(mt_rand(26, 42))->toDateString();
        }
        unset($pr);
        $this->b['pregnancies'] = array_values(array_filter($this->b['pregnancies'], fn ($x) => empty($x['done'])));
    }

    /** A delivery: the mother (booked here or not), the baby, complications, her stay; a caesarean in theatre. */
    private function delivery(Carbon $day, ?array $pr): void
    {
        $mother = $pr['p'] ?? $this->patient($day, 'F', [[15, 19], [20, 24], [25, 34], [35, 42]][$this->pick([20, 30, 38, 12])]);
        $hospital = $this->b['hospital'];
        $cs = $hospital && $this->chance(0.15);
        if (! $hospital && $this->chance(0.08)) {
            // a health centre sends the difficult labour on
            $this->refer($mother, $this->at($day), null, null);

            return;
        }
        $when = $this->at($day, 0, 23);
        $outcome = ['alive', 'stillbirth_fresh', 'stillbirth_macerated'][$this->pick([980, 12, 8])];
        $sex = $this->chance(0.51) ? 'M' : 'F';
        $weight = max(0.9, round($this->gauss(3.1, 0.45), 2));
        $baby = null;
        if ($outcome === 'alive') {
            $baby = $this->patient(Carbon::parse($when), $sex, [0, 0]);
            DB::table('patient_details')->where('contact_id', $baby['id'])->update(['date_of_birth' => substr($when, 0, 10)]);
            $baby['dob'] = substr($when, 0, 10);
        }
        $n = ++$this->b['seq']['deliv'];
        DB::table('delivery_records')->insert(['business_id' => $this->b['id'], 'antenatal_record_id' => $pr['rec'] ?? null, 'mother_contact_id' => $mother['id'],
            'ref_no' => $this->b['file'].'-D'.$n, 'delivery_date' => $when, 'delivery_type' => $cs ? 'cs' : 'normal', 'attended_by' => $this->b['people']['midwife'],
            'baby_sex' => $sex, 'baby_outcome' => $outcome, 'baby_weight' => $weight, 'apgar_1min' => $outcome === 'alive' ? mt_rand(6, 9) : null,
            'apgar_5min' => $outcome === 'alive' ? mt_rand(7, 10) : null, 'baby_contact_id' => $baby['id'] ?? null, 'created_by' => $this->b['people']['midwife'],
            'created_at' => $when, 'updated_at' => $when]);
        $this->b['n']['deliv']++;
        $meds = ['oxy' => 1, 'gloves' => 2];
        // complications, coded by the doctor who saw her
        $comp = $this->pick(['none' => 88, 'O72.1' => 3, 'O14.1' => 2, 'O63.9' => 4, 'O85' => 1.2, 'O98.6' => 0.8, 'O41.0' => 1]);
        $maternalDeath = ! empty($this->b['maternalDeath']) ? false : ($this->b['prefix'] === 'sl.' && $day->format('Y-m') === '2026-09' && $comp === 'O72.1');
        if ($comp !== 'none' && isset($this->icd[$comp])) {
            $visit = $this->visit($mother, $day, $when, 'opd');
            $this->consultation($mother, $visit, $when, $this->b['doctors'][count($this->b['doctors']) - 1], 'Labour', [[$comp, 'confirmed']], 1);
            if ($comp === 'O14.1') {
                $meds['mgso4'] = 4;
            }
            if ($comp === 'O72.1') {
                $meds['rl'] = 3;
                $meds['oxy'] = 3;
            }
        }
        $this->sell($mother, $when, $meds);
        $nights = $cs ? mt_rand(3, 5) : ($hospital ? mt_rand(1, 2) : 1);
        if ($maternalDeath) {
            $this->b['maternalDeath'] = true;
            $this->admit($mother, $day, 'maternity', 1, 'died', null, Carbon::parse($when)->addHours(20)->toDateTimeString());
        } else {
            $this->admit($mother, $day, 'maternity', $nights, 'recovered');
        }
        if ($cs) {
            $this->operate($mother, $day, 'cs');
        }
        // a newborn who does not survive the first four weeks (rare), timed from the birth
        if ($baby && $this->chance($hospital ? 0.013 : 0.008)) {
            $hours = [mt_rand(2, 22), mt_rand(26, 160), mt_rand(170, 640)][$this->pick([35, 45, 20])];
            $died = Carbon::parse($when)->addHours($hours);
            $this->admit($baby, Carbon::parse($when), 'paeds', 0, 'died', null, $died->toDateTimeString());
        }
    }

    private function gauss(float $mu, float $sigma): float
    {
        $u = max(1e-9, mt_rand() / mt_getrandmax());
        $v = mt_rand() / mt_getrandmax();

        return $mu + $sigma * sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
    }

    // ------------------------------------------------------------------ theatre, cholera, stock

    private function operate(array $p, Carbon $day, string $proc, ?int $visit = null): void
    {
        if (empty($this->b['procs'][$proc])) {
            return;
        }
        $n = ++$this->b['seq']['theatre'];
        $start = $this->at($day, 8, 16);
        DB::table('theatre_bookings')->insert(['business_id' => $this->b['id'], 'visit_id' => $visit, 'contact_id' => $p['id'], 'procedure_id' => $this->b['procs'][$proc]['id'],
            'procedure_name' => $this->b['procs'][$proc]['name'], 'surgeon_id' => $this->b['people']['drngwa'] ?: $this->b['doctors'][0], 'scheduled_at' => $start,
            'started_at' => $start, 'ended_at' => Carbon::parse($start)->addMinutes(mt_rand(30, 120))->toDateTimeString(), 'status' => 'completed',
            'ref_no' => $this->b['file'].'-T'.$n, 'created_by' => $this->b['people']['nurse'], 'created_at' => $start, 'updated_at' => $start]
            + (\Illuminate\Support\Facades\Schema::hasColumn('theatre_bookings', 'outcome') ? ['outcome' => 'done', 'reported_at' => $start] : []));
    }

    private function theatreDay(Carbon $day): void
    {
        if (! $this->b['hospital'] || $day->isWeekend()) {
            return;
        }
        if ($this->chance(0.55)) {
            $p = $this->patient($day, null, [18, 70]);
            $proc = ['lap', 'hernia', 'appendix'][mt_rand(0, 2)];
            $this->operate($p, $day, $proc);
            $this->admit($p, $day, 'surgical', mt_rand(3, 7), $this->chance(0.01) ? 'died' : 'recovered');
            $this->sell($p, $this->at($day), ['ceftri' => 3, 'pcm' => 20, 'ns' => 3, 'syringe' => 6]);
        }
        if ($this->chance(0.6)) {
            $this->operate($this->patient($day), $day, ['id', 'circ'][mt_rand(0, 1)]);
        }
    }

    /** The cholera cluster: the Wum district, 8 to 28 October. */
    private function cholera(Carbon $day): void
    {
        if ($this->b['district'] !== 'Wum' || $day->format('Y-m-d') < '2026-10-08' || $day->format('Y-m-d') > '2026-10-28') {
            return;
        }
        $n = $this->poisson($this->b['hospital'] ? 0.9 : 0.45);
        for ($i = 0; $i < $n; $i++) {
            $p = $this->patient($day, $this->chance(0.5) ? 'F' : 'M');   // each case a person of its own
            $when = $this->at($day, 6, 22);
            $visit = $this->visit($p, $day, $when, 'emergency');
            $cons = $this->consultation($p, $visit, $when, $this->b['doctors'][0], 'Profuse watery diarrhoea', [['A00.9', $this->chance(0.6) ? 'confirmed' : 'suspected']]);
            $this->sell($p, $when, ['ors' => 10, 'rl' => 4, 'doxy' => 1]);
            if ($this->b['hospital']) {
                $this->admit($p, $day, 'medical', mt_rand(1, 3), $this->chance(0.05) ? 'died' : 'recovered', $visit);
            } else {
                $this->refer($p, $when, $visit, $cons);
            }
        }
    }

    /** Every Monday (and on the 1st): the pharmacy buys what the next two weeks need, unless the supplier is out. */
    private function restock(Carbon $day): void
    {
        $lines = [];
        $total = 0;
        foreach ($this->b['products'] as $k => &$pr) {
            $out = false;
            foreach (self::STOCKOUTS as [$prefix, $key, $a, $z]) {
                $out = $out || ($prefix === $this->b['prefix'] && $key === $k && $day->toDateString() >= $a && $day->toDateString() <= $z);
            }
            if ($out) {
                continue;
            }
            $recent = 0;
            for ($i = 1; $i <= 14; $i++) {
                $recent += $pr['used'][$day->copy()->subDays($i)->toDateString()] ?? 0;
            }
            $need = max($recent * 1.4, $this->guess($k));
            if ($pr['stock'] >= $need * 0.8) {
                continue;
            }
            $qty = (int) ceil($need - $pr['stock'] + $need * 0.3);
            $pr['stock'] += $qty;
            $lines[] = ['product_id' => $pr['id'], 'variation_id' => $pr['vid'], 'quantity' => $qty, 'pp_without_discount' => $pr['cost'], 'purchase_price' => $pr['cost'],
                'purchase_price_inc_tax' => $pr['cost'], 'item_tax' => 0, 'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
                'exp_date' => $day->copy()->addMonths(mt_rand(12, 24))->toDateString(), 'lot_number' => strtoupper($k).'-'.$day->format('ymd')];
            $total += $qty * $pr['cost'];
        }
        unset($pr);
        if (! $lines) {
            return;
        }
        $when = $day->copy()->setTime(10, 0)->toDateTimeString();
        $n = ++$this->b['seq']['po'];
        $t = DB::table('transactions')->insertGetId(['business_id' => $this->b['id'], 'location_id' => $this->b['loc'], 'type' => 'purchase', 'status' => 'received',
            'payment_status' => 'paid', 'contact_id' => $this->b['supplier'] ?: null, 'ref_no' => $this->b['file'].'-PO'.$n, 'transaction_date' => $when,
            'total_before_tax' => $total, 'final_total' => $total, 'created_by' => $this->b['people']['pharmacy'], 'created_at' => $when, 'updated_at' => $when]);
        foreach ($lines as &$l) {
            $l += ['transaction_id' => $t, 'created_at' => $when, 'updated_at' => $when];
        }
        DB::table('purchase_lines')->insert($lines);
    }

    /** What two weeks of a medicine are before the pharmacy has its own figures. */
    private function guess(string $k): float
    {
        $opd = $this->b['opd'];
        $two = 14 * $opd;

        return match ($k) {
            'coartem' => $two * 0.11 * 20, 'asaq' => $two * 0.05 * 5, 'pcm' => $two * 0.5 * 10, 'amox' => $two * 0.15 * 15, 'artesunate' => $two * 0.01 * 5,
            'sp' => $this->b['anc'] * 2 * 3, 'llin' => $this->b['anc'], 'iron' => $this->b['anc'] * 2 * 30, 'oxy' => $this->b['deliv'] * 0.7,
            'ors' => $two * 0.1 * 4, 'rl' => $this->b['deliv'] * 0.3, default => max(5, $two * 0.03 * 10),
        };
    }

    /** At the end of the month: a few expired or broken items written off. */
    private function losses(Carbon $day): void
    {
        $keys = array_rand($this->b['products'], 2);
        $when = $day->copy()->setTime(16, 0)->toDateTimeString();
        foreach ((array) $keys as $k) {
            $pr = &$this->b['products'][$k];
            $qty = min($pr['stock'], max(1, (int) round($pr['stock'] * 0.02)));
            if ($qty <= 0) {
                continue;
            }
            $pr['stock'] -= $qty;
            $t = DB::table('transactions')->insertGetId(['business_id' => $this->b['id'], 'location_id' => $this->b['loc'], 'type' => 'stock_adjustment', 'status' => 'received',
                'adjustment_type' => 'normal', 'ref_no' => $this->b['file'].'-ADJ'.$day->format('ym').$k, 'transaction_date' => $when, 'final_total' => $qty * $pr['cost'],
                'total_amount_recovered' => 0, 'additional_notes' => 'Expired / damaged', 'created_by' => $this->b['people']['pharmacy'], 'created_at' => $when, 'updated_at' => $when]);
            DB::table('stock_adjustment_lines')->insert(['transaction_id' => $t, 'product_id' => $pr['id'], 'variation_id' => $pr['vid'], 'quantity' => $qty, 'unit_price' => $pr['cost'],
                'created_at' => $when, 'updated_at' => $when]);
            unset($pr);
        }
    }

    /** Today's stock = what the history leaves. */
    private function closeStock(): void
    {
        foreach ($this->b['products'] as $k => $pr) {
            DB::table('variation_location_details')->where('variation_id', $pr['vid'])->where('location_id', $this->b['loc'])->update(['qty_available' => max(0, $pr['stock'])]);
            $this->b['n']['out'] += (int) ($pr['missed'] ?? 0) > 0 ? 1 : 0;
        }
    }

    // ------------------------------------------------------------------ to the diocesan console

    private function reportAll(string $only): int
    {
        $file = (string) $this->option('keys');
        $keys = $file !== '' ? json_decode((string) @file_get_contents($file), true) : [];
        if ($file !== '' && ! is_array($keys)) {
            $this->error('The keys file cannot be read.');

            return 1;
        }
        foreach (self::NETWORK as $spec) {
            $name = $spec[0].' (demo)';
            if ($only !== '' && $spec[0] !== $only) {
                continue;
            }
            $bid = (int) Business::where('name', $name)->value('id');
            if (! $bid) {
                $this->warn("$name: not built yet.");

                continue;
            }
            $k = collect($keys)->first(fn ($x) => str_starts_with((string) ($x['name'] ?? ''), $spec[0]));
            $s = Setting::forBusiness($bid);
            if ($k) {
                $s->fill(['enabled' => true, 'endpoint' => rtrim((string) ($this->option('endpoint') ?: config('edutrustpay.default_endpoint')), '/'), 'institution_ref' => $k['institution_ref'], 'key_id' => $k['key_id']]);
                $s->secret_ciphertext = $k['secret'];
                $s->save();
            } elseif (! $s->isConfigured()) {
                $this->warn("$name: no key for it.");

                continue;
            }
            $this->option('announce') ? $this->announce($bid, $name) : $this->reportOne($bid, $name);
        }

        return 0;
    }

    private function reportOne(int $bid, string $name): void
    {
        $this->line("== $name (#$bid)");
        // "still here" first: the console learns which contract this facility speaks before it serves its lists
        app(Filer::class)->heartbeat($bid);
        $this->line('  heartbeat: '.json_encode(app(OutboxService::class)->flush($bid)));
        // the console records the contract a facility speaks from its reports (not its heartbeat) and serves the
        // newer lists only then: this month (provisional, sent again at the end) goes first, then the lists come
        app(Filer::class)->file($bid, now()->format('Y-m'), ['report']);
        $this->line('  this month first: '.json_encode(app(OutboxService::class)->flush($bid)));
        $r = app(Fetcher::class)->fetch($bid);
        $this->line('  list: '.($r['ok'] ? 'received' : 'NOT received: '.$r['message']));
        $user = (int) DB::table('business')->where('id', $bid)->value('owner_id');
        $this->line('  months closed in the books: '.$this->closeMonths($bid, $user));
        $cat = Catalogue::forBusiness($bid);
        if ($cat) {
            $this->line('  medicines matched to the list again: '.$this->matchTracers($bid, $cat).' added');
        }
        $first = Carbon::parse((string) DB::table('business')->where('id', $bid)->value('created_at'))->startOfMonth();
        $last = now()->startOfMonth()->subMonth();
        $filer = app(Filer::class);
        for ($m = $first->copy(); $m->lte(now()->startOfMonth()); $m->addMonth()) {
            $P = $m->format('Y-m');
            $sent = [];
            if ($cat && $m->lte($last)) {
                foreach ($cat['datasets'] as $d) {
                    // what the records cannot give, the head of the facility types (derived from the month's own figures)
                    $typed = $this->typed($name, $P, $d, Month::build($bid, $P, $d));
                    if ($typed) {
                        $bad = Month::saveEntries($bid, $P, $d, $typed, $user);
                        if ($bad) {
                            $this->warn('  '.$P.' '.$d['code'].': not accepted: '.implode(', ', array_slice($bad, 0, 8)));
                        }
                    }
                    $c = Month::confirm($bid, $P, $d, $cat['catalogue_version'], $user);
                    $sent[] = $d['code'].' '.($c['complete'] ? 'complete' : $c['missing'].' left');
                }
            }
            try {
                $filer->file($bid, $P, ['report']);
            } catch (\Throwable $e) {
                $this->warn("  $P: not filed: ".$e->getMessage());

                continue;
            }
            $flush = app(OutboxService::class)->flush($bid);
            $this->line("  $P: ".($sent ? implode(', ', $sent).' · ' : '').'sent '.json_encode($flush));
        }
    }

    /**
     * The month's hand-typed lines, as the head of the facility would fill them: the services' state, and
     * figures kept in registers outside PosInnova (AMTSL, breastfeeding, reviews, the laboratory's quality),
     * derived from what the records give for the month. A line the facility does not do (no microscopy) is 0.
     */
    private function typed(string $name, string $P, array $d, array $m): array
    {
        mt_srand(crc32($name.$P.$d['code']));
        $hospital = str_contains($name, 'Hospital');
        $v = fn ($code) => (int) ($m['values'][$code]['value'] ?? 0);
        $r = fn ($x) => max(0, (int) round($x));
        $deliv = $v('III.12');
        $born = $v('III.N01');
        $prem = $r($born * 0.07);
        $asph = $r($born * 0.04);
        $derived = [
            'III.05' => $r($v('III.04') * 0.4), 'III.13' => mt_rand(0, 2), 'III.14' => $r($deliv * 0.96), 'III.15' => $r($deliv * 0.1),
            'III.17' => $r($deliv * 0.12), 'III.18' => $hospital ? 0 : $r($deliv * 0.05) + mt_rand(0, 1), 'III.19' => $hospital ? 0 : mt_rand(0, 2),
            'III.20' => $r($deliv * ($hospital ? 0.6 : 0.3)), 'III.21' => $r($born * 0.95), 'III.22' => $r($born * 0.7), 'III.23' => $r($born * 0.9),
            'III.24' => $r($deliv * 0.15), 'III.N02' => mt_rand(0, 1), 'III.N03' => $r($born * 0.85), 'III.N04' => $r($born * 0.92), 'III.N05' => $r($born * 0.45),
            'III.N06' => $prem, 'III.N09' => $r($prem * 0.5), 'III.N11' => $hospital ? $r($prem * 0.6) : 0, 'III.N12' => $asph, 'III.N13' => $asph,
            'V1.25.C' => $r($v('II.01') * 0.08), 'V1.25.H' => $r($v('II.02') * 0.05), 'V3.10' => mt_rand(1, 5), 'V3.26' => $v('V3.05'),
            'V8.06' => $v('V8.11'), 'V8.09' => $v('V8.01'), 'V8.10' => $v('V8.01'), 'V8.14' => $v('V8.11'), 'V8.16' => $v('V8.15'), 'V8.20' => $v('V8.17'),
            'VI.02' => $r($v('VI.01') * 0.1), 'VI.03' => mt_rand(0, 10), 'VI.09' => mt_rand(0, 3), 'VI.10' => mt_rand(0, 4), 'VI.11' => mt_rand(0, 1),
            'VI.13' => $hospital ? 12 : 6, 'VI.20' => mt_rand(0, 2), 'VI.21' => mt_rand(0, 1),
        ];
        $maternal = fn ($code) => str_starts_with($code, 'III.') && ! str_starts_with($code, 'III.N') || in_array($code, ['V8.06', 'V8.13', 'V8.14'], true);
        $out = [];
        foreach ($m['rows'] as $row) {
            $i = $row['indicator'];
            if ($row['result']['mode'] !== 'manual') {
                continue;
            }
            if ($i['value_type'] === 'option') {
                $codes = array_column($i['options'] ?? [], 'code');
                $out[$i['code']] = ['value' => in_array('functional', $codes, true) ? ($this->naFor($name, $i) ? 'not_applicable' : 'functional') : ($codes[0] ?? '')];

                continue;
            }
            $n = (int) ($derived[$i['code']] ?? 0);
            if (\App\EdutrustPay\Indicators\Breakdown::of($i) === null) {
                $out[$i['code']] = ['value' => (string) $n];

                continue;
            }
            // spread over the plausible cells (known age, a sex; women for the mothers' lines)
            $cells = \App\EdutrustPay\Indicators\Breakdown::cells($i);
            $ok = array_values(array_filter($cells, function ($c) use ($i, $maternal) {
                $parts = explode('.', $c);
                if (in_array('unknown', $parts, true) || in_array('x', $parts, true)) {
                    return false;
                }
                if ($maternal($i['code']) && in_array('m', $parts, true)) {
                    return false;
                }

                return ! ($maternal($i['code']) && in_array('np', $parts, true));
            })) ?: $cells;
            $by = array_fill_keys($cells, '0');
            for ($k = 0; $k < $n; $k++) {
                $c = $ok[mt_rand(0, count($ok) - 1)];
                $by[$c] = (string) ((int) $by[$c] + 1);
            }
            $out[$i['code']] = ['by' => $by];
        }

        return $out;
    }

    /**
     * Month-end in the books: every finished month of the year is closed in order (the empty ones before the
     * facility started too), so its report goes as final; the current month stays open and provisional.
     */
    private function closeMonths(int $bid, int $user): string
    {
        return Ledger::forBusiness($bid, function () use ($user) {
            $closed = [];
            $periods = \App\Ledger\Models\AccountingPeriod::where('is_closed', false)->where('end_date', '<', now()->startOfMonth()->toDateString())
                ->orderBy('start_date')->get();
            foreach ($periods as $p) {
                try {
                    app(\App\Ledger\Services\PeriodControls::class)->closeMonth($p, $user, 'Month-end (demonstration network)');
                    $closed[] = substr((string) $p->start_date, 0, 7);
                } catch (\RuntimeException $e) {
                    return implode(' ', $closed).' — stopped: '.$e->getMessage();
                }
            }

            return $closed ? implode(' ', $closed) : 'none to close';
        });
    }

    /** The tracer tag of a medicine in a list: the exact one first (SP 500/25 for pregnant women, not the infants' "_2"). */
    private static function tracerFor(array $tags, string $needle): ?string
    {
        return in_array('tracer.'.$needle, $tags, true) ? 'tracer.'.$needle : collect($tags)->first(fn ($x) => str_contains($x, $needle));
    }

    /**
     * Before reporting, the medicines' tracer tags are checked against the list the console serves now (a tag
     * renamed there, or missed when the facility was built, is matched; nothing already matched is removed).
     */
    private function matchTracers(int $bid, array $cat): int
    {
        $tags = [];
        foreach ($cat['datasets'] as $d) {
            foreach ($d['indicators'] as $i) {
                if (($i['rule']['kind'] ?? '') === 'stock') {
                    $tags[] = $i['rule']['product_tag'];
                }
            }
        }
        $tags = array_values(array_unique($tags));
        $added = 0;
        foreach (self::PRODUCT_TAGS as $k => [, $needle]) {
            $pid = DB::table('products')->where('business_id', $bid)->where('name', self::PRODUCTS[$k])->value('id');
            $t = $pid ? self::tracerFor($tags, $needle) : null;
            if ($t) {
                $added += DB::table('health_indicator_mappings')->insertOrIgnore(['business_id' => $bid, 'kind' => 'product', 'ref_id' => $pid, 'tag' => $t,
                    'created_at' => now(), 'updated_at' => now()]);
            }
        }

        return $added;
    }

    /**
     * The console records the contract a facility speaks from its reports; an unchanged month is not sent again
     * (the version is not a change), so this month goes again as its next version, figures as they are.
     */
    private function announce(int $bid, string $name): void
    {
        $P = now()->format('Y-m');
        $latest = app(OutboxService::class)->latest($bid, 'report', $P);
        $doc = app(Filer::class)->build($bid, $P, 'report', $latest ? $latest->sequence + 1 : 1);
        if (! $doc) {
            $this->warn("$name: nothing to send for $P.");

            return;
        }
        $errors = (new \EdutrustPay\Contract\Validator())->validate($doc);
        if (! $errors['valid']) {
            $this->warn("$name: $P not valid: ".implode(' · ', array_slice((array) $errors['errors'], 0, 3)));

            return;
        }
        app(OutboxService::class)->enqueue($bid, $doc, 'report');
        $this->line(sprintf('%s: %s sent again as version %d at contract %s: %s', $name, $P, $doc['sequence'], $doc['contract_version'],
            json_encode(app(OutboxService::class)->flush($bid))));
    }

    /** A health centre has no theatre-backed services such as oncology, a blood bank or a TB centre. */
    private function naFor(string $name, array $i): bool
    {
        $en = strtolower((string) ($i['name_en'] ?? ''));
        $centre = str_contains($name, 'Health Centre');

        return str_contains($en, 'oncology') || str_contains($en, 'nutrition centre') || ($centre && (str_contains($en, 'blood bank') || str_contains($en, 'hiv care')
            || str_contains($en, 'tb diagnosis') || str_contains($en, 'diabetes clinic') || str_contains($en, 'hepatitis') || str_contains($en, 'civil registration')));
    }
}
