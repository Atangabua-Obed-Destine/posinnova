<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova halls: a hall, a garden or a meeting room that is hired out (App\Utils\Halls). */
class Hall extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['prices' => 'array', 'is_active' => 'boolean', 'on_site' => 'boolean'];

    /** The price of a part of the day, null when the hall is not hired that way. */
    public function price(string $slot, bool $weekend = false): ?float
    {
        $p = $this->prices[$slot] ?? null;
        if (! is_array($p) || ! isset($p['p']) || (float) $p['p'] <= 0) {
            return null;
        }

        return $weekend && isset($p['w']) && (float) $p['w'] > 0 ? (float) $p['w'] : (float) $p['p'];
    }

    /** The lowest price, for "from …". */
    public function from(): ?float
    {
        $all = array_filter(array_map(fn ($p) => (float) ($p['p'] ?? 0), (array) $this->prices));

        return $all ? min($all) : null;
    }
}
