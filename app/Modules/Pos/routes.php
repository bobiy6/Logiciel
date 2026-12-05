<?php

use App\Modules\Pos\Http\Controllers\PosController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'feature:pos'])->prefix('pos')->name('pos.')->group(function () {
    Route::get('/', [PosController::class, 'terminal'])->middleware('can:pos.view')->name('terminal');
    Route::post('register', [PosController::class, 'selectRegister'])->middleware('can:pos.view')->name('register');
    Route::post('open', [PosController::class, 'open'])->middleware('can:pos.open')->name('open');
    Route::post('checkout', [PosController::class, 'checkout'])->middleware('can:pos.create')->name('checkout');
    Route::get('sessions', [PosController::class, 'sessions'])->middleware('can:pos.view')->name('sessions.index');
    Route::get('sessions/{session}', [PosController::class, 'session'])->middleware('can:pos.view')->name('sessions.show');
    Route::get('sessions/{session}/print', [PosController::class, 'printSession'])->middleware('can:pos.view')->name('sessions.print');
    Route::post('sessions/{session}/close', [PosController::class, 'close'])->middleware('can:pos.close')->name('sessions.close');
    Route::post('sessions/{session}/cash', [PosController::class, 'cashMovement'])->middleware('can:pos.cash_movement')->name('sessions.cash');
    Route::get('sales', [PosController::class, 'sales'])->middleware('can:pos.view')->name('sales.index');
    Route::get('sales/export', [PosController::class, 'export'])->middleware('can:pos.export')->name('sales.export');
    Route::get('sales/{sale}', [PosController::class, 'show'])->middleware('can:pos.view')->name('sales.show');
    Route::get('sales/{sale}/print', [PosController::class, 'print'])->middleware('can:pos.view')->name('sales.print');
    Route::post('sales/{sale}/refund', [PosController::class, 'refund'])->middleware('can:pos.create')->name('sales.refund');
    Route::post('registers', [PosController::class, 'storeRegister'])->middleware('can:pos.manage')->name('registers.store');
    Route::put('registers/{register}', [PosController::class, 'updateRegister'])->middleware('can:pos.manage')->name('registers.update');
});
