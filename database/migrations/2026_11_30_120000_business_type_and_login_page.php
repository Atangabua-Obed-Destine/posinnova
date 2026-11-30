<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Each business's own sign-in page (/b/{slug}):
 *  - business.business_type: clinic, pharmacy, supermarket, restaurant, hotel, shop
 *    or other (decides the page's look; on registration also the features);
 *  - business.login_tagline: one short line under the name on that page.
 * Businesses already registered get a type guessed from what they use (hospital ->
 * clinic, hotel -> hotel, tables/kitchen -> restaurant, else from the name) and a
 * web name (slug) when they have none. A slug alone publishes nothing: a clinic's
 * public booking page still has its own switch.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('business', function (Blueprint $table) {
            if (! Schema::hasColumn('business', 'business_type')) {
                $table->string('business_type', 30)->nullable()->after('slug');
            }
            if (! Schema::hasColumn('business', 'login_tagline')) {
                $table->string('login_tagline', 150)->nullable()->after('business_type');
            }
        });

        $taken = DB::table('business')->whereNotNull('slug')->pluck('slug')->map(fn ($s) => strtolower($s))->all();
        foreach (DB::table('business')->orderBy('id')->get(['id', 'name', 'slug', 'business_type', 'enabled_modules']) as $b) {
            $update = [];
            if (empty($b->business_type)) {
                $update['business_type'] = $this->guess($b);
            }
            if (empty($b->slug)) {
                $base = Str::limit(Str::slug(str_replace(["'", '’'], '', (string) $b->name)), 60, '') ?: 'business';
                $slug = $base;
                for ($n = 2; in_array($slug, $taken, true); $n++) {
                    $slug = $base.'-'.$n;
                }
                $taken[] = $slug;
                $update['slug'] = $slug;
            }
            if ($update) {
                DB::table('business')->where('id', $b->id)->update($update);
            }
        }
    }

    // a copy of BusinessTypes::guess, so the migration does not depend on code that may change
    private function guess($b)
    {
        $mods = json_decode((string) $b->enabled_modules, true) ?: [];
        if (in_array('hospital', $mods, true)) {
            return 'clinic';
        }
        if (in_array('hotel', $mods, true)) {
            return 'hotel';
        }
        if (in_array('tables', $mods, true) || in_array('kitchen', $mods, true)) {
            return 'restaurant';
        }
        $name = Str::lower(Str::ascii((string) $b->name));
        foreach (['pharmac' => 'pharmacy', 'supermarch' => 'supermarket', 'supermarket' => 'supermarket', 'hotel' => 'hotel', 'restaurant' => 'restaurant',
            'clinic' => 'clinic', 'clinique' => 'clinic', 'hospital' => 'clinic', 'hopital' => 'clinic', 'medical' => 'clinic', 'medic' => 'clinic',
            'boutique' => 'shop', 'shop' => 'shop', 'store' => 'shop'] as $word => $type) {
            if (str_contains($name, $word)) {
                return $type;
            }
        }

        return 'other';
    }

    public function down()
    {
        Schema::table('business', function (Blueprint $table) {
            foreach (['login_tagline', 'business_type'] as $col) {
                if (Schema::hasColumn('business', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
