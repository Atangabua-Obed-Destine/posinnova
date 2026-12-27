<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: oxygen put on the patient's bill (App\Utils\OxygenCare). */
class OxygenCharge extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['units' => 'float', 'price' => 'float', 'upto_at' => 'datetime'];

    public function course()
    {
        return $this->belongsTo(OxygenCourse::class, 'course_id');
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }
}
