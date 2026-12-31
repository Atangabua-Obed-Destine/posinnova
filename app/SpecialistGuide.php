<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: a public guide of specialists (App\Utils\SpecialistGuides). */
class SpecialistGuide extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['managers' => 'array', 'is_public' => 'boolean'];

    public function places()
    {
        return $this->hasMany(SpecialistGuidePlace::class, 'guide_id')->orderBy('name');
    }

    public function lines()
    {
        return $this->hasMany(SpecialistGuideLine::class, 'guide_id');
    }
}
