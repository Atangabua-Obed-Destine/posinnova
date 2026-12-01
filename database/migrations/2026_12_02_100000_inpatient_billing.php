<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * PosInnova hospital: inpatient billing (App\Utils\AdmissionBill).
 *
 *  - wards: a daily bed rate and an admission fee; beds: an own rate (a private room)
 *  - admission_bed_days: each bed day posted once (unique admission + day), at the rate of the ward
 *    the patient spent it in, with its invoice
 *  - admissions.credit: money received and not used yet (the deposit, "caution"), held on the
 *    patient's account as an advance and used on the admission's charges
 *  - admission_money: every deposit, payment and refund of the stay, for the bill
 *  - hospital_services: priced services charged on a stay (injections, dressings...), each backed by
 *    a non-stock service product like the clinic packages
 *  - discharge / morgue release with a balance owed: who, how much, why
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('wards', function (Blueprint $table) {
            if (! Schema::hasColumn('wards', 'daily_rate')) {
                $table->decimal('daily_rate', 22, 4)->default(0)->after('total_beds');
                $table->decimal('admission_fee', 22, 4)->default(0)->after('daily_rate');
            }
        });
        Schema::table('beds', function (Blueprint $table) {
            if (! Schema::hasColumn('beds', 'daily_rate')) {
                $table->decimal('daily_rate', 22, 4)->nullable()->after('status');
            }
        });
        Schema::table('admissions', function (Blueprint $table) {
            if (! Schema::hasColumn('admissions', 'credit')) {
                $table->decimal('credit', 22, 4)->default(0)->after('deposit_amount');
                $table->unsignedBigInteger('admission_fee_transaction_id')->nullable()->after('credit');
                $table->decimal('discharge_balance', 22, 4)->nullable()->after('discharge_notes');
                $table->text('discharge_balance_reason')->nullable()->after('discharge_balance');
                $table->unsignedBigInteger('discharge_balance_by')->nullable()->after('discharge_balance_reason');
            }
        });

        if (! Schema::hasTable('admission_bed_days')) {
            Schema::create('admission_bed_days', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->unsignedBigInteger('admission_id');
                $table->date('day_key');
                $table->unsignedBigInteger('ward_id')->nullable();
                $table->unsignedBigInteger('bed_id')->nullable();
                $table->decimal('rate', 22, 4)->default(0);
                $table->unsignedInteger('transaction_id')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->unique(['admission_id', 'day_key']);
                $table->index('business_id');
            });
        }

        if (! Schema::hasTable('admission_money')) {
            Schema::create('admission_money', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->unsignedBigInteger('admission_id');
                $table->enum('kind', ['deposit', 'payment', 'refund']);
                $table->decimal('amount', 22, 4);
                $table->string('method', 50)->nullable();
                $table->unsignedInteger('transaction_payment_id')->nullable();
                $table->string('ref', 191)->nullable();
                $table->string('note', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['admission_id', 'kind']);
            });
        }

        if (! Schema::hasTable('hospital_services')) {
            Schema::create('hospital_services', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->enum('category', ['nursing', 'procedure', 'other'])->default('nursing');
                $table->string('name', 191);
                $table->decimal('price', 22, 4)->default(0);
                $table->unsignedInteger('product_id')->nullable();
                $table->unsignedInteger('variation_id')->nullable();
                $table->boolean('is_active')->default(1);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->softDeletes();
                $table->timestamps();
                $table->index(['business_id', 'is_active']);
            });
        }

        Schema::table('morgue_records', function (Blueprint $table) {
            if (! Schema::hasColumn('morgue_records', 'transaction_id')) {
                $table->unsignedInteger('transaction_id')->nullable()->after('total_fee_charged');
                $table->decimal('release_balance', 22, 4)->nullable()->after('transaction_id');
                $table->text('release_balance_reason')->nullable()->after('release_balance');
            }
        });

        // the running bill and the reports: bed days, admission fees and stay services are charge types of their own
        DB::statement("ALTER TABLE visit_charges MODIFY COLUMN charge_type ENUM('consultation','lab','imaging','pharmacy','ward_dispense','procedure','registration','anc','morgue','deposit','other','report','bed','admission','nursing') NOT NULL DEFAULT 'other'");

        foreach (['admission.discharge_unpaid', 'morgue.release_unpaid', 'hospital_service.manage'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        // who already sets the clinic's prices also sets the stay services' prices
        $this->grantTo('hospital_service.manage', 'clinic_package.manage');
    }

    private function grantTo($new, $holders_of)
    {
        $roles = DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('p.name', $holders_of)->pluck('rp.role_id');
        $pid = DB::table('permissions')->where('name', $new)->value('id');
        foreach ($roles as $rid) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
        }
    }

    public function down()
    {
        Schema::dropIfExists('admission_bed_days');
        Schema::dropIfExists('admission_money');
        Schema::dropIfExists('hospital_services');
    }
};
