<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Business Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during registration of a business.
    |
    */
    'edit_profile' => 'Edit Profile',
    'change_password' => 'Change Password',
    'current_password' => 'Current password',
    'new_password' => 'New password',
    'confirm_new_password' => 'Confirm new password',
    'user_management' => 'User Management',
    'roles' => 'Roles',
    'users' => 'Users',
    'manage_roles' => 'Manage roles',
    'all_roles' => 'All roles',
    'add_role' => 'Add role',
    'role_name' => 'Role Name',
    'permissions' => 'Permissions',
    'role_added' => 'Role added successfully',
    'role_already_exists' => 'Role with the same name already exists',
    'edit_role' => 'Edit role',
    'role_updated' => 'Role updated successfully',
    'role_deleted' => 'Role deleted successfully',
    'manage_users' => 'Manage users',
    'all_users' => 'All users',
    'name' => 'Name',
    'role' => 'Role',
    'add_user' => 'Add user',
    'user_added' => 'User added successfully',
    'role_is_default' => 'You can not modify this role',
    'edit_user' => 'Edit user',
    'leave_password_blank' => "Leave password field blank if you don't want to update password",
    'user_update_success' => 'User updated successfully',
    'user_delete_success' => 'User deleted successfully',
    // PosInnova: who may hand out rights
    'role_perm_platform' => "Platform rights (superadmin, modules) cannot be put in a role.",
    'role_perm_foreign' => "A location or a price group of another business cannot be given.",
    'role_perm_not_held' => "You can only give permissions you hold yourself. Not held by you: :list. Ask an admin to do it.",
    'role_own' => "You cannot change a role you hold yourself. Ask an admin to do it.",
    'role_in_use' => "This role is held by :count user. Give them another role first.|This role is held by :count users. Give them another role first.",
    'role_not_assignable' => "This role is not one of this business's roles.",
    'only_admin_gives_admin' => "Only an admin can make someone an admin.",
    'only_admin_changes_admin' => "Only an admin can change or delete an admin's account.",
    'cannot_delete_self' => "You cannot delete your own account.",
    'cannot_lock_self' => "You cannot deactivate your own account or switch off your own sign-in.",
    'cannot_change_own_role' => "You cannot change your own role. Ask another admin to do it.",
    'last_admin' => "This is the last active admin who can sign in. Make another user an admin first.",
];
