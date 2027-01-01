<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: an eye exam, with the glasses prescribed (App\Utils\EyeCare). */
class EyeExam extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['seen_on' => 'date', 'until_on' => 'date', 'next_on' => 'date', 'due_on' => 'date', 'ordered_on' => 'date', 'ready_on' => 'date', 'given_on' => 'date', 'struck_at' => 'datetime', 'glasses' => 'boolean',
        'sph_r' => 'float', 'sph_l' => 'float', 'cyl_r' => 'float', 'cyl_l' => 'float', 'add_r' => 'float', 'add_l' => 'float', 'prism_r' => 'float', 'prism_l' => 'float', 'iop_r' => 'float', 'iop_l' => 'float', 'pd' => 'float'];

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
        return $this->belongsTo(User::class, 'seen_by');
    }
}
