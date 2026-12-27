<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** One thing that happened to an open bill (App\Utils\OpenBills). */
class OpenBillEvent extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['items' => 'array', 'amount' => 'float'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
