<?php
namespace App\Models;
use App\Models\Permission;

$permissions = [
    'view_users', 'edit_users', 'delete_users', 'create_users',
    'view_reports', 'export_data', 'manage_roles', 'assign_roles',
    'access_admin_panel', 'change_settings'
];

foreach ($permissions as $perm) {
    Permission::firstOrCreate(['name' => $perm]);
}

