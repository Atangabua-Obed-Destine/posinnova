<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: a price request (request for quotation) to several suppliers (App\Utils\PriceRequests). */
class PriceRequest extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['deadline' => 'datetime', 'approved_at' => 'datetime', 'opened_at' => 'datetime', 'closed_at' => 'datetime', 'allow_offers' => 'boolean'];

    public function lines()
    {
        return $this->hasMany(PriceRequestLine::class)->orderBy('sort')->orderBy('id');
    }

    public function suppliers()
    {
        return $this->hasMany(PriceRequestSupplier::class)->orderBy('id');
    }

    public function location()
    {
        return $this->belongsTo(BusinessLocation::class, 'location_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('business_id', $business_id);
    }

    /** Still taking answers: open, not closed by hand, deadline not passed. */
    public function takesAnswers()
    {
        return $this->status === 'open' && ! $this->closed_at && (! $this->deadline || $this->deadline->isFuture());
    }

    /** What the lists show: draft, open, closed (no more answers), ordered, cancelled. */
    public function stage()
    {
        if ($this->status === 'open' && ! $this->takesAnswers()) {
            return 'closed';
        }

        return $this->status;
    }
}
