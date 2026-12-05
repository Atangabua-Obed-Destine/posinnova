<?php

namespace App\Utils;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova (safety step 4): a patient who died is marked deceased (patient_details.deceased_at), from the death
 * recorded in a bed (discharge "died") or in the morgue register. Nobody books, checks in or admits them again,
 * their coming appointments are cancelled (so no reminder goes out), and their file says so. A mark made by
 * mistake is taken away with a reason (kept in the activity log).
 */
class Deceased
{
    public static function available(): bool
    {
        static $has = null;

        return $has ??= Schema::hasColumn('patient_details', 'deceased_at');
    }

    /** When this patient died, or null. */
    public static function at(int $business_id, $contact_id): ?Carbon
    {
        if (! $contact_id || ! self::available()) {
            return null;
        }
        $at = DB::table('patient_details')->where('business_id', $business_id)->where('contact_id', (int) $contact_id)->value('deceased_at');

        return $at ? Carbon::parse($at) : null;
    }

    /** Why nothing new can be started for this patient, or null. */
    public static function refusal(int $business_id, $contact_id): ?string
    {
        $at = self::at($business_id, $contact_id);

        return $at ? __('checks.patient_deceased', ['date' => $at->format('d/m/Y')]) : null;
    }

    /**
     * Marks the patient deceased (the earliest date given wins) and cancels their appointments from that day on.
     * Returns how many appointments were cancelled.
     */
    public static function mark(int $business_id, $contact_id, $when, string $source, $user_id = null): int
    {
        if (! $contact_id || ! self::available()) {
            return 0;
        }
        $when = $when ? Carbon::parse($when) : now();
        $row = DB::table('patient_details')->where('business_id', $business_id)->where('contact_id', (int) $contact_id)->first(['id', 'deceased_at']);
        if ($row && (! $row->deceased_at || Carbon::parse($row->deceased_at)->gt($when))) {
            DB::table('patient_details')->where('id', $row->id)->update(['deceased_at' => $when->toDateTimeString(), 'deceased_source' => mb_substr($source, 0, 20), 'updated_at' => now()]);
        }
        $n = 0;
        if (Schema::hasTable('clinic_appointments')) {
            $appts = \App\ClinicAppointment::where('business_id', $business_id)->where('contact_id', (int) $contact_id)
                ->whereIn('status', ['requested', 'confirmed'])->whereDate('date', '>=', $when->toDateString())->get();
            foreach ($appts as $a) {
                ClinicAppointments::release($a, 'cancelled', $user_id, __('checks.appt_cancel_deceased'));
                $n++;
            }
        }

        return $n;
    }

    /** A mark made by mistake taken away (who and why go to the activity log). */
    public static function unmark(int $business_id, $contact_id): void
    {
        if (self::available()) {
            DB::table('patient_details')->where('business_id', $business_id)->where('contact_id', (int) $contact_id)
                ->update(['deceased_at' => null, 'deceased_source' => null, 'updated_at' => now()]);
        }
    }
}
