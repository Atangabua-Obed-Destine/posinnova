<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * PosInnova: a different price for one patient (App\Utils\PatientPrice). A doctor with the permission
 * "clinic.patient_price" bills a procedure, a lab test or a scan at another price than the clinic's (more, less
 * or free) with a reason; every change is kept here for the manager to look at.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('patient_price_changes')) {
            Schema::create('patient_price_changes', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('kind', 12);                                   // proc | lab | imaging
                $t->unsignedBigInteger('item_id');                        // patient_procedures / lab_request_lines / imaging_requests
                $t->unsignedBigInteger('consultation_id')->nullable();
                $t->unsignedInteger('contact_id');
                $t->unsignedInteger('transaction_id')->nullable();        // the invoice (none when made free)
                $t->string('name', 191);
                $t->decimal('list_fee', 22, 4);                           // the clinic's price at that moment
                $t->decimal('fee', 22, 4);                                // what the patient was charged
                $t->string('reason', 255);
                $t->unsignedInteger('changed_by');
                $t->timestamp('created_at')->nullable();
                $t->unsignedInteger('seen_by')->nullable();
                $t->timestamp('seen_at')->nullable();
                $t->index(['business_id', 'created_at']);
                $t->index(['business_id', 'seen_at']);
                $t->index(['kind', 'item_id']);
            });
        }
        // nobody has it until a role is given it (Admins always may)
        Permission::firstOrCreate(['name' => 'clinic.patient_price', 'guard_name' => 'web']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        Schema::dropIfExists('patient_price_changes');
    }
};
