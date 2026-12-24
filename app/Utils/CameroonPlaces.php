<?php

namespace App\Utils;

use Illuminate\Support\Str;

/**
 * Cameroon's ten regions and its main towns, so that a new business writes its
 * town and the region follows by itself. Typed by hand, the same region ended up
 * written in five ways ("North West", "NorthWest", "Nord-Ouest", "Bamenda"...).
 */
class CameroonPlaces
{
    const REGIONS = [
        'AD' => ['en' => 'Adamawa', 'fr' => 'Adamaoua'],
        'CE' => ['en' => 'Centre', 'fr' => 'Centre'],
        'ES' => ['en' => 'East', 'fr' => 'Est'],
        'EN' => ['en' => 'Far North', 'fr' => 'Extrême-Nord'],
        'LT' => ['en' => 'Littoral', 'fr' => 'Littoral'],
        'NO' => ['en' => 'North', 'fr' => 'Nord'],
        'NW' => ['en' => 'North-West', 'fr' => 'Nord-Ouest'],
        'SU' => ['en' => 'South', 'fr' => 'Sud'],
        'SW' => ['en' => 'South-West', 'fr' => 'Sud-Ouest'],
        'OU' => ['en' => 'West', 'fr' => 'Ouest'],
    ];

    const TOWNS = [
        'LT' => ['Douala', 'Edéa', 'Nkongsamba', 'Loum', 'Mbanga', 'Manjo', 'Melong', 'Penja', 'Njombé', 'Yabassi', 'Dibombari'],
        'CE' => ['Yaoundé', 'Mbalmayo', 'Obala', 'Bafia', 'Eséka', 'Nanga-Eboko', 'Akonolinga', 'Monatélé', 'Mbandjock', 'Nkoteng', 'Soa', 'Ntui', 'Mfou', 'Makak'],
        'NW' => ['Bamenda', 'Kumbo', 'Wum', 'Ndop', 'Nkambé', 'Mbengwi', 'Fundong', 'Batibo', 'Bali', 'Bafut', 'Ndu'],
        'SW' => ['Buea', 'Limbe', 'Kumba', 'Tiko', 'Mamfe', 'Muyuka', 'Mutengene', 'Mundemba', 'Menji', 'Ekondo-Titi', 'Idenau', 'Tombel', 'Bangem'],
        'OU' => ['Bafoussam', 'Dschang', 'Foumban', 'Mbouda', 'Bafang', 'Bangangté', 'Foumbot', 'Baham', 'Bandjoun', 'Tonga'],
        'ES' => ['Bertoua', 'Batouri', 'Abong-Mbang', 'Yokadouma', 'Garoua-Boulaï', 'Bélabo', 'Doumé', 'Lomié'],
        'SU' => ['Ebolowa', 'Kribi', 'Sangmélima', 'Ambam', 'Campo', 'Djoum', 'Zoétélé', 'Kyé-Ossi', 'Meyomessala'],
        'AD' => ['Ngaoundéré', 'Meiganga', 'Tibati', 'Banyo', 'Tignère', 'Ngaoundal'],
        'NO' => ['Garoua', 'Guider', 'Figuil', 'Poli', 'Tcholliré', 'Pitoa', 'Lagdo'],
        'EN' => ['Maroua', 'Kousséri', 'Mokolo', 'Yagoua', 'Mora', 'Kaélé', 'Maga', 'Mindif'],
    ];

    /** [code => name], in the page's language. */
    public static function regions(?string $lang = null): array
    {
        $l = ($lang ?: app()->getLocale()) === 'fr' ? 'fr' : 'en';

        return array_map(fn ($r) => $r[$l], self::REGIONS);
    }

    /** [town => region code], the largest first in each region. */
    public static function towns(): array
    {
        $out = [];
        foreach (self::TOWNS as $code => $towns) {
            $out += array_fill_keys($towns, $code);
        }

        return $out;
    }

    /** The region of a town, however it is typed ("yaounde", "BAMENDA "); null when it is not one of the list. */
    public static function regionOf(?string $town, ?string $lang = null): ?string
    {
        $key = Str::slug((string) $town);
        foreach (self::towns() as $name => $code) {
            if ($key !== '' && Str::slug($name) === $key) {
                return self::regions($lang)[$code];
            }
        }

        return null;
    }

    public static function isCameroon(?string $country): bool
    {
        return str_starts_with(Str::slug((string) $country), 'camero');
    }
}
