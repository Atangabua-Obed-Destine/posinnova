<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova halls: the hire of a hall (rules in App\Utils\Halls, money in App\Utils\HallMoney). */
class HallBooking extends Model
{
    const STATUSES = ['request', 'quote', 'held', 'confirmed', 'done', 'cancelled', 'closed'];

    const EVENTS = ['wedding', 'traditional', 'funeral', 'birthday', 'meeting', 'seminar', 'church', 'party', 'other'];

    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'hold_until' => 'datetime', 'accepted_at' => 'datetime', 'confirmed_at' => 'datetime',
        'done_at' => 'datetime', 'cancelled_at' => 'datetime', 'reminded_at' => 'datetime'];

    public function hall()
    {
        return $this->belongsTo(Hall::class, 'hall_id');
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function times()
    {
        return $this->hasMany(HallTime::class, 'booking_id')->orderBy('starts_at');
    }

    public function lines()
    {
        return $this->hasMany(HallLine::class, 'booking_id')->orderBy('id');
    }

    public function events()
    {
        return $this->hasMany(HallEvent::class, 'booking_id')->orderByDesc('id');
    }

    /** Before the bill, dates and extras can still change. */
    public function open(): bool
    {
        return in_array($this->status, ['request', 'quote', 'held', 'confirmed'], true);
    }

    public function name(): string
    {
        return (string) ($this->title ?: $this->asked());
    }

    /** The person: as typed on the website, else the customer's file. */
    public function asked(): string
    {
        return (string) ($this->who ?: optional($this->contact)->name);
    }
}
