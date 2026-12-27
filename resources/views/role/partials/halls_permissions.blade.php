{{--
    PosInnova: halls permissions on the Roles screen (role/create, role/edit).
    With the halls module off, the halls permissions a role already holds are re-posted
    as hidden fields: RoleController syncs exactly what is posted.
--}}
@php
    $hp_perms = ['halls.view', 'halls.book', 'halls.manage', 'halls.setup'];
    $hp_has = $role_permissions ?? [];
@endphp
@if (in_array('halls', $enabled_modules))
    <div class="row check_group" id="halls_permissions">
        <div class="col-md-1">
            <h4>@lang('halls.module')</h4>
        </div>
        <div class="col-md-2">
            <div class="checkbox">
                <label>
                    <input type="checkbox" class="check_all input-icheck"> {{ __('role.select_all') }}
                </label>
            </div>
        </div>
        <div class="col-md-9">
            @foreach ($hp_perms as $hp_perm)
                <div class="col-md-12">
                    <div class="checkbox">
                        <label>
                            {!! Form::checkbox('permissions[]', $hp_perm, in_array($hp_perm, $hp_has), ['class' => 'input-icheck']) !!}
                            {{ __('halls.perm_' . str_replace('halls.', '', $hp_perm)) }}
                        </label>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    <hr>
@else
    @foreach ($hp_perms as $hp_perm)
        @if (in_array($hp_perm, $hp_has))
            <input type="hidden" name="permissions[]" value="{{ $hp_perm }}">
        @endif
    @endforeach
@endif
