<?php

namespace App\Http\Controllers;

use App\SellingPriceGroup;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Facades\DB;

class RoleController extends Controller
{
    /**
     * PosInnova: the platform's own rights. They come only from the configured administrator usernames
     * (AuthServiceProvider) and are never put in a role.
     */
    private const PLATFORM_PERMISSIONS = ['superadmin', 'manage_modules'];

    /**
     * The radio choices of the role form ("all" or "own only"): whoever holds one choice of a group
     * may give any choice of that group.
     */
    private const RADIO_GROUPS = [
        ['supplier.view', 'supplier.view_own'],
        ['customer.view', 'customer.view_own'],
        ['customer_irrespective_of_sell', 'customer_with_no_sell_one_month', 'customer_with_no_sell_three_month', 'customer_with_no_sell_six_month', 'customer_with_no_sell_one_year'],
        ['purchase.view', 'view_own_purchase'],
        ['stock_adjustment.view', 'view_own_stock_adjustment'],
        ['stock_transfer.view', 'stock_transfer.view_own'],
        ['purchase_requisition.view_all', 'purchase_requisition.view_own'],
        ['purchase_order.view_all', 'purchase_order.view_own'],
        ['direct_sell.view', 'view_own_sell_only'],
        ['so.view_all', 'so.view_own'],
        ['draft.view_all', 'draft.view_own'],
        ['quotation.view_all', 'quotation.view_own'],
        ['access_shipping', 'access_own_shipping'],
        ['all_expense.access', 'view_own_expense'],
        ['crud_all_bookings', 'crud_own_bookings'],
    ];

    /**
     * All Utils instance.
     */
    protected $moduleUtil;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(ModuleUtil $moduleUtil)
    {
        $this->moduleUtil = $moduleUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (! auth()->user()->can('roles.view')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');

            $roles = Role::where('business_id', $business_id)
                        ->select(['name', 'id', 'is_default', 'business_id']);

            return DataTables::of($roles)
                ->addColumn('action', function ($row) {
                    if (! $row->is_default || $row->name == 'Cashier#'.$row->business_id) {
                        $action = '';
                        if (auth()->user()->can('roles.update')) {
                            $action .= '<a href="'.action([\App\Http\Controllers\RoleController::class, 'edit'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary"><i class="glyphicon glyphicon-edit"></i> '.__('messages.edit').'</a>';
                        }
                        if (auth()->user()->can('roles.delete')) {
                            $action .= '&nbsp
                                <button data-href="'.action([\App\Http\Controllers\RoleController::class, 'destroy'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-outline tw-dw-btn-xs tw-dw-btn-error delete_role_button"><i class="glyphicon glyphicon-trash"></i> '.__('messages.delete').'</button>';
                        }

                        return $action;
                    } else {
                        return '';
                    }
                })
                ->editColumn('name', function ($row) use ($business_id) {
                    $role_name = str_replace('#'.$business_id, '', $row->name);
                    if (in_array($role_name, ['Admin', 'Cashier'])) {
                        $role_name = __('lang_v1.'.$role_name);
                    }

                    return $role_name;
                })
                ->removeColumn('id')
                ->removeColumn('is_default')
                ->removeColumn('business_id')
                ->rawColumns([1])
                ->make(false);
        }

        $ready = auth()->user()->can('roles.create') ? \App\Utils\ReadyRoles::missing(request()->session()->get('user.business_id')) : [];

        return view('role.index')->with(compact('ready'));
    }

    /** PosInnova: adds a ready-made role (App\Utils\ReadyRoles) in one click. */
    public function ready(Request $request)
    {
        if (! auth()->user()->can('roles.create')) {
            abort(403, 'Unauthorized action.');
        }
        $key = (string) $request->input('key');
        abort_unless(in_array($key, \App\Utils\ReadyRoles::KEYS, true), 404);
        $business_id = (int) $request->session()->get('user.business_id');
        if ($refused = $this->refusePermissions(\App\Utils\ReadyRoles::permissions($key), $business_id)) {
            return redirect('roles')->with('status', ['success' => 0, 'msg' => $refused]);
        }
        if (! in_array($key, \App\Utils\ReadyRoles::missing($business_id), true)) {
            return redirect('roles')->with('status', ['success' => 0, 'msg' => __('user.role_already_exists')]);
        }
        $role = DB::transaction(fn () => \App\Utils\ReadyRoles::add($business_id, $key));
        \App\Utils\AuditLog::write($role, 'role_added', self::auditNote($role, [], \App\Utils\ReadyRoles::permissions($key)), [], $business_id);

        return redirect('roles')->with('status', ['success' => 1, 'msg' => __('shopkit.roles_added', ['name' => explode('#', $role->name)[0]])]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if (! auth()->user()->can('roles.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $selling_price_groups = SellingPriceGroup::where('business_id', $business_id)
                                    ->active()
                                    ->get();

        $module_permissions = $this->moduleUtil->getModuleData('user_permissions');

        $common_settings = ! empty(session('business.common_settings')) ? session('business.common_settings') : [];

        $ready_roles = [];
        foreach (\App\Utils\ReadyRoles::keysFor($business_id) as $k) {
            $ready_roles[$k] = ['name' => \App\Utils\ReadyRoles::name($k), 'permissions' => \App\Utils\ReadyRoles::permissions($k)];
        }

        return view('role.create')
                ->with(compact('selling_price_groups', 'module_permissions', 'common_settings', 'ready_roles'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('roles.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) $request->session()->get('user.business_id');
        $permissions = $this->requestedPermissions($request);
        // PosInnova: what this user may put in a role (see refusePermissions)
        if ($refused = $this->refusePermissions($permissions, $business_id)) {
            return redirect('roles')->with('status', ['success' => 0, 'msg' => $refused]);
        }

        try {
            DB::beginTransaction();
            $role_name = $request->input('name');

            $count = Role::where('name', $role_name.'#'.$business_id)
                        ->where('business_id', $business_id)
                        ->count();
            if ($count == 0) {
                $is_service_staff = 0;
                if ($request->input('is_service_staff') == 1) {
                    $is_service_staff = 1;
                }

                $role = Role::create([
                    'name' => $role_name.'#'.$business_id,
                    'business_id' => $business_id,
                    'is_service_staff' => $is_service_staff,
                ]);

                $this->__createPermissionIfNotExists($permissions);

                if (! empty($permissions)) {
                    $role->syncPermissions($permissions);
                }
                db::commit();
                \App\Utils\AuditLog::write($role, 'role_added', self::auditNote($role, [], (array) $permissions), [], $business_id);
                $output = ['success' => 1,
                    'msg' => __('user.role_added'),
                ];
            } else {
                $output = ['success' => 0,
                    'msg' => __('user.role_already_exists'),
                ];
            }
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            db::rollBack();
            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect('roles')->with('status', $output);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        if (! auth()->user()->can('roles.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $role = Role::where('business_id', $business_id)
                    ->with(['permissions'])
                    ->find($id);
        $role_permissions = [];
        foreach ($role->permissions as $role_perm) {
            $role_permissions[] = $role_perm->name;
        }

        $selling_price_groups = SellingPriceGroup::where('business_id', $business_id)
                                    ->active()
                                    ->get();

        $module_permissions = $this->moduleUtil->getModuleData('user_permissions');

        $common_settings = ! empty(session('business.common_settings')) ? session('business.common_settings') : [];

        return view('role.edit')
            ->with(compact('role', 'role_permissions', 'selling_price_groups', 'module_permissions', 'common_settings'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    /** "Role Cashier · given: sell.view, ... · taken away: ..." for the activity log. */
    protected static function auditNote($role, array $before, array $after)
    {
        $list = function (array $p) {
            sort($p);
            $s = implode(', ', $p);

            return mb_strlen($s) > 600 ? mb_substr($s, 0, 597) . '...' : $s;
        };
        $added = array_values(array_diff($after, $before));
        $removed = array_values(array_diff($before, $after));
        $note = __('lang_v1.al_role', ['name' => explode('#', $role->name)[0]]);
        if ($added) {
            $note .= ' · ' . __('lang_v1.al_given', ['list' => $list($added)]);
        }
        if ($removed) {
            $note .= ' · ' . __('lang_v1.al_taken_away', ['list' => $list($removed)]);
        }

        return $note;
    }

    public function update(Request $request, $id)
    {
        if (! auth()->user()->can('roles.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = (int) $request->session()->get('user.business_id');
        // PosInnova: only a role of this business (any id used to be accepted: another business's role was renamed into this one)
        $role = Role::where('business_id', $business_id)->with('permissions')->findOrFail($id);
        $permissions = $this->requestedPermissions($request);
        if (! $this->moduleUtil->is_admin(auth()->user(), $business_id) && auth()->user()->hasRole($role->name)) {
            return redirect('roles')->with('status', ['success' => 0, 'msg' => __('user.role_own')]);
        }
        if ($refused = $this->refusePermissions($permissions, $business_id, $role)) {
            return redirect('roles')->with('status', ['success' => 0, 'msg' => $refused]);
        }

        try {
            $role_name = $request->input('name');

            $count = Role::where('name', $role_name.'#'.$business_id)
                        ->where('id', '!=', $id)
                        ->where('business_id', $business_id)
                        ->count();
            if ($count == 0) {
                if (! $role->is_default || $role->name == 'Cashier#'.$business_id) {
                    if ($role->name == 'Cashier#'.$business_id) {
                        $role->is_default = 0;
                    }

                    $is_service_staff = 0;
                    if ($request->input('is_service_staff') == 1) {
                        $is_service_staff = 1;
                    }
                    $role->is_service_staff = $is_service_staff;
                    $old_name = $role->name;
                    $before = $role->permissions->pluck('name')->all();
                    $role->name = $role_name.'#'.$business_id;
                    $role->save();

                    $this->__createPermissionIfNotExists($permissions);

                    if (! empty($permissions)) {
                        $role->syncPermissions($permissions);
                    }
                    $after = $role->fresh()->permissions->pluck('name')->all();
                    if ($old_name !== $role->name || array_diff($before, $after) || array_diff($after, $before)) {
                        \App\Utils\AuditLog::write($role, 'role_edited', ($old_name !== $role->name ? __('lang_v1.al_renamed', ['from' => explode('#', $old_name)[0]]) . ' · ' : '')
                            . self::auditNote($role, $before, $after), [], $business_id);
                    }

                    $output = ['success' => 1,
                        'msg' => __('user.role_updated'),
                    ];
                } else {
                    $output = ['success' => 0,
                        'msg' => __('user.role_is_default'),
                    ];
                }
            } else {
                $output = ['success' => 0,
                    'msg' => __('user.role_already_exists'),
                ];
            }
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect('roles')->with('status', $output);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('roles.delete')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $business_id = request()->user()->business_id;

                $role = Role::where('business_id', $business_id)->findOrFail($id);

                // PosInnova: a role still held by staff is not deleted (they would be left with no rights at all)
                $holders = DB::table('model_has_roles as mr')->join('users as u', 'u.id', '=', 'mr.model_id')
                    ->where('mr.role_id', $role->id)->where('mr.model_type', \App\User::class)->whereNull('u.deleted_at')->count();
                if ($holders > 0) {
                    return ['success' => false, 'msg' => trans_choice('user.role_in_use', $holders, ['count' => $holders])];
                }

                if (! $role->is_default || $role->name == 'Cashier#'.$business_id) {
                    \App\Utils\AuditLog::write($role, 'role_deleted', __('lang_v1.al_role', ['name' => explode('#', $role->name)[0]]), [], $business_id);
                    $role->delete();
                    $output = ['success' => true,
                        'msg' => __('user.role_deleted'),
                    ];
                } else {
                    $output = ['success' => 0,
                        'msg' => __('user.role_is_default'),
                    ];
                }
            } catch (\Exception $e) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

                $output = ['success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }

    /** The permissions the role form sends: the ticked boxes, the price groups and the radio choices. */
    private function requestedPermissions(Request $request): array
    {
        $permissions = (array) $request->input('permissions', []);
        foreach ((array) $request->input('spg_permissions', []) as $p) {
            $permissions[] = $p;
        }
        foreach ((array) $request->input('radio_option', []) as $p) {
            $permissions[] = $p;
        }

        return array_values(array_unique(array_filter(array_map(fn ($p) => is_scalar($p) ? trim((string) $p) : '', $permissions), fn ($p) => $p !== '')));
    }

    /**
     * PosInnova: why the signed-in user may not put these permissions in a role, or null when he may.
     *  - never the platform rights;
     *  - a location or a selling price group of this business only;
     *  - a non-admin gives only what he holds himself (what the role already has is kept as it is).
     */
    private function refusePermissions(array $permissions, int $business_id, ?Role $role = null): ?string
    {
        if (array_intersect($permissions, self::PLATFORM_PERMISSIONS)) {
            return __('user.role_perm_platform');
        }
        foreach ($permissions as $p) {
            if (preg_match('/^location\.(\d+)$/', $p, $m) && ! \App\BusinessLocation::where('business_id', $business_id)->where('id', $m[1])->exists()) {
                return __('user.role_perm_foreign');
            }
            if (preg_match('/^selling_price_group\.(\d+)$/', $p, $m) && ! SellingPriceGroup::where('business_id', $business_id)->where('id', $m[1])->exists()) {
                return __('user.role_perm_foreign');
            }
        }

        $actor = auth()->user();
        if ($this->moduleUtil->is_admin($actor, $business_id)) {
            return null;
        }
        $had = $role ? $role->permissions->pluck('name')->all() : [];
        $missing = array_values(array_filter(array_diff($permissions, $had), fn ($p) => ! $this->holds($actor, $p)));
        if (empty($missing)) {
            return null;
        }

        return __('user.role_perm_not_held', ['list' => implode(', ', array_slice($missing, 0, 8)).(count($missing) > 8 ? ' …' : '')]);
    }

    /** Does the user hold this permission (or, for a location or an all/own choice, its equivalent)? */
    private function holds($user, string $permission): bool
    {
        if ($user->can($permission)) {
            return true;
        }
        if (preg_match('/^location\.\d+$/', $permission)) {
            return $user->can('access_all_locations');
        }
        foreach (self::RADIO_GROUPS as $group) {
            if (in_array($permission, $group, true)) {
                foreach ($group as $choice) {
                    if ($user->can($choice)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Creates new permission if doesn't exist
     *
     * @param  array  $permissions
     * @return void
     */
    private function __createPermissionIfNotExists($permissions)
    {
        $exising_permissions = Permission::whereIn('name', $permissions)
                                    ->pluck('name')
                                    ->toArray();

        $non_existing_permissions = array_diff($permissions, $exising_permissions);

        if (! empty($non_existing_permissions)) {
            foreach ($non_existing_permissions as $new_permission) {
                $time_stamp = \Carbon::now()->toDateTimeString();
                Permission::create([
                    'name' => $new_permission,
                    'guard_name' => 'web',
                ]);
            }
        }
    }
}
