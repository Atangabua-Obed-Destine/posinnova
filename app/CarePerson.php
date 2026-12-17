<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: somebody living with a patient who is followed, to test or to check (App\Utils\CareFollow). */
class CarePerson extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['checked_on' => 'date'];

    protected $table = 'care_people';

    public function care()
    {
        return $this->belongsTo(CareCase::class, 'case_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }
}
