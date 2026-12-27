<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: a photo of a hotel's website (App\Utils\HotelSite). */
class HotelSitePhoto extends Model
{
    const SECTIONS = ['day', 'night', 'room', 'food', 'bar', 'gym', 'pressing', 'place'];

    protected $guarded = ['id'];

    public function url($width = 960)
    {
        $made = array_map('intval', explode(',', $this->widths));
        $fit = collect($made)->first(fn ($w) => $w >= $width) ?: end($made);

        return asset('uploads/hotel_site/'.$this->business_id.'/'.$this->file.'-'.$fit.'.webp');
    }

    public function srcset()
    {
        return implode(', ', array_map(fn ($w) => $this->url((int) $w).' '.$w.'w', explode(',', $this->widths)));
    }

    public function says($lang = null)
    {
        $lang = ($lang ?: app()->getLocale()) === 'fr' ? 'fr' : 'en';

        return $this->{'says_'.$lang} ?: $this->{'says_'.($lang === 'fr' ? 'en' : 'fr')};
    }
}
