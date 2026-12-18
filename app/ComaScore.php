<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** One coma score reading (App\Utils\ComaScore). */
class ComaScore extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['observed_at' => 'datetime'];

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }
}
