<?php

namespace App\Console\Commands;

use App\Business;
use App\BusinessLocation;
use App\User;
use App\Utils\BusinessTypes;
use App\Utils\ClinicFees;
use App\Utils\ClinicSettings;
use App\Utils\InnovaSetup;
use App\Utils\ProductAssistant;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * php artisan innova:demo-hospital --password=...
 *
 * A demonstration hospital, for showing the system to a hospital director: its own business ("St Blaise Demo
 * Hospital", nothing shared with any client), every hospital section on, one role per desk (reception, cashier,
 * pharmacy, doctors, nurse, laboratory, midwife) with a person in each, and a pharmacy stocked with the usual
 * medicines and supplies (some low, some close to expiry, so the alerts have something to say). Invented people
 * and data only. Everything else (lab tests, wards, patients, sales...) is done through the screens.
 *
 * Safe to run again: what exists is left as it is. It never touches another business.
 */
class InnovaDemoHospital extends Command
{
    protected $signature = 'innova:demo-hospital {--password= : the password of every demo account (8 characters or more)} {--name=St Blaise Demo Hospital}
        {--prefix=sb. : the start of every demo sign-in name} {--city=Bamenda} {--landmark=Big Mankon} {--slug=st-blaise-demo} {--file-prefix=SBH}
        {--kind=hospital : hospital (every section) or centre (a health centre: no theatre, no morgue, no imaging)}
        {--retire : set the existing demonstration hospital aside (renamed, its sign-ins off; nothing deleted) so a fresh one can be made}';

    protected $description = 'Create the demonstration hospital (business, staff, pharmacy stock)';

    const PREFIX = 'sb.';

    /** The sign-in names' start for this run (--prefix). */
    private string $prefix = self::PREFIX;

    public function handle(): int
    {
        if ($this->option('retire')) {
            return $this->retire((string) $this->option('name'));
        }
        $pw = (string) $this->option('password');
        if (mb_strlen($pw) < 8) {
            $this->error('Give --password (8 characters or more): every demo account signs in with it.');

            return 1;
        }
        $name = (string) $this->option('name');
        $this->prefix = (string) ($this->option('prefix') ?: self::PREFIX);
        $city = (string) $this->option('city');

        $biz = Business::where('name', $name)->first();
        if (! $biz) {
            $biz = InnovaSetup::createClientBusiness(
                ['name' => $name, 'currency_id' => InnovaSetup::defaultCurrencyId(), 'time_zone' => 'Africa/Douala', 'country' => 'Cameroon', 'city' => 'Bamenda'],
                ['first_name' => 'Emmanuel', 'last_name' => 'Tamfu', 'username' => $this->prefix.'director', 'password' => $pw, 'language' => 'en']
            );
            $this->info("Business #{$biz->id} created.");
        } else {
            $this->info("Business #{$biz->id} already there: completing it.");
        }
        $bid = $biz->id;
        $owner = User::find($biz->owner_id);

        // ---- the business: a hospital, its own sign-in page, medicines with expiry and batches
        $mods = array_values(array_unique(array_merge((array) $biz->enabled_modules, BusinessTypes::modules('clinic'))));
        Business::where('id', $bid)->update(array_merge([
            'business_type' => 'clinic', 'enabled_modules' => json_encode($mods), 'date_format' => 'd/m/Y', 'time_format' => 24,
            'slug' => $biz->slug ?: BusinessTypes::uniqueSlug((string) $this->option('slug')), 'login_tagline' => $this->option('landmark').', '.$city.' · Demonstration',
            'consultation_fee' => 3000, 'morgue_daily_fee' => 5000, 'currency_symbol_placement' => 'after', 'hospital_file_prefix' => (string) $this->option('file-prefix'),
        ], BusinessTypes::settings('clinic')));
        $loc = BusinessLocation::where('business_id', $bid)->orderBy('id')->first();
        $loc->update(['name' => $name, 'landmark' => (string) $this->option('landmark'), 'city' => $city, 'state' => 'North West', 'country' => 'Cameroon', 'mobile' => '+237 6 00 00 00 00']);
        $s = ClinicSettings::all($bid);
        $s['sections'] = array_fill_keys(ClinicSettings::SECTIONS, true);
        if ($this->option('kind') === 'centre') {
            // a health centre: a few beds and a delivery room, no theatre, morgue or imaging
            foreach (['theatre', 'morgue', 'imaging'] as $off) {
                $s['sections'][$off] = false;
            }
        }
        $s['pay_first'] = true;
        $s['emergency_fee'] = 5000;
        $s['bed_day_rule'] = 'nights';
        $s['discharge_needs_payment'] = true;
        $s['morgue_release_needs_payment'] = true;
        $s['report_fee'] = 2000;
        Business::where('id', $bid)->update(['hospital_settings' => json_encode($s)]);
        ClinicSettings::forget($bid);

        // ---- one role per desk
        $base = ['access_all_locations', 'dashboard.data'];
        $roles = [
            'Receptionist' => array_merge($base, ['patient.view', 'patient.create', 'patient.update', 'patient.reset_portal_pin', 'visit.view', 'visit.create', 'visit.record_vitals',
                'visit.close', 'emergency.register', 'appointment.view', 'appointment.manage', 'patient.view_bill', 'customer.view', 'customer.create']),
            'Cashier' => array_merge($base, ['sell.create', 'sell.view', 'sell.update', 'sell.payments', 'view_cash_register', 'close_cash_register', 'print_invoice', 'patient.view',
                'patient.view_bill', 'visit.view', 'customer.view', 'admission.view']),
            'Pharmacist' => array_merge($base, ['sell.create', 'sell.view', 'sell.payments', 'view_cash_register', 'close_cash_register', 'print_invoice', 'prescription.dispense',
                'product.view', 'product.create', 'product.update', 'product.opening_stock', 'purchase.view', 'purchase.create', 'purchase.update', 'supplier.view', 'supplier.create',
                'stock_report.view', 'stock_adjustment.view', 'stock_adjustment.create', 'inventory_count.view', 'inventory_count.create', 'customer.view', 'patient.view',
                'unit.view', 'category.view', 'brand.view', 'view_purchase_price']),
            'Doctor' => array_merge($base, ['patient.view', 'visit.view', 'visit.receive_patients', 'consultation.create', 'consultation.view_own', 'consultation.view_all', 'consultation.prescribe',
                'consultation.finalize', 'consultation.diagnose', 'clinic_report.my_practice', 'appointment.view', 'appointment.manage_own', 'clinic_schedule.manage_own', 'clinic_fee.manage_own',
                'clinic_document.issue', 'lab_request.create', 'lab_request.view', 'lab_result.view', 'imaging_request.create', 'imaging_request.view', 'imaging_result.view',
                'admission.view', 'admission.create', 'admission.update', 'admission.discharge', 'nursing.view', 'theatre.view', 'theatre.book', 'theatre.record_procedure',
                'antenatal.view', 'delivery.record', 'emergency.register']),
            'Nurse' => array_merge($base, ['patient.view', 'visit.view', 'visit.record_vitals', 'emergency.register', 'admission.view', 'admission.update', 'ward_transfer.create',
                'ward_dispense.create', 'nursing.view', 'nursing.chart_vitals', 'nursing.record_medication', 'nursing.add_notes', 'lab_result.view']),
            'Lab Technician' => array_merge($base, ['patient.view', 'lab_request.view', 'lab_request.process', 'lab_result.enter', 'lab_result.view', 'lab_result.validate',
                'lab_result.amend', 'imaging_request.view', 'imaging_result.enter', 'imaging_result.view']),
            'Midwife' => array_merge($base, ['patient.view', 'visit.view', 'visit.record_vitals', 'antenatal.view', 'antenatal.create', 'antenatal.update', 'delivery.record',
                'admission.view', 'admission.create', 'admission.update', 'nursing.view', 'nursing.chart_vitals', 'nursing.record_medication', 'nursing.add_notes', 'clinic_document.issue']),
        ];
        $made = [];
        foreach ($roles as $rname => $perms) {
            $role = Role::firstOrCreate(['name' => $rname.'#'.$bid, 'guard_name' => 'web'], ['business_id' => $bid, 'is_service_staff' => 0]);
            $have = Permission::whereIn('name', $perms)->pluck('name')->all();
            $missing = array_diff($perms, $have);
            if ($missing) {
                $this->warn("$rname: permissions not on this server: ".implode(', ', $missing));
            }
            $role->syncPermissions($have);
            $made[$rname] = $role;
        }

        // ---- the staff (invented people)
        $staff = [
            ['reception', 'Mercy', 'Ambe', 'Receptionist', null],
            ['cashier', 'Brenda', 'Nchang', 'Cashier', null],
            ['pharmacy', 'Divine', 'Fru', 'Pharmacist', null],
            ['drche', 'Peter', 'Che', 'Doctor', 'General medicine', 'Dr'],
            ['drfon', 'Linda', 'Fon', 'Doctor', 'Paediatrics', 'Dr'],
            ['drngwa', 'Samuel', 'Ngwa', 'Doctor', 'Obstetrics & Gynaecology', 'Dr'],
            ['nurse', 'Comfort', 'Lum', 'Nurse', null],
            ['lab', 'Ernest', 'Tita', 'Lab Technician', null],
            ['midwife', 'Grace', 'Bih', 'Midwife', null],
        ];
        foreach ($staff as $p) {
            [$u, $first, $last, $rname, $specialty] = $p;
            $username = $this->prefix.$u;
            $user = User::where('username', $username)->first();
            if ($user && (int) $user->business_id !== $bid) {
                $this->warn("$username belongs to another business: skipped.");

                continue;
            }
            if (! $user) {
                $user = User::create([
                    'surname' => $p[5] ?? null, 'first_name' => $first, 'last_name' => $last, 'username' => $username, 'email' => null,
                    'password' => bcrypt($pw), 'language' => 'en', 'business_id' => $bid, 'user_type' => 'user', 'status' => 'active', 'allow_login' => 1,
                ]);
            }
            $user->syncRoles([$made[$rname]]);
            if ($specialty && \Illuminate\Support\Facades\Schema::hasColumn('users', 'clinic_specialty')) {
                DB::table('users')->where('id', $user->id)->update(['clinic_specialty' => $specialty]);
            }
        }
        // specialists' own consultation price
        foreach (['drfon' => 5000, 'drngwa' => 6000] as $u => $price) {
            if ($id = User::where('username', $this->prefix.$u)->value('id')) {
                ClinicFees::set($bid, $id, 0, $price, $owner->id);
            }
        }

        // ---- the pharmacy, and the wholesaler it buys from
        if (! DB::table('contacts')->where('business_id', $bid)->where('type', 'supplier')->where('supplier_business_name', 'Mankon Pharma Distribution')->exists()) {
            \App\Contact::create(['business_id' => $bid, 'type' => 'supplier', 'supplier_business_name' => 'Mankon Pharma Distribution', 'name' => 'Mankon Pharma Distribution',
                'first_name' => 'Mankon Pharma Distribution', 'contact_id' => 'SUP-DEMO-1', 'mobile' => '+237 6 11 22 33 44', 'city' => 'Bamenda', 'created_by' => $owner->id,
                'pay_term_number' => 30, 'pay_term_type' => 'days', 'contact_status' => 'active']);
        }
        $this->stockPharmacy($bid, $owner, $loc);

        // ---- accounting (SYSCOHADA), the cash box and the bank, payroll with each person's salary
        $this->accountingAndPayroll($bid, $owner);

        $this->info('Done. Sign-in page: '.url('b/'.Business::where('id', $bid)->value('slug')));
        $this->line('Accounts (all with the given password): '.$this->prefix.'director (owner) and '.implode(', ', array_map(fn ($p) => $this->prefix.$p[0], $staff)));

        return 0;
    }

    /**
     * A demonstration hospital set aside: renamed "<name> (set aside #id)", its web name freed, its demo sign-ins
     * renamed and switched off. Nothing is deleted; a superadmin may remove the business later.
     */
    private function retire($name)
    {
        $biz = Business::where('name', $name)->first();
        if (! $biz) {
            $this->info('No business named "'.$name.'".');

            return 0;
        }
        $bid = $biz->id;
        $users = User::where('business_id', $bid)->where('username', 'like', ($this->option('prefix') ?: self::PREFIX).'%')->get();
        foreach ($users as $u) {
            DB::table('users')->where('id', $u->id)->update(['username' => 'retired'.$bid.'.'.$u->username, 'allow_login' => 0, 'status' => 'inactive']);
        }
        Business::where('id', $bid)->update(['name' => $name.' (set aside #'.$bid.')', 'slug' => 'retired-demo-'.$bid]);
        $this->info("Business #$bid set aside; ".$users->count().' sign-ins switched off.');

        return 0;
    }

    /**
     * Accounting on (the SYSCOHADA chart, this year's fiscal year and months, the posting rules), Payment Accounts
     * for the main cash box (571) and the bank (521), payroll on with the Cameroon taxes, and each staff member's
     * monthly salary paid from the bank.
     */
    private function accountingAndPayroll($bid, User $owner)
    {
        // the model casts the column to an array (value() would too): read it from the model, keep what is there
        $mods = (array) Business::find($bid)->enabled_modules;
        $mods = array_merge($mods, BusinessTypes::modules('clinic'), ['account', 'accounting', 'payroll']);
        Business::where('id', $bid)->update(['enabled_modules' => json_encode(array_values(array_unique($mods)))]);

        $made = \App\Ledger\Services\LedgerSetup::install($bid, $owner->id);
        $this->info('Accounting: '.json_encode($made));
        $coa = fn ($code) => \App\Ledger\Ledger::forBusiness($bid, fn () => \App\Ledger\Models\ChartOfAccount::where('account_code', $code)->value('id'));
        $accounts = [];
        foreach ([['Main cash box', 'CASH-01', '571'], ['Bank - current account', '10005-00001-0123456789', '521']] as [$name, $no, $code]) {
            $id = DB::table('accounts')->where('business_id', $bid)->where('name', $name)->value('id');
            if (! $id) {
                $id = DB::table('accounts')->insertGetId(['business_id' => $bid, 'name' => $name, 'account_number' => $no, 'account_type_id' => null,
                    'created_by' => $owner->id, 'is_closed' => 0, 'chart_of_account_id' => $coa($code), 'created_at' => now(), 'updated_at' => now()]);
            }
            $accounts[$code] = $id;
            // what the hospital has on the day its books start here, as Payment Accounts records an opening balance (it posts)
            if (! DB::table('account_transactions')->where('account_id', $id)->where('sub_type', 'opening_balance')->exists()) {
                \App\AccountTransaction::createAccountTransaction(['amount' => $code === '521' ? 25000000 : 500000, 'account_id' => $id, 'type' => 'credit',
                    'sub_type' => 'opening_balance', 'operation_date' => now(), 'created_by' => $owner->id]);
            }
        }

        \App\Payroll\PayrollRules::ensureDefaults($bid);
        $pay = [
            'director' => [650000, 'Hospital director'], 'drche' => [450000, 'Medical doctor'], 'drfon' => [420000, 'Paediatrician'], 'drngwa' => [450000, 'Gynaecologist'],
            'pharmacy' => [250000, 'Pharmacist'], 'lab' => [200000, 'Laboratory technician'], 'nurse' => [180000, 'Nurse'], 'midwife' => [180000, 'Midwife'],
            'cashier' => [130000, 'Cashier'], 'reception' => [120000, 'Receptionist'],
        ];
        foreach ($pay as $u => [$salary, $title]) {
            $uid = User::where('username', $this->prefix.$u)->where('business_id', $bid)->value('id');
            if (! $uid || DB::table('payroll_staff')->where('business_id', $bid)->where('user_id', $uid)->exists()) {
                continue;
            }
            DB::table('payroll_staff')->insert(['business_id' => $bid, 'user_id' => $uid, 'basic_salary' => $salary, 'pay_type' => 'monthly', 'job_title' => $title,
                'joining_date' => Carbon::today()->subMonths(18)->startOfMonth()->toDateString(), 'cnps_no' => 'CNPS-'.str_pad((string) $uid, 6, '0', STR_PAD_LEFT),
                'payment_account_id' => $accounts['521'], 'bank_name' => 'Afriland First Bank', 'bank_account_no' => '10005-'.str_pad((string) $uid, 8, '0', STR_PAD_LEFT),
                'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->info('Payroll: '.DB::table('payroll_staff')->where('business_id', $bid)->count().' staff with a salary.');

        // ---- this year's budget: the standard lines (as the screen makes them), then the income and expenditure sheet
        \App\Ledger\Ledger::forBusiness($bid, function () use ($owner) {
            Auth::login($owner);
            if (! \App\Ledger\Models\BudgetLine::count()) {
                app(\App\Http\Controllers\Ledger\BudgetLineController::class)->standard();
            }
            $year = (int) Carbon::today()->year;
            if (\App\Ledger\Models\Budget::where('type', 'annual')->whereYear('start_date', $year)->exists()) {
                return;
            }
            $budget = \App\Ledger\Models\Budget::create([
                'title' => (string) $year, 'type' => 'annual', 'is_institutional' => true,
                'start_date' => $year.'-01-01', 'end_date' => $year.'-12-31', 'opening_balance' => 5000000, 'total_amount' => 0, 'status' => 'approved',
                'fiscal_year' => (string) $year, 'created_by' => $owner->id,
            ]);
            // a year of a district hospital, in FCFA
            $plan = ['701' => 60000000, '706' => 96000000, '601' => 36000000, '604' => 4800000, '605' => 6000000, '62' => 0, '624' => 3000000, '628' => 1200000,
                '632' => 1800000, '64' => 0, '641' => 1500000, '661' => 36360000, '664' => 5800000, '241' => 8000000, '244' => 2500000];
            $spent = 0;
            foreach ($plan as $code => $amount) {
                $line = \App\Ledger\Models\BudgetLine::where('code', $code)->where('is_header', 0)->first();
                if (! $line || $amount <= 0) {
                    continue;
                }
                \App\Ledger\Models\BudgetAllocation::updateOrCreate(['budget_id' => $budget->id, 'budget_line_id' => $line->id],
                    ['allocated_amount' => $amount, 'title' => $line->name, 'is_active' => true, 'created_by' => $owner->id, 'updated_by' => $owner->id]);
                if (in_array($line->section, ['expenditure', 'capital'], true)) {
                    $spent += $amount;
                }
            }
            $budget->update(['total_amount' => $spent, 'allocated_amount' => $spent, 'remaining_amount' => $spent]);
            $this->info('Budget '.$year.': '.\App\Ledger\Models\BudgetAllocation::where('budget_id', $budget->id)->count().' lines.');
        });
    }

    /** Medicines and supplies, each with its packs, prices, opening stock, batch and expiry. */
    private function stockPharmacy($bid, User $owner, BusinessLocation $loc)
    {
        // the product assistant works inside a signed-in session
        Auth::login($owner);
        $sess = app('session')->driver();
        $sess->start();
        $req = request();
        $req->setLaravelSession($sess);
        $biz = Business::find($bid);
        $sess->put('user.business_id', $bid);
        $sess->put('user.id', $owner->id);
        $sess->put('business', $biz->toArray());
        $sess->put('business.enable_product_expiry', 1);
        $sess->put('business.enable_lot_number', 1);
        $sess->put('currency', ['id' => $biz->currency_id, 'code' => 'XAF', 'symbol' => 'FCFA', 'thousand_separator' => ',', 'decimal_separator' => '.']);
        $sess->put('financial_year', ['start' => Carbon::now()->startOfYear()->toDateString(), 'end' => Carbon::now()->endOfYear()->toDateString()]);

        $soon = fn ($days) => Carbon::today()->addDays($days)->toDateString();
        $later = $soon(540);
        // [name, category, unit, price per unit, cost per unit, packs [[name, size, price]], opening qty (units), alert (units), expiry, lot]
        $items = [
            ['Paracetamol 500mg tablet', 'Analgesics', 'Tablet', 25, 12, [['Strip', 10, 200], ['Box', 100, 1500]], 3000, 200, $later, 'PCM-2611'],
            ['Ibuprofen 400mg tablet', 'Analgesics', 'Tablet', 30, 15, [['Strip', 10, 250]], 1500, 100, $later, 'IBU-2610'],
            ['Diclofenac 50mg tablet', 'Analgesics', 'Tablet', 25, 10, [['Strip', 10, 200]], 1000, 100, $later, 'DIC-2609'],
            ['Diclofenac 75mg injection', 'Injectables', 'Ampoule', 300, 150, [], 200, 30, $later, 'DIC-I-2610'],
            ['Amoxicillin 500mg capsule', 'Antibiotics', 'Capsule', 75, 40, [['Strip', 10, 700], ['Box', 100, 6500]], 2000, 200, $later, 'AMX-2611'],
            ['Amoxicillin 250mg/5ml suspension', 'Antibiotics', 'Bottle', 1500, 900, [], 40, 10, $soon(45), 'AMX-S-2508'],
            ['Amoxicillin + Clavulanic acid 625mg tablet', 'Antibiotics', 'Tablet', 300, 180, [['Box', 14, 4000]], 280, 42, $later, 'AUG-2610'],
            ['Ceftriaxone 1g injection', 'Injectables', 'Vial', 1500, 800, [], 18, 20, $later, 'CRO-2609'],
            ['Ciprofloxacin 500mg tablet', 'Antibiotics', 'Tablet', 100, 50, [['Strip', 10, 900]], 600, 60, $later, 'CIP-2611'],
            ['Cotrimoxazole 480mg tablet', 'Antibiotics', 'Tablet', 15, 7, [['Strip', 10, 120]], 2000, 200, $later, 'CTX-2610'],
            ['Metronidazole 250mg tablet', 'Antibiotics', 'Tablet', 20, 9, [['Strip', 10, 150]], 1500, 150, $later, 'MTZ-2611'],
            ['Metronidazole 500mg/100ml infusion', 'Infusions', 'Bottle', 1000, 550, [], 60, 15, $later, 'MTZ-IV-2610'],
            ['Doxycycline 100mg capsule', 'Antibiotics', 'Capsule', 50, 25, [['Strip', 10, 450]], 500, 50, $later, 'DOX-2611'],
            ['Azithromycin 500mg tablet', 'Antibiotics', 'Tablet', 500, 300, [['Box', 3, 1400]], 150, 30, $later, 'AZI-2610'],
            ['Artemether + Lumefantrine 20/120mg (Coartem) tablet', 'Antimalarials', 'Tablet', 110, 70, [['Pack', 24, 2500]], 192, 240, $later, 'ALU-2611'],
            ['Artesunate 60mg injection', 'Antimalarials', 'Vial', 2500, 1500, [], 45, 20, $later, 'ARS-2610'],
            ['Quinine 300mg tablet', 'Antimalarials', 'Tablet', 75, 40, [['Strip', 10, 700]], 400, 50, $later, 'QUI-2609'],
            ['Quinine 600mg injection', 'Antimalarials', 'Ampoule', 400, 200, [], 120, 30, $later, 'QUI-I-2611'],
            ['Albendazole 400mg tablet', 'Antiparasitics', 'Tablet', 200, 100, [], 300, 30, $later, 'ALB-2610'],
            ['Omeprazole 20mg capsule', 'Gastro', 'Capsule', 50, 22, [['Strip', 10, 450]], 1000, 100, $later, 'OME-2611'],
            ['Oral Rehydration Salts sachet', 'Gastro', 'Sachet', 100, 50, [['Box', 50, 4500]], 500, 50, $later, 'ORS-2610'],
            ['Zinc 20mg dispersible tablet', 'Gastro', 'Tablet', 50, 25, [['Strip', 10, 450]], 600, 60, $later, 'ZNC-2611'],
            ['Amlodipine 5mg tablet', 'Cardiovascular', 'Tablet', 50, 20, [['Strip', 10, 450]], 1200, 100, $later, 'AML-2610'],
            ['Nifedipine 20mg tablet', 'Cardiovascular', 'Tablet', 50, 22, [['Strip', 10, 450]], 800, 100, $later, 'NIF-2611'],
            ['Hydrochlorothiazide 25mg tablet', 'Cardiovascular', 'Tablet', 20, 8, [['Strip', 10, 180]], 900, 100, $later, 'HCT-2609'],
            ['Metformin 500mg tablet', 'Diabetes', 'Tablet', 30, 12, [['Strip', 10, 250]], 1500, 150, $later, 'MET-2611'],
            ['Glibenclamide 5mg tablet', 'Diabetes', 'Tablet', 20, 8, [['Strip', 10, 180]], 800, 100, $later, 'GLB-2610'],
            ['Ferrous sulfate + Folic acid tablet', 'Vitamins', 'Tablet', 10, 4, [['Strip', 10, 90]], 3000, 300, $later, 'FEF-2611'],
            ['Vitamin C 500mg tablet', 'Vitamins', 'Tablet', 15, 6, [['Strip', 10, 120]], 1500, 100, $later, 'VTC-2610'],
            ['Paracetamol 125mg/5ml syrup', 'Paediatrics', 'Bottle', 800, 450, [], 60, 15, $later, 'PCM-S-2611'],
            ['Salbutamol 100mcg inhaler', 'Respiratory', 'Inhaler', 3500, 2200, [], 12, 5, $later, 'SAL-2610'],
            ['Oxytocin 10 IU injection', 'Maternity', 'Ampoule', 500, 250, [], 80, 20, $later, 'OXY-2611'],
            ['Ringer lactate 500ml', 'Infusions', 'Bottle', 900, 500, [], 100, 30, $soon(70), 'RL-2602'],
            ['Sodium chloride 0.9% 500ml', 'Infusions', 'Bottle', 800, 450, [], 120, 30, $later, 'NS-2610'],
            ['Dextrose 5% 500ml', 'Infusions', 'Bottle', 800, 450, [], 90, 30, $later, 'D5-2611'],
            ['Gentamicin 80mg injection', 'Injectables', 'Ampoule', 300, 140, [], 150, 30, $later, 'GEN-2610'],
            ['Syringe 5ml', 'Consumables', 'Piece', 100, 40, [['Box', 100, 8000]], 1000, 200, $later, 'SYR-2611'],
            ['IV cannula 22G', 'Consumables', 'Piece', 500, 250, [], 200, 50, $later, 'CAN-2610'],
            ['Infusion giving set', 'Consumables', 'Piece', 500, 220, [], 200, 50, $later, 'IGS-2611'],
            ['Examination gloves (pair)', 'Consumables', 'Pair', 150, 60, [['Box', 50, 6000]], 1000, 100, $later, 'GLV-2610'],
            ['Cotton wool 100g', 'Consumables', 'Roll', 1000, 550, [], 50, 10, $later, 'COT-2611'],
            // asked for by the Ministry's monthly report (IPTp, nets, other ACTs, eclampsia)
            ['Sulfadoxine + Pyrimethamine 500/25mg tablet', 'Antimalarials', 'Tablet', 100, 50, [['Strip', 3, 300]], 900, 90, $later, 'SP-2611'],
            ['ASAQ 100/270mg tablet', 'Antimalarials', 'Tablet', 120, 70, [['Pack', 6, 700]], 300, 60, $later, 'ASAQ-2610'],
            ['Long-lasting insecticidal net', 'Supplies', 'Piece', 500, 2500, [], 80, 20, $later, 'LLIN-2610'],
            ['Magnesium sulfate 50% injection', 'Maternity', 'Ampoule', 800, 400, [], 40, 10, $later, 'MGS-2611'],
        ];
        $pa = new ProductAssistant();
        $n = 0;
        foreach ($items as [$pname, $cat, $unit, $price, $cost, $packs, $qty, $alert, $exp, $lot]) {
            if (DB::table('products')->where('business_id', $bid)->where('name', $pname)->exists()) {
                continue;
            }
            $catId = DB::table('categories')->where('business_id', $bid)->where('name', $cat)->value('id');
            $unitId = DB::table('units')->where('business_id', $bid)->whereNull('base_unit_id')->where('actual_name', $unit)->value('id');
            $r = $pa->create($owner, $bid, [
                'name' => $pname, 'kind' => 'stock',
                'category_id' => $catId, 'category_new' => $catId ? null : $cat,
                'unit_id' => $unitId, 'unit_new' => $unitId ? null : $unit,
                'packs' => array_map(fn ($p) => ['name' => $p[0], 'size' => $p[1], 'price' => $p[2]], $packs),
                'single' => true, 'price' => $price, 'cost' => $cost, 'cost_per' => 'u',
                'qty' => $qty, 'qty_per' => 'u', 'alert' => $alert, 'alert_per' => 'u',
                'location_id' => $loc->id, 'expiry' => $exp, 'lot' => $lot,
            ]);
            if (empty($r['ok'])) {
                $this->warn("$pname: ".json_encode($r['errors'] ?? $r));

                continue;
            }
            $n++;
        }
        $this->info("$n medicines and supplies added.");
    }
}
