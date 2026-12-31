<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BootController;
use App\Http\Controllers\CashController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\OptionGroupController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9]{1,18}');

Route::get('/auth', [AuthController::class, 'show']);
Route::post('/auth/setup', [AuthController::class, 'setup']);
Route::post('/auth/login', [AuthController::class, 'login']);

Route::middleware('masuk')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/password', [AuthController::class, 'password']);
    Route::get('/boot', BootController::class);
    Route::get('/menu/{id}/photo', [MenuController::class, 'photo']);

    // Hak akses per menu, diatur admin di halaman Pengguna.
    Route::middleware('boleh:kasir')->group(function () {
        Route::post('/orders', [OrderController::class, 'store']);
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
    Route::middleware('boleh:laporan')->group(function () {
        Route::get('/cash', [CashController::class, 'index']);
        Route::post('/cash', [CashController::class, 'store']);
        Route::post('/cash/transfer', [CashController::class, 'transfer']);
        Route::delete('/cash/{id}', [CashController::class, 'destroy']);
        Route::get('/sales', [OrderController::class, 'index']);
        Route::post('/orders/{id}/void', [OrderController::class, 'void']);
        Route::get('/shifts', [ShiftController::class, 'index']);
    });
    Route::middleware('boleh:stok')->group(function () {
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
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{id}', [UserController::class, 'update']);
        Route::delete('/users/{id}', [UserController::class, 'destroy']);
    });
});
