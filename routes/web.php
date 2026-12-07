<?php

use App\Modules\Core\Http\Controllers\AccountController;
use App\Modules\Core\Http\Controllers\AuditLogController;
use App\Modules\Core\Http\Controllers\Auth\LoginController;
use App\Modules\Core\Http\Controllers\Auth\PasswordResetController;
use App\Modules\Core\Http\Controllers\CurrentStoreController;
use App\Modules\Core\Http\Controllers\DashboardController;
use App\Modules\Core\Http\Controllers\FeatureController;
use App\Modules\Core\Http\Controllers\OrganizationController;
use App\Modules\Core\Http\Controllers\RoleController;
use App\Modules\Core\Http\Controllers\StoreController;
use App\Modules\Core\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
| Authentification (personnel du magasin). Le portail client aura son propre espace (phase 2).
*/
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:20,1');
    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::put('current-store', CurrentStoreController::class)->name('current-store.update');

    // Mon compte (chaque utilisateur, sans droit particulier)
    Route::get('account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('account', [AccountController::class, 'update'])->name('account.update');
    Route::put('account/password', [AccountController::class, 'password'])->middleware('throttle:10,1')->name('account.password');

    // Organisation
    Route::get('organization', [OrganizationController::class, 'edit'])->middleware('can:organization.view')->name('organization.edit');
    Route::put('organization', [OrganizationController::class, 'update'])->middleware('can:organization.update')->name('organization.update');

    // Magasins
    Route::get('stores', [StoreController::class, 'index'])->middleware('can:stores.view')->name('stores.index');
    Route::get('stores/create', [StoreController::class, 'create'])->middleware('can:stores.create')->name('stores.create');
    Route::post('stores', [StoreController::class, 'store'])->middleware('can:stores.create')->name('stores.store');
    Route::get('stores/{store}/edit', [StoreController::class, 'edit'])->middleware('can:stores.update')->name('stores.edit');
    Route::put('stores/{store}', [StoreController::class, 'update'])->middleware('can:stores.update')->name('stores.update');
    Route::delete('stores/{store}', [StoreController::class, 'destroy'])->middleware('can:stores.delete')->name('stores.destroy');

    // Utilisateurs
    Route::get('users', [UserController::class, 'index'])->middleware('can:users.view')->name('users.index');
    Route::get('users/export', [UserController::class, 'export'])->middleware('can:users.export')->name('users.export');
    Route::get('users/create', [UserController::class, 'create'])->middleware('can:users.create')->name('users.create');
    Route::post('users', [UserController::class, 'store'])->middleware('can:users.create')->name('users.store');
    Route::get('users/{user}/edit', [UserController::class, 'edit'])->middleware('can:users.update')->name('users.edit');
    Route::put('users/{user}', [UserController::class, 'update'])->middleware('can:users.update')->name('users.update');
    Route::post('users/{user}/invite', [UserController::class, 'invite'])->middleware(['can:users.update', 'throttle:10,1'])->name('users.invite');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->middleware('can:users.delete')->name('users.destroy');

    // Grades et permissions
    Route::get('roles', [RoleController::class, 'index'])->middleware('can:roles.view')->name('roles.index');
    Route::get('roles/create', [RoleController::class, 'create'])->middleware('can:roles.create')->name('roles.create');
    Route::post('roles', [RoleController::class, 'store'])->middleware('can:roles.create')->name('roles.store');
    Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->middleware('can:roles.view')->name('roles.edit');
    Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('can:roles.update')->name('roles.update');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('can:roles.delete')->name('roles.destroy');

    // Options activables
    Route::get('features', [FeatureController::class, 'edit'])->middleware('can:features.view')->name('features.edit');
    Route::put('features', [FeatureController::class, 'update'])->middleware('can:features.update')->name('features.update');

    // Journal d'audit (lecture seule)
    Route::get('audit', [AuditLogController::class, 'index'])->middleware('can:audit.view')->name('audit.index');
    Route::get('audit/export', [AuditLogController::class, 'export'])->middleware('can:audit.export')->name('audit.export');
});
