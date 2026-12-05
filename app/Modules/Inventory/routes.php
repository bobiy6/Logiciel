<?php

use App\Modules\Inventory\Http\Controllers\BuybackController;
use App\Modules\Inventory\Http\Controllers\InventorySettingsController;
use App\Modules\Inventory\Http\Controllers\LabelController;
use App\Modules\Inventory\Http\Controllers\PurchaseOrderController;
use App\Modules\Inventory\Http\Controllers\StockController;
use App\Modules\Inventory\Http\Controllers\SupplierController;
use App\Modules\Inventory\Http\Controllers\TicketPartController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // Stock
    Route::middleware('feature:stock')->group(function () {
        Route::get('stock', [StockController::class, 'index'])->middleware('can:stock.view')->name('stock.index');
        Route::get('stock/export', [StockController::class, 'export'])->middleware('can:stock.export')->name('stock.export');
        Route::get('stock/import', [StockController::class, 'importForm'])->middleware('can:stock.update', 'can:products.create')->name('stock.import');
        Route::post('stock/import/preview', [StockController::class, 'importPreview'])->middleware('can:stock.update', 'can:products.create')->name('stock.import.preview');
        Route::post('stock/import', [StockController::class, 'importStore'])->middleware('can:stock.update', 'can:products.create')->name('stock.import.store');
        Route::get('stock/{product}', [StockController::class, 'show'])->middleware('can:stock.view')->name('stock.show');
        Route::put('stock/{product}/level', [StockController::class, 'updateLevel'])->middleware('can:stock.update')->name('stock.level');
        Route::post('stock/{product}/adjust', [StockController::class, 'adjust'])->middleware('can:stock.adjust')->name('stock.adjust');
        Route::post('stock/{product}/transfer', [StockController::class, 'transfer'])->middleware('can:stock.update')->name('stock.transfer');

        Route::post('tickets/{ticket}/parts', [TicketPartController::class, 'store'])->middleware('can:tickets.update')->name('tickets.parts.store');
        Route::delete('ticket-parts/{part}', [TicketPartController::class, 'destroy'])->middleware('can:tickets.update')->name('ticket-parts.destroy');
        Route::post('tickets/{ticket}/parts/order', [TicketPartController::class, 'order'])->middleware('can:purchases.create', 'feature:purchases')->name('tickets.parts.order');
    });

    // Fournisseurs et commandes
    Route::middleware('feature:purchases')->group(function () {
        Route::get('suppliers', [SupplierController::class, 'index'])->middleware('can:suppliers.view')->name('suppliers.index');
        Route::post('suppliers', [SupplierController::class, 'store'])->middleware('can:suppliers.create')->name('suppliers.store');
        Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])->middleware('can:suppliers.view')->name('suppliers.show');
        Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])->middleware('can:suppliers.update')->name('suppliers.update');
        Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])->middleware('can:suppliers.delete')->name('suppliers.destroy');

        Route::get('purchases', [PurchaseOrderController::class, 'index'])->middleware('can:purchases.view')->name('purchases.index');
        Route::get('purchases/suggestions', [PurchaseOrderController::class, 'suggestions'])->middleware('can:purchases.create')->name('purchases.suggestions');
        Route::post('purchases/suggestions', [PurchaseOrderController::class, 'storeSuggestions'])->middleware('can:purchases.create')->name('purchases.suggestions.store');
        Route::get('purchases/create', [PurchaseOrderController::class, 'create'])->middleware('can:purchases.create')->name('purchases.create');
        Route::post('purchases', [PurchaseOrderController::class, 'store'])->middleware('can:purchases.create')->name('purchases.store');
        Route::get('purchases/{order}', [PurchaseOrderController::class, 'show'])->middleware('can:purchases.view')->name('purchases.show');
        Route::get('purchases/{order}/edit', [PurchaseOrderController::class, 'edit'])->middleware('can:purchases.update')->name('purchases.edit');
        Route::get('purchases/{order}/print', [PurchaseOrderController::class, 'print'])->middleware('can:purchases.view')->name('purchases.print');
        Route::put('purchases/{order}', [PurchaseOrderController::class, 'update'])->middleware('can:purchases.update')->name('purchases.update');
        Route::delete('purchases/{order}', [PurchaseOrderController::class, 'destroy'])->middleware('can:purchases.delete')->name('purchases.destroy');
        Route::post('purchases/{order}/ordered', [PurchaseOrderController::class, 'markOrdered'])->middleware('can:purchases.update')->name('purchases.ordered');
        Route::post('purchases/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->middleware('can:purchases.update')->name('purchases.cancel');
        Route::post('purchases/{order}/receive', [PurchaseOrderController::class, 'receive'])->middleware('can:purchases.receive')->name('purchases.receive');
    });

    // Rachats d'occasion
    Route::middleware('feature:buybacks')->group(function () {
        Route::get('buybacks', [BuybackController::class, 'index'])->middleware('can:buybacks.view')->name('buybacks.index');
        Route::get('buybacks/export', [BuybackController::class, 'export'])->middleware('can:buybacks.export')->name('buybacks.export');
        Route::get('buybacks/create', [BuybackController::class, 'create'])->middleware('can:buybacks.create')->name('buybacks.create');
        Route::post('buybacks', [BuybackController::class, 'store'])->middleware('can:buybacks.create')->name('buybacks.store');
        Route::get('buybacks/{buyback}', [BuybackController::class, 'show'])->middleware('can:buybacks.view')->name('buybacks.show');
        Route::get('buybacks/{buyback}/print', [BuybackController::class, 'print'])->middleware('can:buybacks.view')->name('buybacks.print');
        Route::put('buybacks/{buyback}/notes', [BuybackController::class, 'updateNotes'])->middleware('can:buybacks.create')->name('buybacks.notes');
        Route::get('buybacks/{buyback}/identity', [BuybackController::class, 'identity'])->middleware('can:buybacks.view_identity')->name('buybacks.identity');
        Route::get('buybacks/{buyback}/file/{kind}', [BuybackController::class, 'file'])->middleware('can:buybacks.view')->whereIn('kind', ['signature', 'id'])->name('buybacks.file');
    });

    Route::get('labels', [LabelController::class, 'show'])->name('labels.print');

    Route::get('inventory/settings', [InventorySettingsController::class, 'edit'])->middleware('can:settings.view')->name('inventory.settings');
    Route::put('inventory/settings', [InventorySettingsController::class, 'update'])->middleware('can:settings.update')->name('inventory.settings.update');
});
