<?php

use App\Enums\Role;

$all = [
    Role::SuperAdmin->value,
    Role::Owner->value,
    Role::Spv->value,
    Role::Kasir->value,
];

$business = [
    Role::SuperAdmin->value,
    Role::Owner->value,
    Role::Spv->value,
];

$management = [
    Role::SuperAdmin->value,
    Role::Owner->value,
];

$system = [Role::SuperAdmin->value];

return [
    'roles' => [
        Role::SuperAdmin->value => 'Super Admin',
        Role::Owner->value => 'Owner',
        Role::Spv->value => 'SPV',
        Role::Kasir->value => 'Kasir',
    ],

    'map' => [
        'pos.use' => $all,
        'orders.view_all' => $business,
        'orders.void_paid.approve' => $management,
        'shift.manage_own' => $all,
        'shift.view_all' => $business,
        'menu.manage' => $business,
        'modifier.manage' => $business,
        'menu.toggle_available' => $all,
        'ingredient.manage' => $business,
        'recipe.manage' => $business,
        'stock.opname' => $business,
        'stock.waste' => $business,
        'hpp.view' => $business,
        'profit.view' => $business,
        'purchase.request' => $business,
        'purchase.receive' => $business,
        'purchase.approve' => $management,
        'cash.view' => $business,
        'cash.record' => $business,
        'cash.approve' => $management,
        'cash.categories.manage' => $management,
        'reports.view' => $business,
        'activity.view' => $management,
        'printers.manage' => $management,
        'settings.manage' => $management,
        'users.manage_staff' => $management,
        'users.manage_owner' => $system,
        'account.change_own_password' => $all,
        'system.storage' => $system,
        'system.logs' => $system,
    ],
];
