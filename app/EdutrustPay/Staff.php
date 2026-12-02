<?php

namespace App\EdutrustPay;

use Illuminate\Support\Facades\DB;

/**
 * The staff list a body may see: number, name, department, post. Never pay,
 * never contact details. Department is the person's desk (their role here:
 * Pharmacist, Doctor, Cashier...), the post their job title on the payroll or,
 * for a doctor, their specialty. The supplier's support accounts are left out.
 */
class Staff
{
    /** @return array<int, array{number: ?string, name: string, department: ?string, designation: ?string}> */
    public static function list(int $businessId, string $asOf): array
    {
        $excluded = array_map('strtolower', (array) config('edutrustpay.staff_excluded_prefixes', []));

        $users = DB::table('users')->where('business_id', $businessId)->whereNull('deleted_at')
            ->where('user_type', 'user')->where('status', 'active')
            ->where('created_at', '<=', $asOf.' 23:59:59')
            ->get(['id', 'username', 'surname', 'first_name', 'last_name', 'clinic_specialty']);
        if ($users->isEmpty()) {
            return [];
        }

        $roles = DB::table('model_has_roles as m')->join('roles as r', 'r.id', '=', 'm.role_id')
            ->where('m.model_type', 'App\\User')->whereIn('m.model_id', $users->pluck('id'))
            ->get(['m.model_id', 'r.name'])->groupBy('model_id')
            ->map(fn ($g) => trim(preg_replace('/#\d+$/', '', (string) $g->first()->name)));

        $titles = \Schema::hasTable('payroll_staff')
            ? DB::table('payroll_staff')->where('business_id', $businessId)->whereIn('user_id', $users->pluck('id'))->pluck('job_title', 'user_id')
            : collect();

        return $users
            ->reject(fn ($u) => collect($excluded)->contains(fn ($p) => $p !== '' && str_starts_with(strtolower((string) $u->username), $p)))
            ->map(function ($u) use ($roles, $titles) {
                $name = trim(preg_replace('/\s+/', ' ', implode(' ', array_filter([$u->surname, $u->first_name, $u->last_name]))));
                $role = $roles[$u->id] ?? null;
                $post = ($titles[$u->id] ?? null) ?: ($u->clinic_specialty ?: null);

                return [
                    'number' => $u->username ? mb_substr((string) $u->username, 0, 120) : null,
                    'name' => mb_substr($name, 0, 120),
                    'department' => $role ? mb_substr($role, 0, 120) : null,
                    'designation' => $post ? mb_substr((string) $post, 0, 120) : null,
                ];
            })
            ->filter(fn ($p) => $p['name'] !== '')
            ->values()->all();
    }
}
