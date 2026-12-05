<?php

use App\Modules\Sales\Http\Controllers\AccountingController;
use App\Modules\Sales\Http\Controllers\CustomerVatController;
use App\Modules\Sales\Http\Controllers\InvoiceController;
use App\Modules\Sales\Http\Controllers\Portal\SalesPortalController;
use App\Modules\Sales\Http\Controllers\ProductController;
use App\Modules\Sales\Http\Controllers\QuoteController;
use App\Modules\Sales\Http\Controllers\SalesSettingsController;
use Illuminate\Support\Facades\Route;

/*
| Portail client (public, accès par lien secret).
*/
Route::get('devis/{token}', [SalesPortalController::class, 'quote'])->middleware('throttle:60,1')->name('portal.quote');
Route::get('devis/{token}/pdf', [SalesPortalController::class, 'quotePdf'])->middleware('throttle:30,1')->name('portal.quote.pdf');
Route::post('devis/{token}/accepter', [SalesPortalController::class, 'accept'])->middleware('throttle:5,1')->name('portal.quote.accept');
Route::post('devis/{token}/refuser', [SalesPortalController::class, 'refuse'])->middleware('throttle:5,1')->name('portal.quote.refuse');
Route::get('facture/{token}', [SalesPortalController::class, 'invoicePdf'])->middleware('throttle:30,1')->name('portal.invoice');

Route::middleware('auth')->group(function () {
    // Catalogue et grille de tarifs
    Route::get('products', [ProductController::class, 'index'])->middleware('can:products.view')->name('products.index');
    Route::get('products/lookup', [ProductController::class, 'lookup'])->middleware('can:products.view')->name('products.lookup');
    Route::get('products/export', [ProductController::class, 'export'])->middleware('can:products.export')->name('products.export');
    Route::post('products', [ProductController::class, 'store'])->middleware('can:products.create')->name('products.store');
    Route::put('products/{product}', [ProductController::class, 'update'])->middleware('can:products.update')->name('products.update');
    Route::delete('products/{product}', [ProductController::class, 'destroy'])->middleware('can:products.delete')->name('products.destroy');
    Route::get('repair-prices', [ProductController::class, 'prices'])->middleware('can:products.view')->name('repair-prices.index');
    Route::post('repair-prices', [ProductController::class, 'storePrice'])->middleware('can:products.create')->name('repair-prices.store');
    Route::put('repair-prices/{repairPrice}', [ProductController::class, 'updatePrice'])->middleware('can:products.update')->name('repair-prices.update');
    Route::delete('repair-prices/{repairPrice}', [ProductController::class, 'destroyPrice'])->middleware('can:products.delete')->name('repair-prices.destroy');

    // Devis
    Route::middleware('feature:quotes')->group(function () {
        Route::get('quotes', [QuoteController::class, 'index'])->middleware('can:quotes.view')->name('quotes.index');
        Route::get('quotes/create', [QuoteController::class, 'create'])->middleware('can:quotes.create')->name('quotes.create');
        Route::post('quotes', [QuoteController::class, 'store'])->middleware('can:quotes.create')->name('quotes.store');
        Route::get('quotes/{quote}', [QuoteController::class, 'show'])->middleware('can:quotes.view')->name('quotes.show');
        Route::get('quotes/{quote}/edit', [QuoteController::class, 'edit'])->middleware('can:quotes.update')->name('quotes.edit');
        Route::put('quotes/{quote}', [QuoteController::class, 'update'])->middleware('can:quotes.update')->name('quotes.update');
        Route::delete('quotes/{quote}', [QuoteController::class, 'destroy'])->middleware('can:quotes.delete')->name('quotes.destroy');
        Route::post('quotes/{quote}/send', [QuoteController::class, 'send'])->middleware('can:quotes.update')->name('quotes.send');
        Route::post('quotes/{quote}/accept', [QuoteController::class, 'accept'])->middleware('can:quotes.update')->name('quotes.accept');
        Route::post('quotes/{quote}/refuse', [QuoteController::class, 'refuse'])->middleware('can:quotes.update')->name('quotes.refuse');
        Route::post('quotes/{quote}/duplicate', [QuoteController::class, 'duplicate'])->middleware('can:quotes.create')->name('quotes.duplicate');
        Route::post('quotes/{quote}/invoice', [QuoteController::class, 'invoice'])->middleware('can:invoices.create')->name('quotes.invoice');
        Route::get('quotes/{quote}/pdf', [QuoteController::class, 'pdf'])->middleware('can:quotes.view')->name('quotes.pdf');
        Route::get('quotes/{quote}/signature', [QuoteController::class, 'signature'])->middleware('can:quotes.view')->name('quotes.signature');
        Route::get('tickets/{ticket}/repair-prices', [QuoteController::class, 'repairPrices'])->middleware('can:quotes.create')->name('tickets.repair-prices');
        Route::post('tickets/{ticket}/quote', [QuoteController::class, 'fromTicket'])->middleware('can:quotes.create')->name('tickets.quote');
    });

    // Factures et notes de crédit
    Route::get('invoices', [InvoiceController::class, 'index'])->middleware('can:invoices.view')->name('invoices.index');
    Route::get('invoices/create', [InvoiceController::class, 'create'])->middleware('can:invoices.create')->name('invoices.create');
    Route::post('invoices', [InvoiceController::class, 'store'])->middleware('can:invoices.create')->name('invoices.store');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
    Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
    Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
    Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
    Route::post('invoices/{invoice}/send', [InvoiceController::class, 'send'])->name('invoices.send');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::post('invoices/{invoice}/credit-note', [InvoiceController::class, 'creditNote'])->middleware('can:credit_notes.create')->name('invoices.credit-note');
    Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->middleware('can:invoices.cancel')->name('invoices.cancel');
    Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'storePayment'])->middleware('can:payments.create')->name('invoices.payments.store');
    Route::delete('payments/{payment}', [InvoiceController::class, 'destroyPayment'])->middleware('can:payments.delete')->name('payments.destroy');
    Route::post('tickets/{ticket}/invoice', [InvoiceController::class, 'fromTicket'])->middleware('can:invoices.create')->name('tickets.invoice');

    // Comptabilité
    Route::get('accounting', [AccountingController::class, 'index'])->middleware('can:accounting.view')->name('accounting.index');
    Route::get('accounting/export/{type}', [AccountingController::class, 'export'])->middleware('can:accounting.export')->name('accounting.export');

    // Réglages et outils
    Route::get('sales/settings', [SalesSettingsController::class, 'edit'])->middleware('can:settings.view')->name('sales.settings');
    Route::put('sales/settings', [SalesSettingsController::class, 'update'])->middleware('can:settings.update')->name('sales.settings.update');
    Route::post('customers/vat-check', [CustomerVatController::class, 'check'])->middleware('can:customers.view')->name('customers.vat-check');
});
