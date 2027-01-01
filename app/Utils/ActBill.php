<?php

namespace App\Utils;

use App\ClinicProcedure;
use App\PatientProcedure;
use App\Visit;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: what the dentist (DentalCare) and the physiotherapist (PhysioCare) put on a patient's bill. Each is a
 * procedure of the clinic's list, billed as any other (ClinicProcedures): one invoice each, seen by the cashier, struck or
 * refunded the same way. Nothing here touches a bill that exists.
 */
class ActBill
{
    /** What the clinic does of this kind, with its price. */
    public static function acts($business_id, string $specialty)
    {
        return ClinicProcedures::offered((int) $business_id)->where('specialty', $specialty)->sortBy(fn ($p) => SharedTests::norm(ClinicProcedures::displayName($p)))->values();
    }

    public static function offers($business_id, string $specialty): bool
    {
        return ClinicProcedures::available() && ClinicProcedure::forBusiness($business_id)->where('is_active', 1)->where('specialty', $specialty)->exists();
    }

    /** The visit of today that a bill belongs to, when reception checked the patient in. */
    public static function visit($business_id, $contact_id): ?Visit
    {
        return Visit::where('business_id', $business_id)->where('contact_id', $contact_id)->whereDate('visit_date', today()->toDateString())->where('status', '!=', 'cancelled')
            ->orderByRaw("status = 'open' DESC")->orderByDesc('id')->first();
    }

    /** none (not on the bill) | free | due | partial | paid */
    public static function pay(?PatientProcedure $p): string
    {
        $s = $p ? ClinicProcedures::payState($p) : 'void';

        return in_array($s, ['void', 'refunded'], true) ? 'none' : $s;
    }

    /** $price: [amount, why] another price than the clinic's for this patient. Inside the caller's transaction. */
    public static function bill(ClinicProcedure $act, $contact_id, $user_id, bool $done, ?string $detail = null, int $qty = 1, ?array $price = null, ?string $findings = null): PatientProcedure
    {
        $v = self::visit($act->business_id, $contact_id);
        $p = ClinicProcedures::record((int) $act->business_id, $act, null, $v, (int) $contact_id, $findings, (int) $user_id, optional($v)->location_id,
            $price ? ['fee' => $price[0], 'list' => (float) $act->fee, 'reason' => (string) $price[1]] : null, ! $done, null, $detail, $qty);
        if (! $done && $p->visit_id) {
            $p->update(['visit_id' => null]);   // for another day perhaps: this visit must not ask whether it was done
        }

        return $p;
    }

    /** Takes off a bill on which nothing was paid; refused when something was. */
    public static function off(?PatientProcedure $p, string $why, $user_id): void
    {
        if (! $p || $p->struck_at) {
            return;
        }
        if ($no = ClinicProcedures::strikeBlocker($p)) {
            throw new TheatreException($no);
        }
        ClinicProcedures::strike($p, $why, (int) $user_id);
    }

    public static function price($v): ?float
    {
        $v = str_replace([' ', "\u{a0}", ','], ['', '', '.'], trim((string) $v));

        return is_numeric($v) && (float) $v >= 0 && (float) $v <= ClinicProcedures::FEE_MAX ? round((float) $v, 2) : null;
    }

    /** A number within its limits, or an error on its field ($as). */
    public static function num(array $in, $k, $min, $max, array &$err, string $what, int $dec = 0, ?string $as = null)
    {
        $v = str_replace([',', ' '], ['.', ''], is_scalar($in[$k] ?? '') ? trim((string) ($in[$k] ?? '')) : 'x');
        if ($v === '') {
            return null;
        }
        if (! is_numeric($v) || $v < $min || $v > $max) {
            $err[$as ?: $k] = __('theatre.e_value', ['what' => $what, 'min' => $min, 'max' => $max]);

            return null;
        }

        return $dec ? round((float) $v, $dec) : (int) round((float) $v);
    }

    public static function money($v): string
    {
        return number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2, '.', ' ');
    }

    /** The cashier is waited for before care, in this hospital, and this is not paid. */
    public static function unpaidFirst($business_id, string $pay): bool
    {
        return in_array($pay, ['none', 'due'], true) && (bool) ClinicSettings::get($business_id, 'pay_first');
    }

    /** May this person cross out what was written: who wrote it, the same day, or who may void a charge. */
    public static function mayStrike($by, $at, $u): bool
    {
        return $u->can('hospital_charge.void') || ((int) $by === (int) $u->id && $at && $at->isToday());
    }

    /** One act at a time for a patient: two people pressing together must not bill twice. */
    public static function alone($contact_id, callable $do)
    {
        return DB::transaction(function () use ($contact_id, $do) {
            DB::table('contacts')->where('id', $contact_id)->lockForUpdate()->value('id');

            return $do();
        });
    }
}
