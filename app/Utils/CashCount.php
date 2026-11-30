<?php

namespace App\Utils;

use App\CashRegister;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: counting the cash when a register closes.
 *
 * The expected cash is what the close screen has always shown: opening cash + cash sales - cash refunds -
 * cash expenses (CashRegisterUtil::getRegisterDetails). It is now kept on the register with what was
 * counted and the difference, so Month-end & control can show who closed short or over.
 *
 * "Blind count" (Business settings > Control, common_settings.pi_blind_cash_count): the cashier types what
 * is in the drawer without seeing the expected amount — the classic control, since a cashier who sees the
 * figure just confirms it.
 */
class CashCount
{
    /** Differences smaller than this are rounding, not short / over. */
    const TOLERANCE = 1;

    public static function settings($business_id)
    {
        $s = null;
        if ((int) session('user.business_id') === (int) $business_id) {
            $s = session('business.common_settings');
        }
        if ($s === null) {
            $raw = DB::table('business')->where('id', $business_id)->value('common_settings');
            $s = $raw ? json_decode($raw, true) : [];
        }

        return is_array($s) ? $s : [];
    }

    public static function blindOn($business_id)
    {
        return ! empty(self::settings($business_id)['pi_blind_cash_count']);
    }

    /** Cash that should be in the drawer of register $id now. */
    public static function expected($register_id)
    {
        $r = DB::table('cash_register_transactions')->where('cash_register_id', $register_id)->selectRaw("
            COALESCE(SUM(IF(transaction_type = 'initial', amount, 0)), 0)
            + COALESCE(SUM(IF(pay_method = 'cash' AND transaction_type = 'sell', amount, 0)), 0)
            - COALESCE(SUM(IF(transaction_type = 'refund' AND pay_method = 'cash', amount, 0)), 0)
            - COALESCE(SUM(IF(pay_method = 'cash' AND transaction_type = 'expense', amount, 0)), 0) AS expected")->first();

        return round((float) ($r->expected ?? 0), 4);
    }

    /**
     * Fill in the count of a register being closed. $counted null = nothing was counted.
     * Returns the columns to save.
     */
    public static function closing($register_id, $counted, $blind)
    {
        $expected = self::expected($register_id);
        if ($counted === null) {
            return ['expected_cash' => $expected, 'cash_difference' => null, 'count_mode' => null];
        }

        return ['expected_cash' => $expected, 'cash_difference' => round((float) $counted - $expected, 4), 'count_mode' => $blind ? 'blind' : 'shown'];
    }

    /** short / over / ok / none for a difference (null = not counted). */
    public static function state($difference)
    {
        if ($difference === null) {
            return 'none';
        }
        if ($difference <= -self::TOLERANCE) {
            return 'short';
        }

        return $difference >= self::TOLERANCE ? 'over' : 'ok';
    }
}
