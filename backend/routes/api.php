<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DecommissionController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DeviceTypeController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\PlaceController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
| Every route below /api answers JSON. "perm:x.y" = the user needs permission x.y (in the location the
| request touches, which the controller checks); "admin" = admins only.
*/

Route::get('/health', fn () => ['ok' => true]);

Route::middleware('throttle:login')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
});
Route::post('/logout', [AuthController::class, 'logout']);

Route::middleware(['auth:sanctum', 'account'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);

    Route::middleware('admin')->group(function () {
        Route::apiResource('users', UserController::class)->except('update');
        Route::patch('/users/{id}', [UserController::class, 'update']);
        Route::get('/roles', [RoleController::class, 'index']);
        Route::post('/roles', [RoleController::class, 'store']);
        Route::put('/roles/{id}', [RoleController::class, 'update']);
        Route::delete('/roles/{id}', [RoleController::class, 'destroy']);
    });

    Route::get('/locations', [LocationController::class, 'index']);
    Route::post('/locations', [LocationController::class, 'store'])->middleware('perm:locations.create');
    Route::patch('/locations/{id}', [LocationController::class, 'update'])->middleware('perm:locations.edit');
    Route::delete('/locations/{id}', [LocationController::class, 'destroy'])->middleware('perm:locations.delete');

    Route::get('/places', [PlaceController::class, 'index']);
    Route::post('/places', [PlaceController::class, 'store'])->middleware('perm:locations.edit,maps.create');
    Route::patch('/places/{id}', [PlaceController::class, 'update'])->middleware('perm:locations.edit');
    Route::delete('/places/{id}', [PlaceController::class, 'destroy'])->middleware('perm:locations.edit');

    Route::get('/device-types', [DeviceTypeController::class, 'index']);
    Route::post('/device-types', [DeviceTypeController::class, 'store'])->middleware('perm:device_types.create');
    Route::put('/device-types/order', [DeviceTypeController::class, 'order'])->middleware('perm:device_types.edit');
    Route::put('/device-types/{id}', [DeviceTypeController::class, 'update'])->middleware('perm:device_types.edit');
    Route::delete('/device-types/{id}', [DeviceTypeController::class, 'destroy'])->middleware('perm:device_types.delete');

    Route::get('/devices', [DeviceController::class, 'index'])->middleware('perm:devices.view');
    Route::post('/devices/bulk', [DeviceController::class, 'bulk'])->middleware('perm:devices.create');
    Route::get('/devices/{id}', [DeviceController::class, 'show'])->middleware('perm:devices.view');
    Route::post('/devices', [DeviceController::class, 'store'])->middleware('perm:devices.create');
    Route::put('/devices/{id}', [DeviceController::class, 'update'])->middleware('perm:devices.edit');
    Route::patch('/devices/{id}/status', [DeviceController::class, 'updateStatus'])->middleware('perm:devices.edit');
    Route::patch('/devices/{id}/place', [DeviceController::class, 'move'])->middleware('perm:devices.edit');
    Route::delete('/devices/{id}', [DeviceController::class, 'destroy'])->middleware('perm:devices.delete');
    // Without a request: needs approving requests and deleting devices in the device's location.
    Route::patch('/devices/{id}/decommission', [DecommissionController::class, 'decommissionNow'])->middleware('perm:devices.delete');

    Route::post('/decommission-requests', [DecommissionController::class, 'request'])->middleware('perm:requests.create');
    Route::get('/decommissioned-devices', [DecommissionController::class, 'decommissioned']);
});

Route::fallback(fn () => response()->json(['error' => 'Not found'], 404));
