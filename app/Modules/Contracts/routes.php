<?php

use App\Modules\Contracts\Http\Controllers\ContractController;
use App\Modules\Contracts\Http\Controllers\ContractPortalController;
use Illuminate\Support\Facades\Route;

Route::get('suivi/contrat/{token}', [ContractPortalController::class, 'show'])->middleware('throttle:60,1')->name('portal.contract');
Route::get('suivi/contrat/{token}/pdf', [ContractPortalController::class, 'pdf'])->middleware('throttle:30,1')->name('portal.contract.pdf');

Route::middleware(['auth', 'feature:contracts'])->group(function () {
    Route::get('contracts', [ContractController::class, 'index'])->middleware('can:contracts.view')->name('contracts.index');
    Route::get('contracts/export', [ContractController::class, 'export'])->middleware('can:contracts.export')->name('contracts.export');
    Route::get('contracts/create', [ContractController::class, 'create'])->middleware('can:contracts.create')->name('contracts.create');
    Route::post('contracts', [ContractController::class, 'store'])->middleware('can:contracts.create')->name('contracts.store');
    Route::get('contracts/{contract}', [ContractController::class, 'show'])->middleware('can:contracts.view')->name('contracts.show');
    Route::get('contracts/{contract}/edit', [ContractController::class, 'edit'])->middleware('can:contracts.update')->name('contracts.edit');
    Route::put('contracts/{contract}', [ContractController::class, 'update'])->middleware('can:contracts.update')->name('contracts.update');
    Route::post('contracts/{contract}/cancel', [ContractController::class, 'cancel'])->middleware('can:contracts.delete')->name('contracts.cancel');
    Route::post('contracts/{contract}/renew', [ContractController::class, 'renew'])->middleware('can:contracts.create')->name('contracts.renew');
    Route::post('contracts/{contract}/invoice', [ContractController::class, 'invoice'])->middleware('can:invoices.create')->name('contracts.invoice');
    Route::post('contracts/{contract}/send', [ContractController::class, 'send'])->middleware('can:contracts.view')->name('contracts.send');
    Route::get('contracts/{contract}/pdf', [ContractController::class, 'pdf'])->middleware('can:contracts.view')->name('contracts.pdf');
    Route::post('contracts/{contract}/usages', [ContractController::class, 'addUsage'])->middleware('can:contracts.update')->name('contracts.usages.store');
    Route::delete('contracts/{contract}/usages/{usage}', [ContractController::class, 'deleteUsage'])->middleware('can:contracts.update')->name('contracts.usages.destroy');
    Route::put('tickets/{ticket}/contract', [ContractController::class, 'attachTicket'])->middleware('can:tickets.update')->name('tickets.contract');
});
