<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova maternity: a check of a mother or a baby after the birth (App\Utils\Postnatal). */
class PostnatalCheck extends Model
{
    protected $table = 'postnatal_checks';

    protected $guarded = ['id'];

    protected $casts = ['observed_at' => 'datetime', 'struck_at' => 'datetime', 'headache' => 'boolean', 'calf' => 'boolean', 'iron' => 'boolean',
        'convulsions' => 'boolean', 'indrawing' => 'boolean', 'vit_k' => 'boolean', 'eye_care' => 'boolean', 'cord_care' => 'boolean',
        'bf_first_hour' => 'boolean', 'skin_to_skin' => 'boolean'];

    public function delivery()
    {
        return $this->belongsTo(DeliveryRecord::class, 'delivery_record_id');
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
