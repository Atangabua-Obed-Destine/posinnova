<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * PosInnova hotel: something a guest asked for over WhatsApp (App\Utils\HotelWhatsAppBot), shown to the
 * staff who do it (activity bubble, /hotel/requests) until it is done or refused; the guest is told.
 */
class HotelGuestRequest extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'done_at' => 'datetime', 'answer_sent' => 'boolean'];

    /** Every kind, in the order of the guest's menu. */
    const KINDS = ['towels', 'cleaning', 'supplies', 'laundry', 'food', 'late_checkout', 'extend', 'other', 'message', 'cancel'];

    /** Work for housekeeping. */
    const HOUSEKEEPING = ['towels', 'cleaning', 'supplies'];

    public function reservation()
    {
        return $this->belongsTo(HotelReservation::class, 'reservation_id');
    }

    public function room()
    {
        return $this->belongsTo(HotelRoom::class, 'room_id');
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('hotel_guest_requests.business_id', $business_id);
    }
}
