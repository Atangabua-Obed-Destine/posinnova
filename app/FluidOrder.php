<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: what the doctor asks for the fluid chart of a stay (App\Utils\FluidBalance). The one not ended counts. */
class FluidOrder extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['measure_urine' => 'boolean', 'catheter' => 'boolean', 'ended_at' => 'datetime', 'min_urine_ml_h' => 'float'];

    public function admission()
    {
        return $this->belongsTo(Admission::class);
    }

    public function orderedBy()
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }
}
