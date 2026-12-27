<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova halls: what happened to a hire, shown on its page. */
class HallEvent extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
