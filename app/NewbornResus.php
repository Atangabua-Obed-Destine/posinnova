<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: a newborn helped to breathe at birth (App\Utils\NewbornResus). */
class NewbornResus extends Model
{
    protected $table = 'newborn_resus';

    protected $guarded = ['id'];

    protected $casts = [
        'born_at' => 'datetime',
        'struck_at' => 'datetime',
        'meconium' => 'boolean',
        'cried' => 'boolean',
        'hr_ever' => 'boolean',
        'oxygen' => 'boolean',
        'hr' => 'array',
        'warnings' => 'array',
    ];

    public function delivery()
    {
        return $this->belongsTo(DeliveryRecord::class, 'delivery_record_id');
    }

    public function mother()
    {
        return $this->belongsTo(Contact::class, 'mother_contact_id');
    }

    public function baby()
    {
        return $this->belongsTo(Contact::class, 'baby_contact_id');
    }

    public function doneBy()
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function struckBy()
    {
        return $this->belongsTo(User::class, 'struck_by');
    }
}
