<?php

namespace App\Utils;

/** Something the medicine chart refuses (said to the person), or asks about first ($ask: item => ['msgs' => [], 'why' => bool]). */
class MedicineChartException extends \Exception
{
    public $ask = [];

    public $items = [];

    public static function items(array $items): self
    {
        $e = new self(reset($items) ?: '');
        $e->items = $items;

        return $e;
    }

    public static function ask(array $ask): self
    {
        $e = new self(__('medchart.ask'));
        $e->ask = $ask;

        return $e;
    }
}
