<?php

use App\Modules\Appointments\Http\Controllers\AppointmentController;
use App\Modules\Appointments\Http\Controllers\BookingController;
use Illuminate\Support\Facades\Route;

// Prise de rendez-vous publique.
Route::get('rdv/{key}', [BookingController::class, 'show'])->middleware('throttle:60,1')->name('booking.show');
Route::get('rdv/{key}/creneaux', [BookingController::class, 'slots'])->middleware('throttle:120,1')->name('booking.slots');
Route::post('rdv/{key}', [BookingController::class, 'store'])->middleware('throttle:6,1')->name('booking.store');
Route::get('rdv/confirmation/{token}', [BookingController::class, 'appointment'])->middleware('throttle:60,1')->name('booking.appointment');
Route::post('rdv/confirmation/{token}/annuler', [BookingController::class, 'cancel'])->middleware('throttle:10,1')->name('booking.cancel');

Route::middleware(['auth', 'feature:appointments'])->group(function () {
    Route::get('appointments', [AppointmentController::class, 'index'])->middleware('can:appointments.view')->name('appointments.index');
    Route::get('appointments/slots', [AppointmentController::class, 'slots'])->middleware('can:appointments.view')->name('appointments.slots');
    Route::post('appointments', [AppointmentController::class, 'store'])->middleware('can:appointments.create')->name('appointments.store');
    Route::put('appointments/settings', [AppointmentController::class, 'updateSettings'])->middleware('can:settings.update')->name('appointments.settings');
    Route::put('appointments/{appointment}', [AppointmentController::class, 'update'])->middleware('can:appointments.update')->name('appointments.update');
    Route::post('appointments/{appointment}/convert', [AppointmentController::class, 'convert'])->middleware('can:appointments.update')->name('appointments.convert');
});
