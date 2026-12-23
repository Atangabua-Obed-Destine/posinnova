<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** Someone asks a quotation for Business Plus (App\Utils\PlanQuotes). */
class PlanRequest extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['needs' => 'array', 'seen_at' => 'datetime'];

    public function quotes()
    {
        return $this->hasMany(PlanQuote::class, 'request_id')->orderByDesc('id');
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }
}
