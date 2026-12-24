<?php

namespace App\Utils;

use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/**
 * What a new business writes about itself, whether it signs up alone (/business/register)
 * or the administrator adds it (Superadmin > Businesses): what may be left out and is
 * filled in here, what is refused and how it is said, field by field.
 */
class SignUp
{
    /** Fills in what does not need asking: the region of a known town, the only currency, the clock, the usual year. */
    public static function prepare(Request $request): void
    {
        $with = [];
        if (! $request->filled('state') && ($region = CameroonPlaces::regionOf($request->input('city')))) {
            $with['state'] = $region;
        }
        if (! $request->filled('currency_id')) {
            $ids = (new BusinessUtil())->allCurrencies()->keys();
            if ($ids->count() === 1) {
                $with['currency_id'] = $ids->first();
            }
        }
        foreach (['time_zone' => config('app.timezone'), 'fy_start_month' => 1, 'accounting_method' => 'fifo'] as $k => $v) {
            if (! $request->filled($k)) {
                $with[$k] = $v;
            }
        }
        if ($request->filled('username')) {
            $with['username'] = self::userName($request->input('username'));
        }
        if ($request->filled('start_date')) {
            $with['start_date'] = self::day($request->input('start_date')) ?: $request->input('start_date');
        }
        $request->merge($with);
    }

    /** A telephone number used as the user name is kept in one form, however it is typed: "+237 671 00 00 00" -> 671000000. */
    public static function userName(?string $typed): string
    {
        $typed = trim((string) $typed);

        return preg_match('/^\+?[\d\s().-]{8,}$/', $typed) && strlen($key = PlanLevel::phoneKey($typed)) >= 8 ? $key : $typed;
    }

    /** At sign-in: the user name as typed, unless it is a telephone number nobody has in that form. */
    public static function signInName(?string $typed): string
    {
        $key = self::userName($typed);

        return $key === (string) $typed || User::where('username', $typed)->exists() ? (string) $typed : $key;
    }

    /** A day from the calendar of the page (2026-01-31) or written out in the installation's format; null when it is neither. */
    public static function day(?string $v): ?string
    {
        foreach (['Y-m-d', (string) config('constants.default_date_format')] as $f) {
            if ($f !== '' && ($d = \DateTime::createFromFormat('!'.$f, (string) $v)) && $d->format($f) === $v) {
                return Carbon::instance($d)->toDateString();
            }
        }

        return null;
    }

    /** @param bool $admin the administrator's form: the telephone is not asked for, the password rule is the usual one */
    public static function rules(bool $admin = false, bool $phone = false): array
    {
        return [
            'business_type' => ['nullable', Rule::in(BusinessTypes::TYPES)],
            'name' => 'required|max:255',
            'mobile' => [$phone ? 'required' : 'nullable', 'max:50', function ($k, $v, $fail) use ($phone) {
                if ($phone && strlen(PlanLevel::phoneKey($v)) < 8) {
                    $fail(__('plans.reg_phone_need'));
                }
            }],
            'city' => 'required|max:255',
            'state' => 'required|max:255',
            'country' => 'required|max:255',
            'currency_id' => 'required|numeric',
            'time_zone' => 'required|timezone',
            'start_date' => 'nullable|date',
            'website' => 'nullable|max:255',
            'fy_start_month' => 'required|integer|between:1,12',
            'accounting_method' => 'required|in:fifo,lifo,avco',
            'business_logo' => 'nullable|image|mimes:jpeg,jpg,png,gif,webp|max:5000',
            'surname' => 'nullable|max:10',
            'first_name' => 'required|max:255',
            'last_name' => 'nullable|max:255',
            'username' => 'required|min:4|max:255|unique:users,username',
            'email' => 'nullable|email|max:255|unique:users,email',
            'password' => ['required', $admin ? 'min:5' : 'min:6', 'max:255', function ($k, $v, $fail) use ($admin) {
                // the user name is often the shop's own number, which everyone has: it cannot be the password too
                $r = request();
                if (! $admin && in_array(self::userName($v), array_filter([$r->input('username'), PlanLevel::phoneKey($r->input('mobile'))]), true)) {
                    $fail(__('signup.e_password_name'));
                }
            }],
        ];
    }

    /** The sentence for each refusal, in the words of the page. */
    public static function messages(bool $admin = false): array
    {
        return [
            'name.required' => __('signup.e_name'), 'mobile.required' => __('plans.reg_phone_need'), 'city.required' => __('signup.e_city'), 'state.required' => __('signup.e_state'),
            'country.required' => __('signup.e_country'), 'currency_id.required' => __('signup.e_currency'), 'time_zone.required' => __('signup.e_zone'), 'time_zone.timezone' => __('signup.e_zone'),
            'first_name.required' => __('signup.e_first'), 'username.required' => __('signup.e_user'), 'username.min' => __('signup.e_user'), 'username.unique' => __('signup.e_user_taken'),
            'email.email' => __('signup.e_email'), 'email.unique' => __('signup.e_email_taken'), 'password.required' => __('signup.e_password', ['n' => $admin ? 5 : 6]), 'password.min' => __('signup.e_password', ['n' => $admin ? 5 : 6]),
            'business_logo.image' => __('signup.e_logo'), 'business_logo.mimes' => __('signup.e_logo'), 'business_logo.max' => __('signup.e_logo'), 'business_logo.uploaded' => __('signup.e_logo'),
            'business_type.in' => __('bizlogin.reg_type_required'), 'start_date.date' => __('signup.e_date'),
        ];
    }

    /**
     * The network fell while the business was being made: the answer never arrived and the same form comes again.
     * The owner made in the last hour, with the same business name and the same password, is that person.
     */
    public static function again(Request $request): ?User
    {
        $name = (string) $request->input('username');
        if ($name === '' || ! $request->filled('password') || RateLimiter::tooManyAttempts($key = 'signup-again:'.sha1($name), 6)) {
            return null;
        }
        $u = User::where('username', $name)->where('created_at', '>=', now()->subHour())->first();
        if (! $u || ! $u->business || (int) $u->business->owner_id !== (int) $u->id || $u->business->name !== $request->input('name')) {
            return null;
        }
        RateLimiter::hit($key, 3600);

        return Hash::check((string) $request->input('password'), $u->password) ? $u : null;
    }
}
