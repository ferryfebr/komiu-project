<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashController;
use App\Http\Controllers\CashierController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscountController;
use App\Http\Controllers\HppController;
use App\Http\Controllers\IngredientController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\ModifierController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OwnerApprovalController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PrintBridgeTestController;
use App\Http\Controllers\PrinterController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\RawbtController;
use App\Http\Controllers\RecipeController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StorageController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::get('/login/profil/{user}', [AuthController::class, 'showPin'])->name('login.pin');
    Route::post('/login/pin', [AuthController::class, 'loginWithPin'])->name('login.pin.submit');

    Route::get('/owner/login', [AuthController::class, 'showOwnerLogin'])->name('login.owner');
    Route::post('/owner/login', [AuthController::class, 'ownerLogin'])->name('login.owner.submit');

    Route::get('/system/login', [AuthController::class, 'showSystemLogin'])->name('login.system');
    Route::post('/system/login', [AuthController::class, 'systemLogin'])->name('login.system.submit');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'role'])->group(function () {
    Route::get('/', [AuthController::class, 'home'])->name('home');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard')->middleware('permission:reports.view');
    Route::middleware('permission:inventory.use')->group(function () {
        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::post('/inventory/bahan', [InventoryController::class, 'storeIngredient'])->name('inventory.ingredients.store');
        Route::put('/inventory/bahan/{ingredient}', [InventoryController::class, 'updateIngredient'])->name('inventory.ingredients.update');
        Route::post('/inventory/pemakaian', [InventoryController::class, 'usage'])->name('inventory.usage.store');
        Route::post('/inventory/pemakaian/{movement}/koreksi', [InventoryController::class, 'reverseUsage'])->name('inventory.usage.reverse');
    });

    Route::get('/diskon', [DiscountController::class, 'index'])->name('discount.index')->middleware('permission:discount.apply');
    Route::put('/diskon/{item}', [DiscountController::class, 'update'])->name('discount.update')->middleware('permission:discount.apply');

    Route::get('/pembelian', [PurchaseController::class, 'index'])->name('purchase.index')->middleware('permission:purchase.view');
    Route::post('/pembelian', [PurchaseController::class, 'store'])->name('purchase.store')->middleware('permission:purchase.request');
    Route::post('/pembelian/{purchaseRequest}/approve', [PurchaseController::class, 'approve'])->name('purchase.approve')->middleware('permission:purchase.approve');
    Route::post('/pembelian/{purchaseRequest}/reject', [PurchaseController::class, 'reject'])->name('purchase.reject')->middleware('permission:purchase.approve');
    Route::post('/pembelian/{purchaseRequest}/receive', [PurchaseController::class, 'receive'])->name('purchase.receive')->middleware('permission:purchase.receive');

    Route::get('/kas', [CashController::class, 'index'])->name('cash.index')->middleware('permission:cash.view');
    Route::post('/kas/ambil', [CashController::class, 'storeWithdrawal'])->name('cash.withdrawals.store')->middleware('permission:cash.withdraw.request');
    Route::post('/kas/ambil/{withdrawal}/approve', [CashController::class, 'approve'])->name('cash.withdrawals.approve')->middleware('permission:cash.approve');
    Route::post('/kas/ambil/{withdrawal}/reject', [CashController::class, 'reject'])->name('cash.withdrawals.reject')->middleware('permission:cash.approve');
    Route::post('/kas/manual', [CashController::class, 'manual'])->name('cash.manual')->middleware('permission:cash.record');
    Route::post('/owner-approval/verify', [OwnerApprovalController::class, 'verify'])->name('owner.approval.verify');

    Route::get('/pos', [PosController::class, 'index'])->name('pos.index')->middleware('permission:pos.use');
    Route::get('/pos/next-number', [PosController::class, 'nextNumber'])->name('pos.next-number')->middleware('permission:pos.use');
    Route::post('/pos/order', [PosController::class, 'store'])->name('pos.order')->middleware('permission:pos.use');
    Route::put('/pos/order/{order}', [PosController::class, 'update'])->name('pos.order.update')->middleware('permission:pos.use');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index')->middleware('permission:pos.use');
    Route::get('/orders/completed', [OrderController::class, 'completed'])->name('orders.completed')->middleware('permission:pos.use');
    Route::get('/orders/completed/export', [OrderController::class, 'export'])->name('orders.export')->middleware('permission:pos.use');
    Route::post('/orders/{order}/pay', [OrderController::class, 'pay'])->name('orders.pay')->middleware('permission:pos.use');
    Route::post('/orders/{order}/void', [OrderController::class, 'void'])->name('orders.void')->middleware('permission:pos.use');
    Route::post('/orders/{order}/refund', [OrderController::class, 'refund'])->name('orders.refund')->middleware('permission:pos.use');
    Route::post('/orders/{order}/bill', [OrderController::class, 'bill'])->name('orders.bill')->middleware('permission:pos.use');
    Route::post('/orders/{order}/reprint', [OrderController::class, 'reprint'])->name('orders.reprint')->middleware('permission:pos.use');

    Route::get('/shift', [ShiftController::class, 'index'])->name('shift.index')->middleware('permission:shift.manage_own');
    Route::get('/shift/export', [ShiftController::class, 'export'])->name('shift.export')->middleware('permission:shift.manage_own');
    Route::post('/shift/open', [ShiftController::class, 'open'])->name('shift.open')->middleware('permission:shift.manage_own');
    Route::post('/shift/close', [ShiftController::class, 'close'])->name('shift.close')->middleware('permission:shift.manage_own');
    Route::post('/shift/{shift}/close', [ShiftController::class, 'closeOther'])->name('shift.close.other')->middleware('permission:shift.view_all');

    Route::post('/menu/{item}/toggle', [MenuController::class, 'toggle'])->name('menu.toggle')->middleware('permission:menu.toggle_available');

    Route::get('/printbridge/test', [PrintBridgeTestController::class, 'show'])->name('printbridge.test')->middleware('permission:printers.manage');
    Route::get('/media/menu/{item}', [MenuController::class, 'image'])->name('menu.image')->middleware('permission:pos.use');
    Route::get('/print/rawbt/pull', [RawbtController::class, 'pull'])->name('print.rawbt.pull')->middleware('permission:pos.use');
    Route::post('/print/rawbt/{uuid}/ack', [RawbtController::class, 'ack'])->name('print.rawbt.ack')->middleware('permission:pos.use');
    Route::get('/media/qris', [StorageController::class, 'showQris'])->name('storage.qris.show')->middleware('permission:pos.use');

    Route::middleware('permission:activity.view')->group(function () {
        Route::get('/log-aktivitas', [ActivityLogController::class, 'index'])->name('activity.index');
        Route::get('/log-aktivitas/export', [ActivityLogController::class, 'export'])->name('activity.export');
    });

    Route::middleware('permission:users.manage_staff,users.manage_owner')->group(function () {
        Route::get('/kasir', [CashierController::class, 'index'])->name('cashiers.index');
        Route::post('/kasir', [CashierController::class, 'store'])->name('cashiers.store');
        Route::put('/kasir/{account}', [CashierController::class, 'update'])->name('cashiers.update');
        Route::post('/kasir/{account}/toggle', [CashierController::class, 'toggle'])->name('cashiers.toggle');
        Route::delete('/kasir/{account}', [CashierController::class, 'destroy'])->name('cashiers.destroy');
    });

    Route::put('/akun/password', [CashierController::class, 'updatePassword'])
        ->name('account.password')
        ->middleware('permission:account.change_own_password');

    Route::put('/akun/pin', [CashierController::class, 'updatePin'])
        ->name('account.pin')
        ->middleware('permission:account.change_own_pin');

    Route::middleware('permission:settings.manage')->group(function () {
        Route::get('/pengaturan', [SettingsController::class, 'index'])->name('settings.index');
        Route::post('/pengaturan/qris', [SettingsController::class, 'uploadQris'])->name('settings.qris');
        Route::delete('/pengaturan/qris', [SettingsController::class, 'deleteQris'])->name('settings.qris.destroy');
    });

    Route::middleware('permission:system.storage')->group(function () {
        Route::get('/storage', [StorageController::class, 'index'])->name('storage.index');
        Route::post('/storage/run', [StorageController::class, 'run'])->name('storage.run');
        Route::get('/storage/export/aktivitas', [StorageController::class, 'exportActivity'])->name('storage.export.activity');
        Route::get('/storage/export/transaksi', [StorageController::class, 'exportOrders'])->name('storage.export.orders');
        Route::get('/storage/export/ringkasan', [StorageController::class, 'exportSummaries'])->name('storage.export.summaries');
        Route::get('/storage/export/shift', [StorageController::class, 'exportShifts'])->name('storage.export.shifts');
    });

    Route::middleware('permission:menu.manage')->group(function () {
        Route::get('/menu', [MenuController::class, 'index'])->name('menu.index');
        Route::post('/menu/category', [MenuController::class, 'storeCategory'])->name('menu.category');
        Route::put('/menu/category/{category}', [MenuController::class, 'updateCategory'])->name('menu.category.update');
        Route::delete('/menu/category/{category}', [MenuController::class, 'destroyCategory'])->name('menu.category.destroy');
        Route::post('/menu/item', [MenuController::class, 'storeItem'])->name('menu.item');
        Route::put('/menu/{item}', [MenuController::class, 'update'])->name('menu.update');
        Route::delete('/menu/{item}', [MenuController::class, 'destroy'])->name('menu.destroy');
    });

    Route::middleware('permission:recipe.manage')->group(function () {
        Route::get('/menu/{item}/resep', [RecipeController::class, 'edit'])->name('menu.recipe');
        Route::put('/menu/{item}/resep', [RecipeController::class, 'update'])->name('menu.recipe.update');
    });

    Route::get('/hpp', [HppController::class, 'index'])->name('hpp.index')->middleware('permission:hpp.view');

    Route::middleware('permission:ingredient.manage')->group(function () {
        Route::get('/bahan', [IngredientController::class, 'index'])->name('ingredients.index');
        Route::post('/bahan', [IngredientController::class, 'store'])->name('ingredients.store');
        Route::put('/bahan/{ingredient}', [IngredientController::class, 'update'])->name('ingredients.update');
        Route::post('/bahan/{ingredient}/toggle', [IngredientController::class, 'toggle'])->name('ingredients.toggle');
        Route::delete('/bahan/{ingredient}', [IngredientController::class, 'destroy'])->name('ingredients.destroy');
    });

    Route::middleware('permission:modifier.manage')->group(function () {
        Route::get('/modifier', [ModifierController::class, 'index'])->name('modifiers.index');
        Route::post('/modifier/group', [ModifierController::class, 'storeGroup'])->name('modifiers.group.store');
        Route::put('/modifier/group/{group}', [ModifierController::class, 'updateGroup'])->name('modifiers.group.update');
        Route::delete('/modifier/group/{group}', [ModifierController::class, 'destroyGroup'])->name('modifiers.group.destroy');
        Route::post('/modifier/group/{group}/option', [ModifierController::class, 'storeOption'])->name('modifiers.option.store');
        Route::put('/modifier/option/{option}', [ModifierController::class, 'updateOption'])->name('modifiers.option.update');
        Route::delete('/modifier/option/{option}', [ModifierController::class, 'destroyOption'])->name('modifiers.option.destroy');
        Route::post('/modifier/option/{option}/effect', [ModifierController::class, 'storeEffect'])->name('modifiers.effect.store');
        Route::delete('/modifier/effect/{effect}', [ModifierController::class, 'destroyEffect'])->name('modifiers.effect.destroy');
    });

    Route::middleware('permission:stock.opname,stock.waste')->group(function () {
        Route::get('/stok', [StockController::class, 'index'])->name('stock.index');
        Route::post('/stok/waste', [StockController::class, 'waste'])->name('stock.waste');
        Route::post('/stok/opname', [StockController::class, 'opname'])->name('stock.opname');
    });

    Route::middleware('permission:printers.manage')->group(function () {
        Route::get('/printers', [PrinterController::class, 'index'])->name('printers.index');
        Route::post('/printers/refresh', [PrinterController::class, 'refreshStatus'])->name('printers.refresh');
        Route::post('/printers/{printer}/test', [PrinterController::class, 'testPrint'])->name('printers.test');
        Route::post('/printers/jobs/{job}/requeue', [PrinterController::class, 'requeue'])->name('printers.jobs.requeue');
    });
});
