<?php

use App\Enums\Role;

$superAdmin = Role::SuperAdmin->value;
$owner = Role::Owner->value;
$spv = Role::Spv->value;
$kasir = Role::Kasir->value;
$kitchen = Role::Kitchen->value;
$bar = Role::Bar->value;

$all = array_values(array_map(fn (Role $role) => $role->value, Role::cases()));

// Peran bisnis yang menjalankan operasional POS.
$pos = [$owner, $spv, $kasir];
// Peran yang melihat data operasional seluruh outlet.
$business = [$owner, $spv];
// Hanya owner yang boleh menyetujui aksi sensitif.
$ownerOnly = [$owner];

return [
    'roles' => [
        $superAdmin => 'Super Admin',
        $owner => 'Owner',
        $spv => 'SPV',
        $kasir => 'Kasir',
        $kitchen => 'Kitchen',
        $bar => 'Bar',
    ],

    'map' => [
        // POS & pesanan
        'pos.use' => $pos,
        'orders.view_all' => $business,
        'orders.void_paid.approve' => $ownerOnly,
        'shift.manage_own' => $pos,
        'shift.view_all' => $business,

        // Menu, modifier, resep, gambar menu
        'menu.manage' => $business,
        'modifier.manage' => $business,
        'menu.toggle_available' => $pos,
        'recipe.manage' => $business,

        // Bahan, stok, HPP
        'ingredient.manage' => $business,
        'stock.opname' => $business,
        'stock.waste' => $business,
        'hpp.view' => $business,
        'profit.view' => $business,

        // Belanja bahan (tidak menyentuh kas; approval owner)
        'purchase.view' => $business,
        'purchase.request' => [$owner, $spv, $kitchen, $bar],
        'purchase.receive' => [$owner, $spv, $kitchen, $bar],
        'purchase.approve' => $ownerOnly,

        // Kas harian & persetujuan
        'cash.view' => [$owner, $spv, $kasir],
        'cash.record' => $business,
        'cash.withdraw.request' => $pos,
        'cash.approve' => $ownerOnly,
        'cash.categories.manage' => $ownerOnly,

        // Laporan & diskon
        'reports.view' => $business,
        'discount.apply' => $business,
        'activity.view' => $ownerOnly,

        // Pengaturan, printer, akun
        'printers.manage' => $ownerOnly,
        'settings.manage' => $ownerOnly,
        'users.manage_staff' => $ownerOnly,
        'users.manage_owner' => [$superAdmin],
        'account.change_own_password' => $all,
        'account.change_own_pin' => $all,

        // Area stasiun kitchen/bar (dikembangkan pada fase inventory)
        'inventory.use' => [$kitchen, $bar],

        // Area teknis super admin - tanpa akses bisnis apa pun
        'system.storage' => [$superAdmin],
        'system.logs' => [$superAdmin],
    ],
];
