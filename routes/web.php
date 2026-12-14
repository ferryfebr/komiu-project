<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashierController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PrintBridgeTestController;
use App\Http\Controllers\PrinterController;
use App\Http\Controllers\RawbtController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\StorageController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'role'])->group(function () {
    Route::get('/', [AuthController::class, 'home'])->name('home');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::get('/pos/next-number', [PosController::class, 'nextNumber'])->name('pos.next-number');
    Route::post('/pos/order', [PosController::class, 'store'])->name('pos.order');
    Route::put('/pos/order/{order}', [PosController::class, 'update'])->name('pos.order.update');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/completed', [OrderController::class, 'completed'])->name('orders.completed');
    Route::get('/orders/completed/export', [OrderController::class, 'export'])->name('orders.export');
    Route::post('/orders/{order}/pay', [OrderController::class, 'pay'])->name('orders.pay');
    Route::post('/orders/{order}/void', [OrderController::class, 'void'])->name('orders.void');
    Route::post('/orders/{order}/refund', [OrderController::class, 'refund'])->name('orders.refund');
    Route::post('/orders/{order}/bill', [OrderController::class, 'bill'])->name('orders.bill');
    Route::post('/orders/{order}/reprint', [OrderController::class, 'reprint'])->name('orders.reprint');

    Route::get('/reservasi', [ReservationController::class, 'index'])->name('reservations.index');
    Route::post('/reservasi', [ReservationController::class, 'store'])->name('reservations.store');
    Route::post('/reservasi/{reservation}/status', [ReservationController::class, 'updateStatus'])->name('reservations.status');
    Route::delete('/reservasi/{reservation}', [ReservationController::class, 'destroy'])->name('reservations.destroy');

    Route::get('/shift', [ShiftController::class, 'index'])->name('shift.index');
    Route::get('/shift/export', [ShiftController::class, 'export'])->name('shift.export');
    Route::post('/shift/open', [ShiftController::class, 'open'])->name('shift.open');
    Route::post('/shift/close', [ShiftController::class, 'close'])->name('shift.close');

    Route::post('/menu/{item}/toggle', [MenuController::class, 'toggle'])->name('menu.toggle');

    Route::get('/printbridge/test', [PrintBridgeTestController::class, 'show'])->name('printbridge.test');
    Route::get('/print/rawbt/pull', [RawbtController::class, 'pull'])->name('print.rawbt.pull');
    Route::post('/print/rawbt/{uuid}/ack', [RawbtController::class, 'ack'])->name('print.rawbt.ack');
    Route::get('/media/qris', [StorageController::class, 'showQris'])->name('storage.qris.show');

    Route::middleware('role:owner')->group(function () {
        Route::get('/log-aktivitas', [ActivityLogController::class, 'index'])->name('activity.index');
        Route::get('/log-aktivitas/export', [ActivityLogController::class, 'export'])->name('activity.export');

        Route::get('/kasir', [CashierController::class, 'index'])->name('cashiers.index');
        Route::put('/akun/owner', [CashierController::class, 'updateOwner'])->name('cashiers.owner.update');
        Route::post('/kasir', [CashierController::class, 'store'])->name('cashiers.store');
        Route::put('/kasir/{cashier}', [CashierController::class, 'update'])->name('cashiers.update');
        Route::post('/kasir/{cashier}/toggle', [CashierController::class, 'toggle'])->name('cashiers.toggle');
        Route::delete('/kasir/{cashier}', [CashierController::class, 'destroy'])->name('cashiers.destroy');

        Route::get('/storage', [StorageController::class, 'index'])->name('storage.index');
        Route::post('/storage/run', [StorageController::class, 'run'])->name('storage.run');
        Route::post('/storage/qris', [StorageController::class, 'uploadQris'])->name('storage.qris');
        Route::delete('/storage/qris', [StorageController::class, 'deleteQris'])->name('storage.qris.destroy');
        Route::get('/storage/export/aktivitas', [StorageController::class, 'exportActivity'])->name('storage.export.activity');
        Route::get('/storage/export/transaksi', [StorageController::class, 'exportOrders'])->name('storage.export.orders');
        Route::get('/storage/export/ringkasan', [StorageController::class, 'exportSummaries'])->name('storage.export.summaries');
        Route::get('/storage/export/shift', [StorageController::class, 'exportShifts'])->name('storage.export.shifts');

        Route::get('/menu', [MenuController::class, 'index'])->name('menu.index');
        Route::post('/menu/category', [MenuController::class, 'storeCategory'])->name('menu.category');
        Route::put('/menu/category/{category}', [MenuController::class, 'updateCategory'])->name('menu.category.update');
        Route::delete('/menu/category/{category}', [MenuController::class, 'destroyCategory'])->name('menu.category.destroy');
        Route::post('/menu/item', [MenuController::class, 'storeItem'])->name('menu.item');
        Route::put('/menu/{item}', [MenuController::class, 'update'])->name('menu.update');
        Route::delete('/menu/{item}', [MenuController::class, 'destroy'])->name('menu.destroy');

        Route::get('/printers', [PrinterController::class, 'index'])->name('printers.index');
        Route::post('/printers/refresh', [PrinterController::class, 'refreshStatus'])->name('printers.refresh');
        Route::post('/printers/{printer}/test', [PrinterController::class, 'testPrint'])->name('printers.test');
        Route::post('/printers/jobs/{job}/requeue', [PrinterController::class, 'requeue'])->name('printers.jobs.requeue');
    });
});
