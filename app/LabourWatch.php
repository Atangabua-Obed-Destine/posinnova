<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova maternity: a labour being watched (App\Utils\Partograph). */
class LabourWatch extends Model
{
    protected $table = 'labour_watches';

    protected $guarded = ['id'];

    protected $casts = ['started_at' => 'datetime', 'membranes_at' => 'datetime', 'ended_at' => 'datetime'];

    public function mother()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function checks()
    {
        return $this->hasMany(LabourCheck::class, 'labour_watch_id')->orderBy('observed_at')->orderBy('id');
    }

    public function delivery()
    {
        return $this->belongsTo(DeliveryRecord::class, 'delivery_record_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function endedBy()
    {
        return $this->belongsTo(User::class, 'ended_by');
    }
}
