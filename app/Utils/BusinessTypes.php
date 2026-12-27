<?php

namespace App\Utils;

use App\Business;
use Illuminate\Support\Str;

/**
 * What kind of business it is: clinic, pharmacy, supermarket, restaurant, hotel,
 * shop, warehouse or other. Chosen when the business registers, changeable in Business
 * settings. On registration the type switches on the matching features (a
 * clinic gets the hospital module, a restaurant tables and the kitchen, a hotel
 * rooms); a warehouse buys and sends goods to shops and never sells (App\Utils\Warehouse); for the others it later only decides the look of the business's own sign-in page
 * (/b/{slug}): its colours, its picture and the three things it lists.
 */
class BusinessTypes
{
    const TYPES = ['clinic', 'pharmacy', 'supermarket', 'restaurant', 'hotel', 'shop', 'furniture', 'warehouse', 'other'];

    /** What every new business gets (UltimatePOS's defaults). */
    const BASE_MODULES = ['purchases', 'add_sale', 'pos_sale', 'stock_transfers', 'stock_adjustment', 'expenses'];

    const EXTRA_MODULES = [
        'clinic' => ['hospital'],
        'restaurant' => ['tables', 'modifiers', 'service_staff', 'kitchen', 'booking'],
        'hotel' => ['hotel'],
    ];

    /**
     * Each type's look. brand: buttons and links; dark: its hover; light: soft
     * backgrounds; side: the picture half's gradient; icon: the big icon;
     * bubbles: the three small ones around it; feats: the icons of the list.
     */
    const LOOKS = [
        'clinic' => ['brand' => '#0f766e', 'dark' => '#115e59', 'light' => '#f0fdfa', 'side' => ['#f0fdfa', '#ccfbf1', '#a7f3d0'], 'icon' => 'fa-heartbeat',
            'bubbles' => ['fa-stethoscope', 'fa-user-md', 'fa-calendar-check'], 'feats' => ['fa-user-injured', 'fa-calendar-check', 'fa-prescription-bottle-alt']],
        'pharmacy' => ['brand' => '#15803d', 'dark' => '#166534', 'light' => '#f0fdf4', 'side' => ['#f0fdf4', '#dcfce7', '#bbf7d0'], 'icon' => 'fa-prescription-bottle-alt',
            'bubbles' => ['fa-pills', 'fa-capsules', 'fa-notes-medical'], 'feats' => ['fa-cash-register', 'fa-hourglass-half', 'fa-truck']],
        'supermarket' => ['brand' => '#1d4ed8', 'dark' => '#1e40af', 'light' => '#eff6ff', 'side' => ['#eff6ff', '#dbeafe', '#bfdbfe'], 'icon' => 'fa-shopping-cart',
            'bubbles' => ['fa-shopping-basket', 'fa-barcode', 'fa-apple-alt'], 'feats' => ['fa-cash-register', 'fa-barcode', 'fa-chart-line']],
        'restaurant' => ['brand' => '#c2410c', 'dark' => '#9a3412', 'light' => '#fff7ed', 'side' => ['#fff7ed', '#ffedd5', '#fed7aa'], 'icon' => 'fa-utensils',
            'bubbles' => ['fa-pizza-slice', 'fa-coffee', 'fa-receipt'], 'feats' => ['fa-chair', 'fa-fire', 'fa-chart-line']],
        'hotel' => ['brand' => '#1e3a8a', 'dark' => '#172554', 'light' => '#eef2ff', 'side' => ['#fffbeb', '#fef3c7', '#e0e7ff'], 'icon' => 'fa-concierge-bell',
            'bubbles' => ['fa-bed', 'fa-key', 'fa-coffee'], 'feats' => ['fa-bed', 'fa-file-invoice-dollar', 'fa-broom']],
        'shop' => ['brand' => '#7e22ce', 'dark' => '#6b21a8', 'light' => '#faf5ff', 'side' => ['#faf5ff', '#f3e8ff', '#e9d5ff'], 'icon' => 'fa-store',
            'bubbles' => ['fa-shopping-bag', 'fa-tags', 'fa-receipt'], 'feats' => ['fa-cash-register', 'fa-boxes', 'fa-user-friends']],
        'furniture' => ['brand' => '#854d0e', 'dark' => '#713f12', 'light' => '#fefce8', 'side' => ['#fffbeb', '#fef3c7', '#fde68a'], 'icon' => 'fa-couch',
            'bubbles' => ['fa-chair', 'fa-bed', 'fa-truck'], 'feats' => ['fa-file-signature', 'fa-truck', 'fa-store']],
        'warehouse' => ['brand' => '#0e7490', 'dark' => '#155e75', 'light' => '#ecfeff', 'side' => ['#ecfeff', '#cffafe', '#a5f3fc'], 'icon' => 'fa-warehouse',
            'bubbles' => ['fa-boxes', 'fa-truck', 'fa-clipboard-check'], 'feats' => ['fa-truck-loading', 'fa-store', 'fa-clipboard-check']],
        'other' => ['brand' => '#334155', 'dark' => '#1e293b', 'light' => '#f1f5f9', 'side' => ['#f8fafc', '#f1f5f9', '#e2e8f0'], 'icon' => 'fa-briefcase',
            'bubbles' => ['fa-chart-line', 'fa-receipt', 'fa-users'], 'feats' => ['fa-cash-register', 'fa-boxes', 'fa-chart-line']],
    ];

    /** The sign-in page's dark workspace panel: deep (its background) and accent (labels and highlights on it). */
    const PANEL = [
        'clinic' => ['deep' => '#062e2b', 'accent' => '#5eead4'],
        'pharmacy' => ['deep' => '#052e16', 'accent' => '#86efac'],
        'supermarket' => ['deep' => '#0b1f52', 'accent' => '#93c5fd'],
        'restaurant' => ['deep' => '#431407', 'accent' => '#fdba74'],
        'hotel' => ['deep' => '#0b1533', 'accent' => '#e5c07b'],
        'shop' => ['deep' => '#2e0b4a', 'accent' => '#d8b4fe'],
        'furniture' => ['deep' => '#2a1a05', 'accent' => '#fcd34d'],
        'warehouse' => ['deep' => '#083344', 'accent' => '#67e8f9'],
        'other' => ['deep' => '#0b1220', 'accent' => '#cbd5e1'],
    ];

    /** A known type, else 'other'. */
    public static function clean($type)
    {
        $type = strtolower(trim((string) $type));

        return in_array($type, self::TYPES, true) ? $type : 'other';
    }

    /** [type => "Clinic / hospital", ...] in the user's language. */
    public static function choices()
    {
        $out = [];
        foreach (self::TYPES as $t) {
            $out[$t] = __('bizlogin.type_'.$t);
        }

        return $out;
    }

    /** A new business's form opens with what is almost always right here: the platform's currency and the country. */
    public static function startForm($request, array $with = []): void
    {
        if ($request->session()->hasOldInput()) {
            return;   // sent back to correct something: what was typed stays
        }
        $c = \App\System::getCurrency();
        $with += ['currency_id' => optional($c)->id, 'country' => optional($c)->code === 'XAF' ? (app()->getLocale() === 'fr' ? 'Cameroun' : 'Cameroon') : null];
        $request->session()->now('_old_input', array_filter($with, fn ($v) => $v !== null && $v !== ''));
    }

    /** The features a new business of this type starts with. */
    public static function modules($type)
    {
        if (self::clean($type) === 'warehouse') {
            return array_values(array_diff(self::BASE_MODULES, ['add_sale', 'pos_sale']));
        }

        return array_values(array_unique(array_merge(self::BASE_MODULES, self::EXTRA_MODULES[self::clean($type)] ?? [])));
    }

    /** Business columns a new business of this type starts with (medicines need expiry dates and batches). */
    public static function settings($type)
    {
        if (self::clean($type) === 'furniture') {
            // goods are ordered with a deposit and delivered later: sales orders on (Business settings > Sales)
            return ['pos_settings' => json_encode((new BusinessUtil())->defaultPosSettings() + ['enable_sales_order' => 1])];
        }

        return in_array(self::clean($type), ['clinic', 'pharmacy'], true)
            ? ['enable_product_expiry' => 1, 'enable_lot_number' => 1]
            : [];
    }

    public static function look($type)
    {
        $t = self::clean($type);

        return self::LOOKS[$t] + self::PANEL[$t];
    }

    /** A business registered before types existed: guessed from what it uses, then its name. */
    public static function guess($business)
    {
        $raw = $business->enabled_modules;
        $mods = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        if (in_array('hospital', $mods, true)) {
            return 'clinic';
        }
        if (in_array('hotel', $mods, true)) {
            return 'hotel';
        }
        if (in_array('tables', $mods, true) || in_array('kitchen', $mods, true)) {
            return 'restaurant';
        }
        $name = Str::lower(Str::ascii((string) $business->name));
        foreach (['pharmac' => 'pharmacy', 'supermarch' => 'supermarket', 'supermarket' => 'supermarket', 'hotel' => 'hotel', 'restaurant' => 'restaurant',
            'clinic' => 'clinic', 'clinique' => 'clinic', 'hospital' => 'clinic', 'hopital' => 'clinic', 'medical' => 'clinic', 'medic' => 'clinic',
            'meuble' => 'furniture', 'furniture' => 'furniture', 'ameublement' => 'furniture', 'mobilier' => 'furniture',
            'entrepot' => 'warehouse', 'warehouse' => 'warehouse',
            'boutique' => 'shop', 'shop' => 'shop', 'store' => 'shop'] as $word => $type) {
            if (str_contains($name, $word)) {
                return $type;
            }
        }

        return 'other';
    }

    /** A free web name made from the business name: "GENT'S Doctor's PLAZA" -> gents-doctors-plaza (-2, -3 when taken). */
    public static function uniqueSlug($name, $except_id = null)
    {
        $base = Str::slug(str_replace(["'", '’'], '', (string) $name));
        if ($base === '') {
            $base = 'business';
        }
        $base = Str::limit($base, 60, '');
        $slug = $base;
        for ($n = 2; self::slugTaken($slug, $except_id); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    public static function slugTaken($slug, $except_id = null)
    {
        return Business::where('slug', $slug)->when($except_id, fn ($q) => $q->where('id', '!=', $except_id))->exists();
    }

    /** The business's web name, made (and saved) the first time it is needed. */
    public static function ensureSlug(Business $business)
    {
        if (empty($business->slug)) {
            $business->slug = self::uniqueSlug($business->name, $business->id);
            Business::where('id', $business->id)->update(['slug' => $business->slug]);
        }

        return $business->slug;
    }

    /** The business's type, guessed (not saved) when it has none yet. */
    public static function of(Business $business)
    {
        return ! empty($business->business_type) ? self::clean($business->business_type) : self::guess($business);
    }
}
