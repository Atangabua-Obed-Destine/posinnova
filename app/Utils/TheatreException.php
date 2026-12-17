<?php

namespace App\Utils;

/** Something the theatre refuses (said to the person; $items: field => why), or asks about first ($ask; $why = a reason is needed). */
class TheatreException extends \Exception
{
    public $ask = [];

    public $why = false;

    public $items = [];

    public static function items(array $items): self
    {
        $e = new self(count($items) > 1 ? __('theatre.e_several') : reset($items));
        $e->items = $items;

        return $e;
    }

    public static function ask(array $ask, bool $why = false): self
    {
        $e = new self(__('theatre.ask'));
        $e->ask = array_values($ask);
        $e->why = $why;

        return $e;
    }
}
