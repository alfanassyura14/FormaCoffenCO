<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BootController;
use App\Http\Controllers\CashController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\OptionGroupController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9]{1,18}');
Route::pattern('file', '[0-9]{1,18}');

Route::get('/auth', [AuthController::class, 'show']);
Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('masuk')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/password', [AuthController::class, 'password']);
    Route::get('/boot', BootController::class);
    Route::get('/menu/{id}/photo', [MenuController::class, 'photo']);

    // Hak akses per menu, diatur admin di halaman Pengguna.
    Route::middleware('boleh:kasir')->group(function () {
        Route::post('/orders', [OrderController::class, 'store']);
        Route::get('/shift', [ShiftController::class, 'current']);
        Route::post('/shift/open', [ShiftController::class, 'open']);
        Route::post('/shift/close', [ShiftController::class, 'close']);
    });
    Route::middleware('boleh:barista')->group(function () {
        Route::get('/queue', [OrderController::class, 'queue']);
        Route::post('/queue', [OrderController::class, 'done']);
    });
    Route::middleware('boleh:dashboard')->group(function () {
        Route::get('/dashboard', DashboardController::class);
    });
    Route::middleware('boleh:refund')->group(function () {
        Route::get('/refunds', [RefundController::class, 'index']);
        Route::post('/refunds', [RefundController::class, 'store']);
        Route::get('/refunds/orders', [RefundController::class, 'search']);
        Route::get('/refunds/{id}', [RefundController::class, 'show']);
    });
    Route::middleware('boleh:laporan')->group(function () {
        Route::get('/cash', [CashController::class, 'index']);
        Route::post('/cash', [CashController::class, 'store']);
        Route::post('/cash/transfer', [CashController::class, 'transfer']);
        Route::delete('/cash/{id}', [CashController::class, 'destroy']);
        Route::get('/sales', [OrderController::class, 'index']);
        Route::get('/shifts', [ShiftController::class, 'index']);
    });
    Route::middleware('boleh:absen')->group(function () {
        Route::get('/attendance/me', [AttendanceController::class, 'mine']);
        Route::post('/attendance', [AttendanceController::class, 'clock']);
    });
    Route::middleware('boleh:jadwal')->group(function () {
        Route::get('/schedules', [ScheduleController::class, 'show']);
    });
    Route::middleware('boleh:cuti')->group(function () {
        Route::get('/leaves', [LeaveController::class, 'index']);
        Route::post('/leaves', [LeaveController::class, 'store']);
        Route::get('/leaves/{id}', [LeaveController::class, 'show']);
        Route::get('/leaves/{id}/files/{file}', [LeaveController::class, 'file']);
        Route::post('/leaves/{id}/cancel', [LeaveController::class, 'cancel']);
    });
    Route::middleware('boleh:stok')->group(function () {
        Route::get('/ingredients/template', [ImportController::class, 'template'])->defaults('kind', 'ingredients');
        Route::post('/ingredients/import', [ImportController::class, 'ingredients']);
        Route::post('/ingredients', [StockController::class, 'store']);
        Route::put('/ingredients/{id}', [StockController::class, 'update']);
        Route::delete('/ingredients/{id}', [StockController::class, 'destroy']);
        Route::post('/ingredients/{id}/in', [StockController::class, 'in']);
        Route::post('/ingredients/{id}/waste', [StockController::class, 'waste']);
        Route::post('/ingredients/{id}/count', [StockController::class, 'count']);
        Route::get('/moves', [StockController::class, 'moves']);
        Route::delete('/moves/{id}', [StockController::class, 'undo']);
    });
    Route::middleware('boleh:stok,po,menu')->group(function () {
        Route::get('/ingredients', [StockController::class, 'index']);
    });
    Route::middleware('boleh:po')->group(function () {
        Route::get('/purchases', [PurchaseController::class, 'index']);
        Route::post('/purchases', [PurchaseController::class, 'store']);
        Route::get('/purchases/{id}', [PurchaseController::class, 'show']);
        Route::put('/purchases/{id}', [PurchaseController::class, 'update']);
        Route::post('/purchases/{id}/receive', [PurchaseController::class, 'receive']);
        Route::delete('/purchases/{id}/receive', [PurchaseController::class, 'unreceive']);
        Route::post('/purchases/{id}/cancel', [PurchaseController::class, 'cancel']);
    });
    Route::middleware('boleh:supplier')->group(function () {
        Route::post('/suppliers', [SupplierController::class, 'store']);
        Route::put('/suppliers/{id}', [SupplierController::class, 'update']);
        Route::delete('/suppliers/{id}', [SupplierController::class, 'destroy']);
    });
    Route::middleware('boleh:supplier,po')->group(function () {
        Route::get('/suppliers', [SupplierController::class, 'index']);
    });
    Route::middleware('boleh:menu')->group(function () {
        Route::get('/menu/template', [ImportController::class, 'template'])->defaults('kind', 'menu');
        Route::post('/menu/import', [ImportController::class, 'menu']);
        Route::post('/menu', [MenuController::class, 'store']);
        Route::put('/menu/{id}', [MenuController::class, 'update']);
        Route::patch('/menu/{id}', [MenuController::class, 'active']);
        Route::delete('/menu/{id}', [MenuController::class, 'destroy']);
        Route::put('/menu/{id}/photo', [MenuController::class, 'setPhoto']);
        Route::delete('/menu/{id}/photo', [MenuController::class, 'removePhoto']);
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::put('/categories/{id}', [CategoryController::class, 'update']);
        Route::delete('/categories/{id}', [CategoryController::class, 'destroy']);
        Route::post('/groups', [OptionGroupController::class, 'store']);
        Route::put('/groups/{id}', [OptionGroupController::class, 'update']);
        Route::delete('/groups/{id}', [OptionGroupController::class, 'destroy']);
    });
    Route::middleware('boleh:setelan')->group(function () {
        Route::put('/settings', [SettingController::class, 'update']);
    });
    Route::middleware('admin')->group(function () {
        Route::get('/waiting', [BootController::class, 'waiting']);
        Route::post('/refunds/{id}/approve', [RefundController::class, 'approve']);
        Route::post('/refunds/{id}/reject', [RefundController::class, 'reject']);
        Route::get('/attendance', [AttendanceController::class, 'team']);
        Route::get('/attendance/{id}/{kind}', [AttendanceController::class, 'photo'])->whereIn('kind', ['in', 'out']);
        Route::get('/faces', [AttendanceController::class, 'people']);
        Route::post('/faces/{id}', [AttendanceController::class, 'register']);
        Route::delete('/faces/{id}', [AttendanceController::class, 'forget']);
        Route::put('/schedules', [ScheduleController::class, 'save']);
        Route::put('/schedules/shifts', [ScheduleController::class, 'shifts']);
        Route::post('/schedules/copy', [ScheduleController::class, 'copy']);
        Route::post('/leaves/{id}/approve', [LeaveController::class, 'approve']);
        Route::post('/leaves/{id}/reject', [LeaveController::class, 'reject']);
        Route::get('/users/template', [ImportController::class, 'template'])->defaults('kind', 'users');
        Route::post('/users/import', [ImportController::class, 'users']);
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{id}', [UserController::class, 'update']);
        Route::delete('/users/{id}', [UserController::class, 'destroy']);
    });
});
