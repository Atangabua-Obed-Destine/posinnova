<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a talk with somebody followed by the mental health team (App\Utils\MindCare). */
class MindTalk extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['held_on' => 'date', 'phq' => 'array', 'asked' => 'array', 'struck_at' => 'datetime'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }

    public function file()
    {
        return $this->belongsTo(MindFile::class, 'file_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'held_by');
    }
}
