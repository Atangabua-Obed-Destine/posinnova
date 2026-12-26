<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a share paid, by an expense or on a salary (App\Utils\StaffShares). */
class StaffSharePay extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['amount' => 'float', 'salary_month' => 'date'];

    public function expense()
    {
        return $this->belongsTo(Transaction::class, 'expense_id');
    }

    public function share()
    {
        return $this->belongsTo(StaffShare::class, 'staff_share_id');
    }
}
