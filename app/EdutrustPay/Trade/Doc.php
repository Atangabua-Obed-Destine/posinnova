<?php

namespace App\EdutrustPay\Trade;

use EdutrustPay\Contract\ContractVersion;
use EdutrustPay\Contract\Money;

/**
 * The group documents of contract 1.11 as this side writes them (trade, stock, move): amounts are decimal strings with two
 * decimals, quantities decimal strings with up to three, moments are UTC.
 */
class Doc
{
    public const SKU = '/^[A-Za-z0-9._-]{1,64}$/';

    public static function money($v): string
    {
        return Money::fromNumeric(number_format(round((float) $v, 2) + 0.0, 2, '.', ''))->value();
    }

    /** "4", "2.5": never "4.000", never "-0". */
    public static function qty($v): string
    {
        $s = rtrim(rtrim(number_format(round((float) $v, 3) + 0.0, 3, '.', ''), '0'), '.');

        return $s === '' || $s === '-0' ? '0' : $s;
    }

    public static function stamp(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }

    /** $places: the console knows the places of a shop (Console::speaks), so this shop says it does too. */
    public static function head(string $document, string $ref, bool $places = false): array
    {
        return ['document' => $document, 'version' => 1, 'contract_version' => $places ? Console::PLACES : ContractVersion::CURRENT, 'institution_ref' => $ref, 'generated_at' => self::stamp()];
    }
}
