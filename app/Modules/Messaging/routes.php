<?php

use App\Modules\Messaging\Http\Controllers\MessagingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('messages', [MessagingController::class, 'index'])->middleware('can:messages.view')->name('messages.index');
    Route::put('messages/settings', [MessagingController::class, 'updateSettings'])->middleware('can:settings.update')->name('messages.settings');
    Route::post('messages/test', [MessagingController::class, 'test'])->middleware(['can:settings.update', 'feature:sms', 'throttle:5,1'])->name('messages.test');
    Route::post('tickets/{ticket}/sms', [MessagingController::class, 'sendToTicket'])->middleware(['can:messages.send', 'feature:sms', 'throttle:20,1'])->name('tickets.sms');
});
