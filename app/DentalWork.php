<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: what the dentist did on one day (App\Utils\DentalCare). */
class DentalWork extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['worked_at' => 'datetime', 'struck_at' => 'datetime', 'finished' => 'boolean', 'numb_n' => 'float'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'worked_by');
    }

    public function item()
    {
        return $this->belongsTo(DentalItem::class, 'item_id');
    }
}
