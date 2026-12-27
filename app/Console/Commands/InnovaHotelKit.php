<?php

namespace App\Console\Commands;

use App\Business;
use App\BusinessLocation;
use App\Contact;
use App\HotelRoom;
use App\HotelRoomType;
use App\HotelSitePhoto;
use App\User;
use App\Utils\BusinessTypes;
use App\Utils\Gym;
use App\Utils\Hotel;
use App\Utils\HotelServices;
use App\Utils\HotelSite;
use App\Utils\InnovaSetup;
use App\Utils\Pressing;
use App\Utils\ProductAssistant;
use App\Utils\ReadyRoles;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * php artisan innova:hotel-kit /path/to/folder --password=...      a hotel coming from another system, set up at once
 * php artisan innova:hotel-kit /path/to/folder --business=21       the same, into a business that already exists
 *
 * The folder holds kit.json (the hotel, its rooms, menu, guests, staff, what its website says) and the photos it names.
 * It stays outside the code: it holds people's names. Run again, it only adds what is missing: what the hotel changed
 * since then is never written over. Nothing is invented: a gym pass or a pressing price without a price stays off.
 */
class InnovaHotelKit extends Command
{
    protected $signature = 'innova:hotel-kit {folder : where kit.json and the photos are} {--business= : number of an existing business (default: create it)}
        {--password= : first password of every new account} {--until= : end of the subscription given to a new business (YYYY-MM-DD, default: 30 days)} {--dry : only say what would be done}';

    protected $description = 'Set up a hotel (rooms, menu, bar, gym, pressing, guests, staff, website) from a folder prepared from its old system';

    private array $kit = [];

    private string $lang = 'en';

    public function handle(): int
    {
        $dir = rtrim(str_replace('\\', '/', (string) $this->argument('folder')), '/');
        $this->kit = (array) json_decode((string) @file_get_contents($dir.'/kit.json'), true);
        if (empty($this->kit['business']['name'])) {
            $this->error('No readable kit.json in '.$dir);

            return 1;
        }
        $k = $this->kit;
        $this->lang = ($k['business']['lang'] ?? 'en') === 'fr' ? 'fr' : 'en';
        app()->setLocale($this->lang);
        $missing = array_filter(array_column($k['photos'] ?? [], 'file'), fn ($f) => ! is_file($dir.'/'.$f));
        if ($missing) {
            $this->error('Photos named in kit.json but not in the folder: '.implode(', ', $missing));

            return 1;
        }
        $biz = $this->option('business') ? Business::find($this->option('business')) : Business::where('slug', $k['business']['slug'] ?? '-')->first();
        if ($this->option('business') && ! $biz) {
            $this->error('No business #'.$this->option('business'));

            return 1;
        }
        $this->line(($biz ? 'Into #'.$biz->id.' '.$biz->name : 'New business: '.$k['business']['name']).'. In the folder: '.count($k['types'] ?? []).' types of room, '.collect($k['types'] ?? [])->sum(fn ($t) => count($t['rooms'] ?? [])).' rooms, '
            .collect($k['menu'] ?? [])->flatten(1)->count().' dishes and drinks, '.count($k['guests'] ?? []).' guests, '.count($k['staff'] ?? []).' staff, '.count($k['photos'] ?? []).' photos.');
        if ($this->option('dry')) {
            return 0;
        }
        $pw = (string) $this->option('password');
        $names = array_map(fn ($p) => $p['username'], array_merge($biz ? [] : [$k['owner']], $k['staff'] ?? []));
        $new = array_diff($names, User::where('business_id', optional($biz)->id)->pluck('username')->all());
        if ($new && mb_strlen($pw) < 8) {
            $this->error('Give --password (8 characters or more): '.count($new).' accounts to create.');

            return 1;
        }
        if ($taken = User::whereIn('username', $new)->pluck('username')->all()) {
            $this->error('Sign-in names already used by somebody else: '.implode(', ', $taken));

            return 1;
        }

        $biz = $biz ?: $this->create($pw);
        $owner = User::find($biz->owner_id);
        $this->signIn($owner, $biz);
        $loc = BusinessLocation::where('business_id', $biz->id)->orderBy('id')->first();
        $this->settings($biz, $loc);
        $this->rooms($biz->id, $owner->id);
        $cats = $this->menu($biz->id, $owner, $loc);
        $this->services($biz->id);
        $this->people($biz->id, $loc, $owner, $pw);
        $this->website($biz->fresh(), $dir, $cats, $owner->id);
        if (in_array('accounting', $k['modules'] ?? [], true)) {
            \App\Ledger\Ledger::forgetEnabledCache();
            $m = \App\Utils\HotelBooks::open($biz->id, $owner->id, $this->lang);
            $this->info('  The books: '.($m['new'] ? 'opened, ' : 'already open, ').$m['money'].' accounts for the money, '.$m['expenses'].' kinds of expense, '.$m['parts'].' parts of the house linked.');
        }
        Auth::logout();
        $this->info('Done: business #'.$biz->id.', '.rtrim((string) config('app.url'), '/').'/h/'.$biz->fresh()->slug);

        return 0;
    }

    private function create(string $pw): Business
    {
        $b = $this->kit['business'];
        $o = $this->kit['owner'];
        $until = $this->option('until') ? Carbon::parse($this->option('until')) : Carbon::today()->addDays(30);
        $biz = InnovaSetup::createClientBusiness(['name' => $b['name'], 'currency_id' => InnovaSetup::defaultCurrencyId(), 'time_zone' => 'Africa/Douala', 'country' => 'Cameroon', 'city' => $b['city']],
            ['first_name' => $o['first_name'], 'last_name' => $o['last_name'] ?? null, 'username' => $o['username'], 'password' => $pw, 'language' => $this->lang], $until);
        Business::where('id', $biz->id)->update(array_merge(['business_type' => 'hotel', 'currency_precision' => 0, 'date_format' => 'd/m/Y', 'time_format' => 24, 'currency_symbol_placement' => 'after',
            'slug' => BusinessTypes::uniqueSlug($b['slug'] ?? Str::slug($b['name']))], BusinessTypes::settings('hotel')));
        BusinessLocation::where('business_id', $biz->id)->orderBy('id')->first()->update(array_filter(['name' => $b['name'], 'landmark' => $b['landmark'] ?? null, 'city' => $b['city'], 'state' => $b['region'] ?? $b['city'],
            'mobile' => $b['phone'] ?? null, 'email' => $b['email'] ?? null, 'website' => $b['website'] ?? null]));
        $this->info('Business #'.$biz->id.' created, subscription until '.$until->toDateString().'.');

        return $biz->fresh();
    }

    /** Products are made by the same screens as by hand: they expect somebody signed in. */
    private function signIn(User $owner, Business $biz): void
    {
        Auth::login($owner);
        $s = app('session')->driver();
        $s->start();
        request()->setLaravelSession($s);
        $s->put('user', ['id' => $owner->id, 'business_id' => $biz->id, 'language' => $this->lang]);
        $s->put('business', $biz->toArray());
        $s->put('currency', ['id' => $biz->currency_id, 'code' => 'XAF', 'symbol' => 'FCFA', 'thousand_separator' => ',', 'decimal_separator' => '.']);
        $s->put('financial_year', ['start' => Carbon::now()->startOfYear()->toDateString(), 'end' => Carbon::now()->endOfYear()->toDateString()]);
    }

    /** The modules, open bills, how people pay, the rules of the hotel. */
    private function settings(Business $biz, BusinessLocation $loc): void
    {
        $k = $this->kit;
        $mods = array_values(array_unique(array_merge((array) $biz->enabled_modules, ['hotel'], $k['modules'] ?? [])));
        $pos = (array) json_decode((string) $biz->getRawOriginal('pos_settings'), true);
        $first = ! isset($pos['open_bills']);
        $pos += ['open_bills' => 1, 'open_bills_ticket' => 1];
        $labels = (array) json_decode((string) $biz->getRawOriginal('custom_labels'), true);
        if ($first) {
            $labels['payments'] = ['custom_pay_1' => 'Mobile Money'] + array_filter((array) ($labels['payments'] ?? []));
            $pay = (array) json_decode((string) $loc->default_payment_accounts, true);
            foreach (['cash', 'custom_pay_1', 'bank_transfer'] as $m) {
                $pay[$m] = ['is_enabled' => 1] + (array) ($pay[$m] ?? []);
            }
            foreach (['card', 'cheque', 'other', 'custom_pay_2', 'custom_pay_3', 'custom_pay_4', 'custom_pay_5', 'custom_pay_6', 'custom_pay_7'] as $m) {
                unset($pay[$m]['is_enabled']);
            }
            $loc->update(['default_payment_accounts' => json_encode($pay)]);
        }
        DB::table('business')->where('id', $biz->id)->update(['enabled_modules' => json_encode($mods), 'pos_settings' => json_encode($pos), 'custom_labels' => json_encode($labels)]);
        session()->put('business', $biz->fresh()->toArray());
        if (! DB::table('hotel_settings')->where('business_id', $biz->id)->exists()) {
            Hotel::saveSettings($biz->id, ['location_id' => $loc->id, 'charge_to_room' => 1] + ($k['hotel'] ?? []));
        }
        foreach ($k['tables'] ?? [] as $t) {
            DB::table('res_tables')->where('business_id', $biz->id)->where('name', $t)->exists()
                ?: DB::table('res_tables')->insert(['business_id' => $biz->id, 'location_id' => $loc->id, 'name' => $t, 'created_by' => $biz->owner_id, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function rooms(int $bid, int $uid): void
    {
        $n = 0;
        foreach ($this->kit['types'] ?? [] as $i => $t) {
            $type = HotelRoomType::where('business_id', $bid)->where('name', $t['name'])->first();
            if (! $type) {
                $type = HotelRoomType::create(['business_id' => $bid, 'name' => $t['name'], 'capacity' => $t['capacity'] ?? 2, 'rate_room_only' => $t['rate'], 'rate_bb' => $t['rate_bb'] ?? null, 'tourist_tax' => $t['tax'] ?? 0,
                    'sort_order' => $i + 1, 'site' => $t['site'] ?? null]);
                HotelServices::roomNight($type, $uid);
            }
            foreach ($t['rooms'] ?? [] as $no => $floor) {
                if (! HotelRoom::where('business_id', $bid)->where('number', (string) $no)->exists()) {
                    HotelRoom::create(['business_id' => $bid, 'room_type_id' => $type->id, 'number' => (string) $no, 'floor' => (string) $floor, 'hk_status' => 'clean']);
                    $n++;
                }
            }
        }
        $this->info("  $n rooms added.");
    }

    /** The menu: products without stock, by category. Returns the categories: name => number. */
    private function menu(int $bid, User $owner, BusinessLocation $loc): array
    {
        $unit = (int) DB::table('units')->where('business_id', $bid)->whereNull('base_unit_id')->orderBy('id')->value('id');
        $pa = new ProductAssistant();
        $cats = [];
        $n = 0;
        foreach ($this->kit['menu'] ?? [] as $cat => $rows) {
            foreach ($rows as [$name, $price]) {
                if (DB::table('products')->where('business_id', $bid)->where('name', $name)->exists()) {
                    continue;
                }
                $id = DB::table('categories')->where('business_id', $bid)->where('category_type', 'product')->where('name', $cat)->whereNull('deleted_at')->value('id');
                $r = $pa->create($owner, $bid, ['name' => $name, 'kind' => 'service', 'unit_id' => $unit, 'price' => $price, 'location_id' => $loc->id] + ($id ? ['category_id' => $id] : ['category_new' => $cat]));
                empty($r['ok']) ? $this->warn("  $name: ".json_encode($r['errors'] ?? $r, JSON_UNESCAPED_UNICODE)) : $n++;
            }
            $cats[$cat] = (int) DB::table('categories')->where('business_id', $bid)->where('name', $cat)->whereNull('deleted_at')->value('id');
        }
        $this->info("  $n dishes and drinks added.");

        return $cats;
    }

    /** The gym and the pressing: the usual passes, services and pieces, with the prices the folder gives. */
    private function services(int $bid): void
    {
        $k = $this->kit;
        if (in_array('gym', $k['modules'] ?? [], true)) {
            Gym::addUsualPlans($bid);
            foreach ($k['gym'] ?? [] as $kind => $price) { // "day": 2000, "months_1": 15000, "visits_10": 12000
                [$what, $x] = array_pad(explode('_', $kind), 2, null);
                \App\GymPlan::where('business_id', $bid)->where('kind', $what)->when($x, fn ($q) => $q->where($what === 'visits' ? 'visits' : 'months', $x))->where('price', 0)->update(['price' => $price, 'is_active' => 1]);
            }
        }
        if (in_array('halls', $k['modules'] ?? [], true)) {
            foreach ($k['halls'] ?? [] as $i => $h) { // name, capacity, about, caution, before, after (minutes), prices {"evening": [150000, 200000 at the weekend]}
                \App\Hall::firstOrCreate(['business_id' => $bid, 'name' => $h['name']], ['capacity' => $h['capacity'] ?? 0, 'about' => $h['about'] ?? null, 'caution' => $h['caution'] ?? 0, 'before_minutes' => $h['before'] ?? 0,
                    'after_minutes' => $h['after'] ?? 0, 'sort_order' => $i + 1, 'prices' => array_map(fn ($p) => array_filter(['p' => ((array) $p)[0] ?? 0, 'w' => ((array) $p)[1] ?? null]), $h['prices'] ?? [])]);
            }
            \App\Utils\Halls::addUsualExtras($bid);
            foreach ($k['hall_extras'] ?? [] as $x) { // [name, once | each day | each guest: event/day/guest, price, how many]
                \App\HallExtra::updateOrCreate(['business_id' => $bid, 'name' => $x[0]], ['per' => $x[1], 'price' => $x[2], 'quantity' => $x[3] ?? null, 'is_active' => 1]);
            }
        }
        if (in_array('pressing', $k['modules'] ?? [], true)) {
            Pressing::ensureServices($bid);
            Pressing::addUsualItems($bid);
            $services = Pressing::services($bid, false)->values();
            foreach ($k['pressing'] ?? [] as $i => $row) { // [piece, [price of the first service, of the second…], days]
                $item = \App\PressingItem::firstOrCreate(['business_id' => $bid, 'name' => $row[0]], ['ready_days' => $row[2] ?? 2, 'sort_order' => 100 + $i]);
                foreach ($row[1] as $j => $price) {
                    if ($price && $services->get($j)) {
                        \App\PressingPrice::firstOrCreate(['item_id' => $item->id, 'service_id' => $services[$j]->id], ['business_id' => $bid, 'price' => $price]);
                    }
                }
            }
        }
    }

    private function people(int $bid, BusinessLocation $loc, User $owner, string $pw): void
    {
        $n = 0;
        foreach ($this->kit['staff'] ?? [] as $p) {
            if (User::where('business_id', $bid)->where('username', $p['username'])->exists()) {
                continue;
            }
            $email = ! empty($p['email']) && ! User::where('email', $p['email'])->exists() ? $p['email'] : null;
            $u = User::create(['first_name' => $p['first_name'], 'last_name' => $p['last_name'] ?? null, 'username' => $p['username'], 'email' => $email, 'password' => bcrypt($pw), 'language' => $p['lang'] ?? $this->lang,
                'business_id' => $bid, 'user_type' => 'user', 'status' => 'active', 'allow_login' => 1, 'cmmsn_percent' => 0]);
            $u->syncRoles([ReadyRoles::add($bid, $p['role'], $this->lang)]);
            $u->givePermissionTo('location.'.$loc->id);
            $n++;
        }
        foreach (['hotel_manager', 'reception', 'housekeeper', 'waiter', 'pressing', 'gym', 'halls'] as $r) {
            ReadyRoles::add($bid, $r, $this->lang);
        }
        $g = 0;
        foreach ($this->kit['guests'] ?? [] as $p) {
            $had = Contact::where('business_id', $bid)->where(fn ($q) => $q->where('name', $p['name'])->when(! empty($p['mobile']), fn ($q) => $q->orWhere('mobile', $p['mobile'])))->exists();
            if (! $had) {
                $c = Hotel::guestContact($bid, $p, $owner->id);
                $c->update(array_filter(['dob' => $p['dob'] ?? null, 'address_line_1' => $p['address'] ?? null, 'city' => $p['city'] ?? null, 'custom_field1' => $p['id'] ?? null]));
                $g++;
            }
        }
        $this->info("  $n staff accounts, $g guests added.");
    }

    private function website(Business $biz, string $dir, array $cats, int $uid): void
    {
        $k = $this->kit;
        $bid = $biz->id;
        if (! empty($k['business']['logo']) && ! $biz->logo && is_file($from = $dir.'/'.$k['business']['logo'])) {
            $name = time().'_'.Str::random(6).'.'.pathinfo($from, PATHINFO_EXTENSION);
            if (@copy($from, public_path('uploads/business_logos/'.$name))) {
                Business::where('id', $bid)->update(['logo' => $name]);
            }
        }
        if (empty(Hotel::settings($bid)['site'])) {
            $s = $k['site'] ?? [];
            foreach (['food', 'bar'] as $w) {
                $s[$w.'_categories'] = array_values(array_filter(array_map(fn ($c) => $cats[$c] ?? null, $s[$w.'_categories'] ?? [])));
            }
            HotelSite::save($bid, $s);
        }
        if (! HotelSitePhoto::where('business_id', $bid)->exists()) {
            foreach ($k['photos'] ?? [] as $p) {
                $type = empty($p['type']) ? null : HotelRoomType::where('business_id', $bid)->where('name', $p['type'])->value('id');
                HotelSite::addPhoto($bid, $dir.'/'.$p['file'], $p['section'], $type, $uid, $p);
            }
        }
        $this->info('  '.HotelSitePhoto::where('business_id', $bid)->count().' photos on the website.');
    }
}
