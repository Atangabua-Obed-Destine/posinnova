<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a medical or legal document (App\Utils\ClinicDocuments). Never deleted: voided with a reason. */
class ClinicDocument extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['issued_at' => 'datetime', 'voided_at' => 'datetime', 'handed_at' => 'datetime'];

    public function getFieldsAttribute()
    {
        return json_decode((string) $this->data, true) ?: [];
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
