<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: see App\Utils\AdmissionBill. */
class AdmissionBedDay extends Model
{
    protected $table = 'admission_bed_days';

    protected $guarded = ['id'];
}
