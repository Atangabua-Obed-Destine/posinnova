<?php

namespace App\Analytics\Dashboards;

/** PosInnova dashboards: the list, in the order they are offered; each says who may open it. */
class Registry
{
    const ALL = [
        Hospital::KEY => Hospital::class,
        Hotel::KEY => Hotel::class,
        Owner::KEY => Owner::class,
    ];

    /** key => class, those this person may open in this business */
    public static function available($user, $business_id)
    {
        $out = [];
        foreach (self::ALL as $key => $cls) {
            try {
                if ($cls::available($user, $business_id)) {
                    $out[$key] = $cls;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return $out;
    }
}
