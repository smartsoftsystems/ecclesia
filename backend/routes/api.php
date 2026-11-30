<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\EntityController;
use App\Http\Controllers\Api\LiturgyController;
use App\Http\Controllers\Api\OrgUnitController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SyncController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::get('churches', [AuthController::class, 'churches']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    // Offline sync
    Route::get('sync/meta', [SyncController::class, 'meta']);
    Route::get('sync/pull', [SyncController::class, 'pull']);
    Route::post('sync/push', [SyncController::class, 'push']);

    // Hierarchy & administration
    Route::get('units/tree', [OrgUnitController::class, 'tree']);
    Route::put('levels/{rank}', [OrgUnitController::class, 'updateLevel']);
    Route::get('users', [OrgUnitController::class, 'users']);
    Route::post('users', [OrgUnitController::class, 'storeUser']);
    Route::post('users/{user}/roles', [OrgUnitController::class, 'assignRole']);
    Route::delete('roles/{assignment}', [OrgUnitController::class, 'revokeRole']);
    Route::put('users/{user}/password', [OrgUnitController::class, 'resetPassword']);
    Route::put('users/{user}/member', [OrgUnitController::class, 'linkMember']);

    // Reports (bird's-eye views)
    Route::get('reports/dashboard', [ReportController::class, 'dashboard']);
    Route::get('reports/finance', [ReportController::class, 'finance']);
    Route::get('reports/accounts/{account}/statement', [ReportController::class, 'accountStatement']);
    Route::get('reports/projects/{project}', [ReportController::class, 'project']);

    // Pastoral
    Route::get('liturgy', [LiturgyController::class, 'range']);
    Route::post('liturgy/generate', [LiturgyController::class, 'generate']);

    // Bookings workflow
    Route::get('bookings/availability', [BookingController::class, 'availability']);
    Route::post('bookings/{booking}/{action}', [BookingController::class, 'transition'])
        ->whereIn('action', ['approve', 'decline', 'reschedule', 'complete', 'cancel']);

    // Generic CRUD for every registered entity
    Route::get('entities/{entity}', [EntityController::class, 'index']);
    Route::post('entities/{entity}', [EntityController::class, 'store']);
    Route::get('entities/{entity}/{id}', [EntityController::class, 'show']);
    Route::put('entities/{entity}/{id}', [EntityController::class, 'update']);
    Route::delete('entities/{entity}/{id}', [EntityController::class, 'destroy']);
});
