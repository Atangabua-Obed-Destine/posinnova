<?php

namespace App\Utils;

/** PosInnova hospital: something the ward cupboard refuses (App\Utils\WardStock); the message says why. $ask: a question to answer first. */
class WardStockException extends \Exception
{
    public $ask = [];

    public static function ask(array $msgs): self
    {
        $e = new self(implode(' ', $msgs));
        $e->ask = $msgs;

        return $e;
    }
}
