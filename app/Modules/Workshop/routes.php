<?php

use App\Modules\Workshop\Http\Controllers\CustomerController;
use App\Modules\Workshop\Http\Controllers\CustomerImportController;
use App\Modules\Workshop\Http\Controllers\DeviceController;
use App\Modules\Workshop\Http\Controllers\Portal\PortalController;
use App\Modules\Workshop\Http\Controllers\TicketActionController;
use App\Modules\Workshop\Http\Controllers\TicketAttachmentController;
use App\Modules\Workshop\Http\Controllers\TicketController;
use App\Modules\Workshop\Http\Controllers\TimeEntryController;
use App\Modules\Workshop\Http\Controllers\WorkshopSettingsController;
use Illuminate\Support\Facades\Route;

/*
| Portail client (public, accès par lien secret).
*/
Route::get('suivi/{token}', [PortalController::class, 'show'])->middleware('throttle:60,1')->name('portal.show');
Route::post('suivi/{token}/message', [PortalController::class, 'message'])->middleware('throttle:5,1')->name('portal.message');

Route::middleware('auth')->group(function () {
    // Clients
    Route::get('customers', [CustomerController::class, 'index'])->middleware('can:customers.view')->name('customers.index');
    Route::get('customers/export', [CustomerController::class, 'export'])->middleware('can:customers.export')->name('customers.export');
    Route::get('customers/lookup', [CustomerController::class, 'lookup'])->middleware('can:customers.view')->name('customers.lookup');
    Route::get('customers/import', [CustomerImportController::class, 'create'])->middleware('can:customers.create')->name('customers.import');
    Route::post('customers/import/preview', [CustomerImportController::class, 'preview'])->middleware('can:customers.create')->name('customers.import.preview');
    Route::post('customers/import', [CustomerImportController::class, 'store'])->middleware('can:customers.create')->name('customers.import.store');
    Route::get('customers/create', [CustomerController::class, 'create'])->middleware('can:customers.create')->name('customers.create');
    Route::post('customers', [CustomerController::class, 'store'])->middleware('can:customers.create')->name('customers.store');
    Route::get('customers/{customer}', [CustomerController::class, 'show'])->middleware('can:customers.view')->name('customers.show');
    Route::get('customers/{customer}/edit', [CustomerController::class, 'edit'])->middleware('can:customers.update')->name('customers.edit');
    Route::put('customers/{customer}', [CustomerController::class, 'update'])->middleware('can:customers.update')->name('customers.update');
    Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->middleware('can:customers.delete')->name('customers.destroy');

    // Appareils
    Route::get('devices', [DeviceController::class, 'index'])->middleware('can:devices.view')->name('devices.index');
    Route::post('customers/{customer}/devices', [DeviceController::class, 'store'])->middleware('can:devices.create')->name('devices.store');
    Route::get('devices/{device}', [DeviceController::class, 'show'])->middleware('can:devices.view')->name('devices.show');
    Route::put('devices/{device}', [DeviceController::class, 'update'])->middleware('can:devices.update')->name('devices.update');
    Route::delete('devices/{device}', [DeviceController::class, 'destroy'])->middleware('can:devices.delete')->name('devices.destroy');

    // Tickets
    Route::get('tickets', [TicketController::class, 'index'])->middleware('can:tickets.view')->name('tickets.index');
    Route::get('tickets/export', [TicketController::class, 'export'])->middleware('can:tickets.export')->name('tickets.export');
    Route::get('tickets/create', [TicketController::class, 'create'])->middleware('can:tickets.create')->name('tickets.create');
    Route::post('tickets', [TicketController::class, 'store'])->middleware('can:tickets.create')->name('tickets.store');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->middleware('can:tickets.view')->name('tickets.show');
    Route::get('tickets/{ticket}/print', [TicketController::class, 'print'])->middleware('can:tickets.view')->name('tickets.print');
    Route::put('tickets/{ticket}', [TicketController::class, 'update'])->middleware('can:tickets.update')->name('tickets.update');
    Route::delete('tickets/{ticket}', [TicketController::class, 'destroy'])->middleware('can:tickets.delete')->name('tickets.destroy');

    Route::post('tickets/{ticket}/status', [TicketActionController::class, 'status'])->middleware('can:tickets.change_status')->name('tickets.status');
    Route::post('tickets/{ticket}/notes', [TicketActionController::class, 'note'])->middleware('can:tickets.view')->name('tickets.notes.store');
    Route::post('tickets/{ticket}/signature', [TicketActionController::class, 'signature'])->middleware('can:tickets.update')->name('tickets.signature');
    Route::post('tickets/{ticket}/pickup', [TicketActionController::class, 'pickup'])->middleware('can:tickets.change_status')->name('tickets.pickup');
    Route::post('tickets/{ticket}/unlock-code', [TicketActionController::class, 'revealUnlock'])->middleware(['can:devices.view_secret', 'throttle:20,1'])->name('tickets.unlock');
    Route::get('tickets/{ticket}/signature/{kind}', [TicketActionController::class, 'signatureImage'])->middleware('can:tickets.view')->whereIn('kind', ['intake', 'pickup'])->name('tickets.signature.show');

    Route::post('tickets/{ticket}/attachments', [TicketAttachmentController::class, 'store'])->middleware('can:tickets.update')->name('tickets.attachments.store');
    Route::get('attachments/{attachment}', [TicketAttachmentController::class, 'show'])->middleware('can:tickets.view')->name('attachments.show');
    Route::delete('attachments/{attachment}', [TicketAttachmentController::class, 'destroy'])->middleware('can:tickets.update')->name('attachments.destroy');

    Route::post('tickets/{ticket}/timer/start', [TimeEntryController::class, 'start'])->middleware('can:tickets.update')->name('tickets.timer.start');
    Route::post('tickets/{ticket}/timer/stop', [TimeEntryController::class, 'stop'])->middleware('can:tickets.update')->name('tickets.timer.stop');
    Route::post('tickets/{ticket}/time', [TimeEntryController::class, 'store'])->middleware('can:tickets.update')->name('tickets.time.store');
    Route::delete('time-entries/{timeEntry}', [TimeEntryController::class, 'destroy'])->middleware('can:tickets.update')->name('time-entries.destroy');

    // Réglages de l'atelier
    Route::get('workshop/settings', [WorkshopSettingsController::class, 'edit'])->middleware('can:ticket_statuses.view')->name('workshop.settings');
    Route::put('workshop/settings', [WorkshopSettingsController::class, 'update'])->middleware('can:settings.update')->name('workshop.settings.update');
    Route::post('workshop/statuses', [WorkshopSettingsController::class, 'storeStatus'])->middleware('can:ticket_statuses.create')->name('workshop.statuses.store');
    Route::put('workshop/statuses/{status}', [WorkshopSettingsController::class, 'updateStatus'])->middleware('can:ticket_statuses.update')->name('workshop.statuses.update');
    Route::delete('workshop/statuses/{status}', [WorkshopSettingsController::class, 'destroyStatus'])->middleware('can:ticket_statuses.delete')->name('workshop.statuses.destroy');
});
