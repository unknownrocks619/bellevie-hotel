<?php

/*
 * Booking payments, companies and the Invoices menu (spec: docs/superpowers/specs/2026-12-08-payments-invoices-companies-design.md).
 * Required inside the admin route group of routes/web.php, so names get the `admin.` prefix and every route goes
 * through admin.auth / admin.permission / admin.history.
 */

use App\Http\Controllers\Admin\BookingPaymentController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\InvoiceEmailController;
use App\Http\Controllers\Admin\LeadPaymentController;
use App\Http\Controllers\Admin\TransactionController;
use Illuminate\Support\Facades\Route;

// Payments on a booking (several per booking; each with its method's details and proof).
Route::post('/bookings/{booking}/payments', [BookingPaymentController::class, 'store'])->name('bookings.payments.store');
Route::get('/bookings/{booking}/payments/{payment}/proof', [BookingPaymentController::class, 'proof'])->name('bookings.payments.proof');
Route::delete('/bookings/{booking}/payments/{payment}', [BookingPaymentController::class, 'destroy'])->name('bookings.payments.destroy');
Route::get('/bookings/{booking}/payments/{payment}/edit', [BookingPaymentController::class, 'edit'])->name('bookings.payments.edit');
Route::put('/bookings/{booking}/payments/{payment}', [BookingPaymentController::class, 'update'])->name('bookings.payments.update');
// Payments on a lead without a booking (paid against its proforma, then its invoice).
Route::post('/leads/{lead}/payments', [LeadPaymentController::class, 'store'])->name('leads.payments.store');
Route::get('/leads/{lead}/payments/{payment}/proof', [LeadPaymentController::class, 'proof'])->name('leads.payments.proof');
Route::delete('/leads/{lead}/payments/{payment}', [LeadPaymentController::class, 'destroy'])->name('leads.payments.destroy');
Route::get('/leads/{lead}/payments/{payment}/edit', [LeadPaymentController::class, 'edit'])->name('leads.payments.edit');
Route::put('/leads/{lead}/payments/{payment}', [LeadPaymentController::class, 'update'])->name('leads.payments.update');
Route::patch('/bookings/{booking}/company', [BookingPaymentController::class, 'company'])->name('bookings.company');
Route::post('/bookings/{booking}/queue', [InvoiceController::class, 'queue'])->name('bookings.queue');
Route::delete('/bookings/{booking}/queue', [InvoiceController::class, 'unqueue'])->name('bookings.unqueue');

// Invoices menu
Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
Route::get('/invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
Route::get('/invoices/collate/preview', [InvoiceController::class, 'collatePreview'])->name('invoices.collate-preview');
Route::post('/invoices/collate', [InvoiceController::class, 'collate'])->name('invoices.collate');
// One of a daily-sheet guest's own invoices (several per stay, each for what isn't billed yet).
Route::post('/invoices/stay/{stay}', [InvoiceController::class, 'stayStore'])->name('invoices.stay-store');
Route::post('/invoices/normalisee/lead/{lead}', [InvoiceController::class, 'leadNormalisee'])->name('invoices.lead-normalisee');
Route::post('/invoices/normalisee/booking/{booking}', [InvoiceController::class, 'bookingNormalisee'])->name('invoices.booking-normalisee');
Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show')->withTrashed();
Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf')->withTrashed();
// Emailing a booking / collated invoice as a PDF (lead invoices are emailed from the lead page)
Route::get('/invoices/{invoice}/email', [InvoiceEmailController::class, 'composer'])->name('invoices.email-composer');
Route::post('/invoices/{invoice}/email/preview', [InvoiceEmailController::class, 'preview'])->name('invoices.email-preview');
Route::post('/invoices/{invoice}/email', [InvoiceEmailController::class, 'send'])->name('invoices.email-send');
Route::get('/invoices/{invoice}/emails/{email}', [InvoiceEmailController::class, 'show'])->name('invoices.emails.show');
Route::patch('/invoices/{invoice}/number', [InvoiceController::class, 'renumber'])->name('invoices.number'); // super admin
Route::patch('/invoices/{invoice}/normalisee', [InvoiceController::class, 'normalisee'])->name('invoices.normalisee');
Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');

// System → Companies
Route::get('/companies/search', [CompanyController::class, 'search'])->name('companies.search');
Route::post('/companies/{company}/tax-document', [CompanyController::class, 'taxDocument'])->name('companies.tax-document'); // create its exemption certificate document
Route::patch('/companies/{company}/financial-status', [CompanyController::class, 'financialStatus'])->name('companies.financial-status'); // client financial status (extra)
Route::resource('/companies', CompanyController::class)->except('show');

// Transactions: every payment recorded anywhere, read-only (opening / deleting happens where it was recorded).
Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
Route::get('/transactions/csv', [TransactionController::class, 'csv'])->name('transactions.csv');
