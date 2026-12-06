<?php

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return [
    'models' => ['permission' => Permission::class, 'role' => Role::class],
    'table_names' => [
        'roles' => 'permission_roles', 'permissions' => 'permissions',
        'model_has_permissions' => 'model_has_permissions', 'model_has_roles' => 'model_has_roles',
        'role_has_permissions' => 'role_has_permissions',
    ],
    'column_names' => ['role_pivot_key' => 'role_id', 'permission_pivot_key' => 'permission_id', 'model_morph_key' => 'model_id', 'team_foreign_key' => 'organization_id'],
    'teams' => false,
    'register_permission_check_method' => false,
    'register_octane_reset_listener' => false,
    'events' => false,
    'cache' => ['expiration_time' => 86400, 'key' => 'spatie.permission.cache', 'store' => 'default'],
    'display_permission_in_exception' => false,
    'display_role_in_exception' => false,
    'enable_wildcard_permission' => false,
];
