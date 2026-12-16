<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: one payment promised by the family (App\Utils\SocialHelp). What is paid is read from the invoices. */
class SocialInstalment extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['due_date' => 'date'];
}
