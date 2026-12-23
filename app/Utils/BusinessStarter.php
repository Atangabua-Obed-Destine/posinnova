<?php

namespace App\Utils;

use App\Category;
use App\VariationTemplate;

/**
 * PosInnova: what a new business finds ready the first time it opens, by its kind (BusinessTypes): the roles for its
 * staff (ReadyRoles), and for shops whose products come in colours and sizes, those lists; a furniture shop also
 * gets its usual categories. Everything can be changed or deleted afterwards.
 */
class BusinessStarter
{
    const LISTS = [
        'furniture' => ['colour', 'size'],
        'shop' => ['colour', 'size'],
    ];

    public static function prepare($business_id, $user_id, $type, $lang = 'fr')
    {
        $type = BusinessTypes::clean($type);
        $lang = $lang === 'en' ? 'en' : 'fr';
        foreach (ReadyRoles::AT_SIGN_UP[$type] ?? [] as $key) {
            ReadyRoles::add($business_id, $key, $lang);
        }
        foreach (self::LISTS[$type] ?? [] as $list) {
            $t = VariationTemplate::create(['name' => __('shopkit.list_'.$list, [], $lang), 'business_id' => $business_id]);
            $values = __('shopkit.list_'.$list.($type === 'furniture' && $list === 'size' ? '_furniture' : '').'_values', [], $lang);
            $t->values()->createMany(array_map(fn ($v) => ['name' => $v], (array) $values));
        }
        if ($type === 'furniture') {
            foreach ((array) __('shopkit.furniture_categories', [], $lang) as $name) {
                Category::create(['name' => $name, 'business_id' => $business_id, 'created_by' => $user_id, 'parent_id' => 0, 'category_type' => 'product']);
            }
        }
    }
}
