<?php

use App\Modules\Loyalty\Http\Controllers\PointsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'feature:points'])->group(function () {
    Route::get('points', [PointsController::class, 'index'])->middleware('can:points.view')->name('points.index');
    Route::get('points/export', [PointsController::class, 'export'])->middleware('can:points.export')->name('points.export');
    Route::put('points/settings', [PointsController::class, 'updateSettings'])->middleware('can:settings.update')->name('points.settings');
    Route::post('customers/{customer}/points', [PointsController::class, 'adjust'])->middleware('can:points.adjust')->name('customers.points.adjust');
    Route::post('customers/{customer}/points/pack', [PointsController::class, 'sellPack'])->middleware('can:invoices.create')->name('customers.points.pack');
});
