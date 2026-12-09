<?php

/*
 * CRM → Documents (contracts sent for signature). Required inside the admin route group of routes/web.php,
 * so every route here is `admin.documents.*` and goes through admin.auth / admin.permission / admin.history.
 * Public signing routes (/sign/{token}) live in routes/web.php.
 */

use App\Http\Controllers\Admin\Documents\DocumentController;
use App\Http\Controllers\Admin\Documents\DocumentLookupController;
use App\Http\Controllers\Admin\Documents\DocumentSendController;
use App\Http\Controllers\Admin\Documents\DocumentVersionController;
use Illuminate\Support\Facades\Route;

Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
// Search-as-you-type pickers (Select2). Before /documents/{document} so "lookup" isn't read as a document id.
Route::get('/documents/lookup/leads', [DocumentLookupController::class, 'leads'])->name('documents.lead-search');
Route::get('/documents/lookup/documents', [DocumentLookupController::class, 'documents'])->name('documents.search');
Route::get('/documents/create', [DocumentController::class, 'create'])->name('documents.create');
Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store');
Route::get('/documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
Route::put('/documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
Route::patch('/documents/{document}/status', [DocumentController::class, 'status'])->name('documents.status');
Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
Route::patch('/documents/{document}/restore', [DocumentController::class, 'restore'])->name('documents.restore')->withTrashed(); // super admin only
Route::patch('/documents/{document}/lead', [DocumentController::class, 'attachLead'])->name('documents.attach');  // add to a lead
Route::delete('/documents/{document}/lead', [DocumentController::class, 'detachLead'])->name('documents.detach'); // remove from its lead
Route::patch('/documents/{document}/use-master', [DocumentController::class, 'useMaster'])->name('documents.use-master'); // copy → follow the original again
Route::post('/documents/{document}/record', [DocumentController::class, 'record'])->name('documents.record');
Route::get('/documents/{document}/signed', [DocumentController::class, 'signed'])->name('documents.signed');
Route::get('/documents/{document}/signing-record', [DocumentController::class, 'signingRecord'])->name('documents.signing-record'); // super admin only

Route::post('/documents/{document}/versions', [DocumentVersionController::class, 'store'])->name('documents.versions.store');
Route::get('/documents/{document}/versions/{version}', [DocumentVersionController::class, 'show'])->name('documents.versions.show');
Route::put('/documents/{document}/fields', [DocumentVersionController::class, 'fields'])->name('documents.fields');

Route::get('/documents/{document}/composer', [DocumentSendController::class, 'composer'])->name('documents.composer');
Route::post('/documents/{document}/preview', [DocumentSendController::class, 'preview'])->name('documents.preview');
Route::post('/documents/{document}/send', [DocumentSendController::class, 'send'])->name('documents.send');
Route::post('/documents/{document}/requests/{signRequest}/cancel', [DocumentSendController::class, 'cancel'])->name('documents.requests.cancel');
Route::get('/documents/{document}/requests/{signRequest}/code', [DocumentSendController::class, 'code'])->name('documents.requests.code');
Route::get('/documents/{document}/emails/{email}', [DocumentSendController::class, 'email'])->name('documents.emails.show');
