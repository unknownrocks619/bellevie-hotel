<?php

/*
| Inventory admin routes — loaded inside the admin route group (prefix /admin, names admin.*,
| middleware admin.auth / admin.permission / admin.history / admin.prefs).
| Every name starts with a prefix registered in App\Support\Permissions (group "Inventory").
*/

use App\Http\Controllers\Admin\Inventory\AttachmentController;
use App\Http\Controllers\Admin\Inventory\BarSheetController;
use App\Http\Controllers\Admin\Inventory\CountController;
use App\Http\Controllers\Admin\Inventory\DocumentController;
use App\Http\Controllers\Admin\Inventory\EntryController;
use App\Http\Controllers\Admin\Inventory\ItemController;
use App\Http\Controllers\Admin\Inventory\ItemSearchController;
use App\Http\Controllers\Admin\Inventory\PurchaseOrderController;
use App\Http\Controllers\Admin\Inventory\ReorderController;
use App\Http\Controllers\Admin\Inventory\ReportController;
use App\Http\Controllers\Admin\Inventory\SetupController;
use App\Http\Controllers\Admin\Inventory\StockController;
use App\Http\Controllers\Admin\Inventory\SupplierController;
use Illuminate\Support\Facades\Route;

Route::prefix('inventory')->name('inventory.')->group(function () {
    // Item picker on line editors (JSON). Allowed to anyone who can open a form with a line editor.
    Route::get('/item-search', ItemSearchController::class)->name('item-search');

    // Stock on hand + every stock entry
    Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
    Route::get('/stock/export', [StockController::class, 'export'])->name('stock.export');
    Route::get('/entries', [EntryController::class, 'index'])->name('entries.index');
    Route::get('/entries/{document}', [EntryController::class, 'show'])->name('entries.show');
    Route::post('/entries/{document}/reverse', [EntryController::class, 'reverse'])->name('entries.reverse');

    // Items (show = item card) and suppliers
    foreach (['items' => ItemController::class, 'suppliers' => SupplierController::class] as $what => $ctl) {
        Route::get("/{$what}/import", [$ctl, 'importForm'])->name("{$what}.import");
        Route::get("/{$what}/import/template", [$ctl, 'importTemplate'])->name("{$what}.import-template");
        Route::post("/{$what}/import", [$ctl, 'importStore'])->name("{$what}.import-store");
    }
    Route::post('/suppliers/merge', [SupplierController::class, 'merge'])->name('suppliers.merge');
    Route::post('/items/units', [ItemController::class, 'saveUnits'])->name('items.units');
    Route::post('/items/departments', [ItemController::class, 'saveDepartments'])->name('items.departments');
    Route::resource('/items', ItemController::class)->parameters(['items' => 'item']);
    Route::resource('/suppliers', SupplierController::class)->except('show')->parameters(['suppliers' => 'supplier']);

    // Purchase orders: draft → approval → ordered → partial / received (+ closed short, cancelled)
    Route::get('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->name('purchase-orders.receive');
    Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receiveStore'])->name('purchase-orders.receive-store');
    Route::get('/purchase-orders/{purchaseOrder}/print', [PurchaseOrderController::class, 'print'])->name('purchase-orders.print');
    Route::post('/purchase-orders/{purchaseOrder}/record-details', [PurchaseOrderController::class, 'recordDetails'])->name('purchase-orders.record-details');
    foreach (['submit', 'approve', 'reject', 'send', 'close', 'cancel'] as $action) {
        Route::post("/purchase-orders/{purchaseOrder}/{$action}", [PurchaseOrderController::class, $action])->name("purchase-orders.{$action}");
    }
    Route::resource('/purchase-orders', PurchaseOrderController::class)->parameters(['purchase-orders' => 'purchaseOrder']);
    Route::get('/reorder', [ReorderController::class, 'index'])->name('reorder.index');
    Route::post('/reorder', [ReorderController::class, 'store'])->name('reorder.store');

    // Supplier bills / receipts on purchases (private Cloudinary files)
    Route::post('/purchases/{document}/attachments', [AttachmentController::class, 'store'])->name('purchases.attachments.store');
    Route::get('/purchases/{document}/attachments/{attachment}', [AttachmentController::class, 'show'])->name('purchases.attachments.show');
    Route::delete('/purchases/{document}/attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('purchases.attachments.destroy');

    // Stock entries by group: one controller, the group decides the types and the permission module
    foreach (DocumentController::GROUPS as $group => $def) {
        Route::get("/{$group}/create", [DocumentController::class, 'create'])->name("{$group}.create")->defaults('group', $group);
        Route::post("/{$group}", [DocumentController::class, 'store'])->name("{$group}.store")->defaults('group', $group);
        Route::get("/{$group}/{document}/edit", [DocumentController::class, 'edit'])->name("{$group}.edit")->defaults('group', $group);
        Route::put("/{$group}/{document}", [DocumentController::class, 'update'])->name("{$group}.update")->defaults('group', $group);
        Route::delete("/{$group}/{document}", [DocumentController::class, 'destroy'])->name("{$group}.destroy")->defaults('group', $group);
        Route::post("/{$group}/{document}/post", [DocumentController::class, 'post'])->name("{$group}.post")->defaults('group', $group);
    }
    Route::post('/wastage/{document}/approve', [DocumentController::class, 'approve'])->name('wastage.approve')->defaults('group', 'wastage');

    // Stock counts and the daily bar closing sheet
    Route::get('/counts', [CountController::class, 'index'])->name('counts.index');
    Route::get('/counts/create', [CountController::class, 'create'])->name('counts.create');
    Route::post('/counts', [CountController::class, 'store'])->name('counts.store');
    Route::get('/counts/{document}', [CountController::class, 'show'])->name('counts.show');
    Route::put('/counts/{document}', [CountController::class, 'update'])->name('counts.update');
    Route::delete('/counts/{document}', [CountController::class, 'destroy'])->name('counts.destroy');
    Route::post('/counts/{document}/post', [CountController::class, 'post'])->name('counts.post');

    Route::get('/bar-sheet', [BarSheetController::class, 'index'])->name('bar-sheet.index');
    Route::get('/bar-sheet/{location}/{date}', [BarSheetController::class, 'show'])->name('bar-sheet.show')->where('date', '\d{4}-\d{2}-\d{2}');
    Route::put('/bar-sheet/{location}/{date}', [BarSheetController::class, 'update'])->name('bar-sheet.update')->where('date', '\d{4}-\d{2}-\d{2}');
    Route::post('/bar-sheet/{location}/{date}/post', [BarSheetController::class, 'post'])->name('bar-sheet.post')->where('date', '\d{4}-\d{2}-\d{2}');

    // Reports and setup
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/setup', [SetupController::class, 'index'])->name('setup.index');
    Route::post('/setup/locations', [SetupController::class, 'storeLocation'])->name('setup.locations.store');
    Route::put('/setup/locations/{location}', [SetupController::class, 'updateLocation'])->name('setup.locations.update');
    Route::post('/setup/categories', [SetupController::class, 'storeCategory'])->name('setup.categories.store');
    Route::put('/setup/categories/{category}', [SetupController::class, 'updateCategory'])->name('setup.categories.update');
    Route::post('/setup/sales', [SetupController::class, 'storeSales'])->name('setup.sales.store');
    Route::put('/setup/rules', [SetupController::class, 'updateRules'])->name('setup.rules.update');
    Route::post('/setup/rates/sync', [SetupController::class, 'syncRates'])->name('setup.rates.sync');
    Route::post('/setup/rates', [SetupController::class, 'storeRate'])->name('setup.rates.store');
});
