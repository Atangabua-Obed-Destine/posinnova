<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: see App\Utils\AdmissionBill. */
class AdmissionMoney extends Model
{
    protected $table = 'admission_money';

    protected $guarded = ['id'];
}
