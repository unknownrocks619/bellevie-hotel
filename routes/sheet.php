<?php

/*
 * Client Sheet (spec: docs/superpowers/specs/2026-12-14-client-sheet-design.md).
 * Required inside the admin route group of routes/web.php, so names get the `admin.` prefix.
 *   admin.sheet-setup.*  buildings, floors, rooms and their tags   (permission module sheet_setup)
 *   admin.sheet.*        the daily sheet, stays, charges, payments  (permission module sheet)
 */

use App\Http\Controllers\Admin\Sheet\BuildingController;
use App\Http\Controllers\Admin\Sheet\DayCloseController;
use App\Http\Controllers\Admin\Sheet\DoorCardController;
use App\Http\Controllers\Admin\Sheet\DuplicateController;
use App\Http\Controllers\Admin\Sheet\FloorController;
use App\Http\Controllers\Admin\Sheet\HandoverController;
use App\Http\Controllers\Admin\Sheet\RoomController;
use App\Http\Controllers\Admin\Sheet\RoomHistoryController;
use App\Http\Controllers\Admin\Sheet\ShiftCloseController;
use App\Http\Controllers\Admin\Sheet\CompanyStatementController;
use App\Http\Controllers\Admin\Sheet\DataController;
use App\Http\Controllers\Admin\Sheet\LedgerController;
use App\Http\Controllers\Admin\Sheet\PaymentSplitController;
use App\Http\Controllers\Admin\Sheet\PushController;
use App\Http\Controllers\Admin\Sheet\QuickPayController;
use App\Http\Controllers\Admin\Sheet\RefundController;
use App\Http\Controllers\Admin\Sheet\SheetController;
use App\Http\Controllers\Admin\Sheet\SheetViewController;
use App\Http\Controllers\Admin\Sheet\StatusController;
use App\Http\Controllers\Admin\Sheet\StayController;
use App\Http\Controllers\Admin\Sheet\StayPersonController;
use App\Http\Controllers\Admin\Sheet\SyncController;
use Illuminate\Support\Facades\Route;

// Setup: buildings → floors → rooms
Route::get('/sheet/setup', [BuildingController::class, 'index'])->name('sheet-setup.buildings.index');
Route::post('/sheet/setup/buildings', [BuildingController::class, 'store'])->name('sheet-setup.buildings.store');
Route::get('/sheet/setup/buildings/{building}', [BuildingController::class, 'show'])->name('sheet-setup.buildings.show');
Route::put('/sheet/setup/buildings/{building}', [BuildingController::class, 'update'])->name('sheet-setup.buildings.update');
Route::delete('/sheet/setup/buildings/{building}', [BuildingController::class, 'destroy'])->name('sheet-setup.buildings.destroy');
Route::post('/sheet/setup/buildings/{building}/floors/generate', [FloorController::class, 'generate'])->name('sheet-setup.floors.generate');
Route::put('/sheet/setup/floors/{floor}', [FloorController::class, 'update'])->name('sheet-setup.floors.update');
Route::delete('/sheet/setup/floors/{floor}', [FloorController::class, 'destroy'])->name('sheet-setup.floors.destroy');
Route::post('/sheet/setup/floors/{floor}/rooms/generate', [RoomController::class, 'generate'])->name('sheet-setup.rooms.generate');
Route::post('/sheet/setup/buildings/{building}/rooms/tags', [RoomController::class, 'bulkTags'])->name('sheet-setup.rooms.bulk-tags');
Route::put('/sheet/setup/rooms/{room}', [RoomController::class, 'update'])->name('sheet-setup.rooms.update');
Route::delete('/sheet/setup/rooms/{room}', [RoomController::class, 'destroy'])->name('sheet-setup.rooms.destroy');

// Excel data: load the client's workbook, remove only what was loaded
Route::get('/sheet/setup/data', [DataController::class, 'index'])->name('sheet-setup.data.index');
Route::post('/sheet/setup/data/preview', [DataController::class, 'preview'])->name('sheet-setup.data.preview');
Route::post('/sheet/setup/data/import', [DataController::class, 'import'])->name('sheet-setup.data.import');
Route::post('/sheet/setup/data/cancel', [DataController::class, 'cancel'])->name('sheet-setup.data.cancel');
Route::delete('/sheet/setup/data/seeded', [DataController::class, 'remove'])->name('sheet-setup.data.remove');

// Google Sheet sync: connect the sheet, sync now, and the history of every change
Route::get('/sheet/setup/data/sync', [SyncController::class, 'index'])->name('sheet-setup.data.sync.index');
Route::get('/sheet/setup/data/sync/changes.csv', [SyncController::class, 'csv'])->name('sheet-setup.data.sync.csv');
Route::post('/sheet/setup/data/sync/run', [SyncController::class, 'run'])->name('sheet-setup.data.sync.run');
Route::post('/sheet/setup/data/sync/test', [SyncController::class, 'test'])->name('sheet-setup.data.sync.test');
Route::post('/sheet/setup/data/sync/settings', [SyncController::class, 'settings'])->name('sheet-setup.data.sync.settings');
// Send changes to the Google Sheet (system → sheet)
Route::post('/sheet/setup/data/push/settings', [PushController::class, 'settings'])->name('sheet-setup.data.push.settings');
Route::post('/sheet/setup/data/push/run', [PushController::class, 'run'])->name('sheet-setup.data.push.run');
Route::post('/sheet/setup/data/push/test', [PushController::class, 'test'])->name('sheet-setup.data.push.test');
Route::post('/sheet/sync-warnings/{warning}/resolve', [SyncController::class, 'resolve'])->name('sheet.sync-warnings.resolve');
Route::get('/sheet/sync-warnings/{warning}/rooms', [SyncController::class, 'moveOptions'])->name('sheet.sync-warnings.rooms');
Route::post('/sheet/sync-warnings/{warning}/moved', [SyncController::class, 'moved'])->name('sheet.sync-warnings.moved');

Route::get('/sheet/setup/statuses', [StatusController::class, 'index'])->name('sheet-setup.statuses.index');
Route::post('/sheet/setup/statuses', [StatusController::class, 'store'])->name('sheet-setup.statuses.store');
Route::put('/sheet/setup/statuses', [StatusController::class, 'update'])->name('sheet-setup.statuses.update');
Route::delete('/sheet/setup/statuses/{status}', [StatusController::class, 'destroy'])->name('sheet-setup.statuses.destroy');

// Daily sheet
Route::get('/sheet', [SheetController::class, 'index'])->name('sheet.index');
Route::post('/sheet/views', [SheetViewController::class, 'store'])->name('sheet.views.store');
Route::delete('/sheet/views/{view}', [SheetViewController::class, 'destroy'])->name('sheet.views.destroy');
Route::get('/sheet/pulse', [SheetController::class, 'pulse'])->name('sheet.pulse');
Route::post('/sheet/sync', [SyncController::class, 'run'])->name('sheet.sync'); // the Sync icon beside the date
Route::post('/sheet/preferences', [SheetViewController::class, 'preferences'])->name('sheet.preferences.update');
// Hand over: the guests in the house to tick and print (permission sheet.handover); a print is recorded before the print dialog opens
// Quick Pay: the rooms that owe something, for the room picker on top of the Record payment dialog (permission sheet.payments)
Route::get('/sheet/quick-pay', [QuickPayController::class, 'list'])->name('sheet.quickpay.list');
Route::get('/sheet/hand-over', [HandoverController::class, 'list'])->name('sheet.handover.list');
Route::get('/sheet/hand-over/history', [HandoverController::class, 'history'])->name('sheet.handover.history');
Route::post('/sheet/hand-over', [HandoverController::class, 'store'])->name('sheet.handover.store');
Route::post('/sheet/hand-over/{handover}/reprint', [HandoverController::class, 'reprint'])->whereNumber('handover')->name('sheet.handover.reprint');
Route::get('/sheet/hand-over/{handover}', [HandoverController::class, 'show'])->whereNumber('handover')->name('sheet.handover.show');
// Door cards: the key cards BTLock says are live, compared with the guests on the sheet (read only; permissions sheet.door_cards and
// sheet.door_cards_settings). The reader program's own calls are in routes/api.php.
Route::get('/sheet/door-cards', [DoorCardController::class, 'index'])->name('sheet.door-cards.index');
Route::get('/sheet/door-cards/mockup', [DoorCardController::class, 'mockup'])->name('sheet.door-cards.mockup'); // super admin only
Route::get('/sheet/door-cards/mockup/search', [DoorCardController::class, 'mockupSearch'])->name('sheet.door-cards.mockup.search'); // super admin only (prefix)
Route::get('/sheet/door-cards/mockup/rooms/{room}', [DoorCardController::class, 'mockupRoom'])->whereNumber('room')->name('sheet.door-cards.mockup.room'); // super admin only (prefix)
Route::get('/sheet/door-cards/grid', [DoorCardController::class, 'grid'])->name('sheet.door-cards.grid'); // the Live cards tab as a room grid (default view), a slice of rooms at a time
Route::get('/sheet/door-cards/rooms/{room}', [DoorCardController::class, 'room'])->whereNumber('room')->name('sheet.door-cards.room'); // one room's detail drawer for that grid
Route::get('/sheet/door-cards/cards', [DoorCardController::class, 'cards'])->name('sheet.door-cards.cards');           // the Live cards tab, a page at a time
Route::get('/sheet/door-cards/stay-cards', [DoorCardController::class, 'stayCards'])->name('sheet.door-cards.stay-cards'); // the card chips of the Daily Sheet, one call
Route::get('/sheet/stays/{stay}/key-cards', [DoorCardController::class, 'keyCards'])->whereNumber('stay')->name('sheet.stays.key-cards'); // "Card issued" in a guest's panel
Route::get('/sheet/door-cards/status', [DoorCardController::class, 'status'])->name('sheet.door-cards.status');           // the Live / Offline pill of the Daily Sheet
Route::get('/sheet/door-cards/download', [DoorCardController::class, 'download'])->name('sheet.door-cards.download');   // the reader program (zip), for whoever sets Door cards up
Route::get('/sheet/door-cards/master', [DoorCardController::class, 'master'])->name('sheet.door-cards.master');           // the Master cards tab's rows, a page at a time
Route::post('/sheet/door-cards/card-types', [DoorCardController::class, 'cardTypes'])->name('sheet.door-cards.card-types');
Route::post('/sheet/door-cards/settings', [DoorCardController::class, 'settings'])->name('sheet.door-cards.settings');
Route::post('/sheet/door-cards/readers', [DoorCardController::class, 'readerStore'])->name('sheet.door-cards.readers.store');
Route::post('/sheet/door-cards/readers/token/done', [DoorCardController::class, 'readerTokenDone'])->name('sheet.door-cards.readers.token-done');   // "I have copied it"
Route::post('/sheet/door-cards/readers/{device}/revoke', [DoorCardController::class, 'readerRevoke'])->whereNumber('device')->name('sheet.door-cards.readers.revoke');
Route::post('/sheet/door-cards/readers/{device}/start', [DoorCardController::class, 'readerStart'])->whereNumber('device')->name('sheet.door-cards.readers.start');
Route::post('/sheet/door-cards/doors/confirm-all', [DoorCardController::class, 'doorsConfirmAll'])->name('sheet.door-cards.doors.confirm-all');
Route::post('/sheet/door-cards/doors/{door}/confirm', [DoorCardController::class, 'doorConfirm'])->whereNumber('door')->name('sheet.door-cards.doors.confirm');
Route::post('/sheet/door-cards/live', [DoorCardController::class, 'live'])->name('sheet.door-cards.live');
Route::put('/sheet/door-cards/doors/{door}', [DoorCardController::class, 'doorUpdate'])->whereNumber('door')->name('sheet.door-cards.doors.update');
Route::get('/sheet/rooms/{room}/history', [RoomHistoryController::class, 'show'])->name('sheet.rooms.history');
Route::get('/sheet/rooms/{room}/history.csv', [RoomHistoryController::class, 'csv'])->name('sheet.rooms.history.csv');
Route::get('/sheet/stays/{stay}', [StayController::class, 'show'])->name('sheet.stays.show');
Route::post('/sheet/rooms/{room}/stays', [StayController::class, 'store'])->name('sheet.stays.store');
Route::get('/sheet/availability', [StayController::class, 'availability'])->name('sheet.availability');
Route::get('/sheet/guests/lookup', [StayController::class, 'guestLookup'])->name('sheet.guests.lookup');
Route::post('/sheet/stays/{stay}/move', [StayController::class, 'move'])->name('sheet.stays.move');
Route::post('/sheet/duplicates/merge', [DuplicateController::class, 'merge'])->name('sheet.duplicates.merge');   // super admin only
Route::post('/sheet/stays/{stay}/send-to-sheet', [PushController::class, 'sendRow'])->name('sheet.stays.send-to-sheet');
Route::post('/sheet/stays/{stay}/people', [StayPersonController::class, 'store'])->name('sheet.stays.people.store');
Route::put('/sheet/stays/{stay}/people/{person}', [StayPersonController::class, 'update'])->name('sheet.stays.people.update');
Route::delete('/sheet/stays/{stay}/people/{person}', [StayPersonController::class, 'destroy'])->name('sheet.stays.people.destroy');
Route::put('/sheet/stays/{stay}', [StayController::class, 'update'])->name('sheet.stays.update');
Route::put('/sheet/stays/{stay}/checkout-details', [StayController::class, 'updateCheckedOut'])->name('sheet.stays.checkout-details');
Route::post('/sheet/stays/{stay}/check-in',[StayController::class, 'checkIn'])->name('sheet.stays.check-in');
Route::post('/sheet/stays/{stay}/status', [StayController::class, 'setStatus'])->name('sheet.stays.status');
Route::post('/sheet/stays/{stay}/check-out', [StayController::class, 'checkOut'])->name('sheet.stays.check-out');
Route::post('/sheet/stays/{stay}/reopen', [StayController::class, 'reopen'])->name('sheet.stays.reopen');
Route::delete('/sheet/stays/{stay}', [StayController::class, 'destroy'])->name('sheet.stays.destroy');
Route::post('/sheet/stays/{stay}/charges', [LedgerController::class, 'storeCharge'])->name('sheet.charges.store');
Route::delete('/sheet/charges/{charge}', [LedgerController::class, 'destroyCharge'])->name('sheet.charges.destroy');
Route::post('/sheet/stays/{stay}/payments', [LedgerController::class, 'storePayment'])->name('sheet.payments.store');
Route::get('/sheet/payments/stays', [PaymentSplitController::class, 'stays'])->name('sheet.payments.stays');                            // Split payments (opt-in): the rooms a payment can be shared with
Route::get('/sheet/payments/{payment}/split', [PaymentSplitController::class, 'config'])->name('sheet.payments.split-config');       // what the Split dialogue shows for a payment
Route::post('/sheet/payments/{payment}/split', [PaymentSplitController::class, 'store'])->name('sheet.payments.split');             // set how a payment is shared between rooms
Route::delete('/sheet/payments/{payment}', [LedgerController::class, 'destroyPayment'])->name('sheet.payments.destroy');
Route::get('/sheet/payments/{payment}/edit', [LedgerController::class, 'editPayment'])->name('sheet.payments.edit');
Route::put('/sheet/payments/{payment}', [LedgerController::class, 'updatePayment'])->name('sheet.payments.update');
Route::get('/sheet/payments/{payment}/proof', [LedgerController::class, 'proof'])->name('sheet.payments.proof');
Route::get('/sheet/stays/{stay}/refunds/config', [RefundController::class, 'config'])->name('sheet.refunds.config');   // what the Refund dialogue shows for a guest
Route::post('/sheet/stays/{stay}/refunds', [RefundController::class, 'store'])->name('sheet.refunds.store');            // Refund payments (opt-in): money paid back to a guest
Route::post('/sheet/stays/{stay}/payment-status', [StayController::class, 'setPaymentStatus'])->name('sheet.stays.payment-status');   // a label on the Payment status column
Route::post('/sheet/stays/{stay}/factures', [LedgerController::class, 'storeFacture'])->name('sheet.factures.store');
Route::delete('/sheet/factures/{facture}', [LedgerController::class, 'destroyFacture'])->name('sheet.factures.destroy');
Route::get('/sheet/companies', [CompanyStatementController::class, 'index'])->name('sheet.companies.index');
Route::get('/sheet/companies/export', [CompanyStatementController::class, 'export'])->name('sheet.companies.export');
Route::get('/sheet/companies/{company}', [CompanyStatementController::class, 'show'])->name('sheet.companies.show');
Route::post('/sheet/companies/{company}/payments', [CompanyStatementController::class, 'storePayment'])->name('sheet.companies.payments.store');
Route::get('/sheet/companies/{company}/statement.csv', [CompanyStatementController::class, 'csv'])->name('sheet.companies.csv');
// Print (permission sheet_companies.print): POST records the print (who, filters, totals, the page as it is) and sends the browser to the saved page
Route::post('/sheet/companies/{company}/print', [CompanyStatementController::class, 'print'])->name('sheet.companies.print');
Route::get('/sheet/companies/{company}/prints', [CompanyStatementController::class, 'prints'])->name('sheet.companies.prints.index');   // "Printed statements" list (HTML for the dialog)
Route::get('/sheet/companies/prints/{statementPrint}', [CompanyStatementController::class, 'printShow'])->whereNumber('statementPrint')->name('sheet.companies.prints.show');
Route::post('/sheet/companies/prints/{statementPrint}/reprint', [CompanyStatementController::class, 'reprint'])->whereNumber('statementPrint')->name('sheet.companies.prints.reprint');
Route::delete('/sheet/companies/{company}/payments/{payment}', [CompanyStatementController::class, 'destroyPayment'])->name('sheet.companies.payments.destroy');
Route::get('/sheet/companies/{company}/payments/{payment}/edit', [CompanyStatementController::class, 'editPayment'])->name('sheet.companies.payments.edit');
Route::put('/sheet/companies/{company}/payments/{payment}', [CompanyStatementController::class, 'updatePayment'])->name('sheet.companies.payments.update');
Route::get('/sheet/companies/{company}/payments/{payment}/proof', [CompanyStatementController::class, 'proof'])->name('sheet.companies.payments.proof');

// Shift close (handover): each shift freezes the money it recorded (permission module sheet_shifts)
Route::get('/sheet/shifts', [ShiftCloseController::class, 'index'])->name('sheet-shifts.index');
Route::post('/sheet/shifts', [ShiftCloseController::class, 'store'])->name('sheet-shifts.store');
Route::post('/sheet/shifts/setup', [ShiftCloseController::class, 'setup'])->name('sheet-shifts.setup');
Route::get('/sheet/shifts/{close}', [ShiftCloseController::class, 'show'])->name('sheet-shifts.show');
Route::delete('/sheet/shifts/{close}', [ShiftCloseController::class, 'destroy'])->name('sheet-shifts.destroy');

// Day Close (night audit): freeze each business day, compare it with the day before (permission module sheet_audit)
Route::get('/sheet/day-close', [DayCloseController::class, 'index'])->name('sheet-audit.index');
Route::get('/sheet/day-close/insights', [DayCloseController::class, 'insights'])->name('sheet-audit.insights');
Route::get('/sheet/day-close/export.csv', [DayCloseController::class, 'export'])->name('sheet-audit.export');
Route::post('/sheet/day-close/schedule', [DayCloseController::class, 'schedule'])->name('sheet-audit.schedule');
Route::post('/sheet/day-close', [DayCloseController::class, 'store'])->name('sheet-audit.store');
Route::get('/sheet/day-close/{close}', [DayCloseController::class, 'show'])->name('sheet-audit.show');
Route::get('/sheet/day-close/{close}/compare', [DayCloseController::class, 'compare'])->name('sheet-audit.compare');
Route::post('/sheet/day-close/{close}/retake', [DayCloseController::class, 'retake'])->name('sheet-audit.retake');
Route::post('/sheet/day-close/{close}/reopen', [DayCloseController::class, 'reopen'])->name('sheet-audit.reopen');
Route::post('/sheet/day-close/{close}/review', [DayCloseController::class, 'review'])->name('sheet-audit.review');
Route::put('/sheet/day-close/{close}/note', [DayCloseController::class, 'note'])->name('sheet-audit.note');
Route::delete('/sheet/day-close/{close}', [DayCloseController::class, 'destroy'])->name('sheet-audit.destroy');
