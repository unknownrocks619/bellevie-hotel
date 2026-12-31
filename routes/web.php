<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Frontend\HomeController;
use App\Http\Controllers\Frontend\RoomController;
use App\Http\Controllers\Frontend\BookingController;
use App\Http\Controllers\Frontend\BlogController;
use App\Http\Controllers\Frontend\ContactController;
use App\Http\Controllers\Frontend\PageController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\RoomAdminController;
use App\Http\Controllers\Admin\RoomTypeController;
use App\Http\Controllers\Admin\BookingAdminController;
use App\Http\Controllers\Admin\GuestController;
use App\Http\Controllers\Admin\BlogAdminController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\GalleryController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\PageAdminController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\EmailTemplateController;
use App\Http\Controllers\Admin\EmailDesignController;
use App\Http\Controllers\Admin\MailAccountController;
use App\Http\Controllers\Admin\LeadEmailController;
use App\Http\Controllers\Admin\AmenityController;
use App\Http\Controllers\Admin\PricingOptimizerController;
use App\Http\Controllers\Admin\SeoController;
use App\Http\Controllers\Admin\ImageController;
use App\Http\Controllers\Admin\PageBuilderController;
use App\Http\Controllers\Admin\BlogCategoryController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\EventAdminController;
use App\Http\Controllers\Frontend\EventController;
use App\Http\Controllers\Admin\RestaurantAdminController;
use App\Http\Controllers\Admin\RestaurantMenuCategoryController;
use App\Http\Controllers\Admin\RestaurantMenuItemController;
use App\Http\Controllers\Admin\ConferenceAdminController;
use App\Http\Controllers\Admin\ConferenceInquiryController;
use App\Http\Controllers\Frontend\RestaurantController;
use App\Http\Controllers\Frontend\ConferenceController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\StaffController;

// Frontend Routes
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/about', [HomeController::class, 'about'])->name('about');
Route::get('/contact', [ContactController::class, 'index'])->name('contact');
Route::post('/contact', [ContactController::class, 'send'])->name('contact.send');
Route::get('/rooms', [RoomController::class, 'index'])->name('rooms.index');
Route::get('/rooms/{room}', [RoomController::class, 'show'])->name('rooms.show');
Route::get('/booking', [BookingController::class, 'create'])->name('booking.create');
Route::post('/booking', [BookingController::class, 'store'])->name('booking.store');
Route::get('/booking/check-availability', [BookingController::class, 'checkAvailability'])->name('booking.check');
Route::get('/booking/confirmation/{id}', [BookingController::class, 'confirmation'])
    ->name('booking.confirmation')
    ->middleware('signed');
Route::get('/booking/cancel/{booking}/{token}', [BookingController::class, 'cancel'])->name('booking.cancel');

// Guest reviews ("rate your stay" — link from the thank-you email / QR code)
Route::get('/review/{token}', [\App\Http\Controllers\Frontend\ReviewController::class, 'show'])->name('review.show');
Route::post('/review/{token}', [\App\Http\Controllers\Frontend\ReviewController::class, 'store'])->middleware('throttle:10,1')->name('review.store');

// Signing a document online (link from the "Please sign" email + 6-digit code from the second email)
Route::get('/sign/{token}', [\App\Http\Controllers\Frontend\DocumentSignController::class, 'show'])->middleware('throttle:60,1')->name('documents.sign.show');
Route::post('/sign/{token}/verify', [\App\Http\Controllers\Frontend\DocumentSignController::class, 'verify'])->middleware('throttle:10,1')->name('documents.sign.verify');
Route::get('/sign/{token}/file', [\App\Http\Controllers\Frontend\DocumentSignController::class, 'file'])->middleware('throttle:30,1')->name('documents.sign.file');
Route::post('/sign/{token}', [\App\Http\Controllers\Frontend\DocumentSignController::class, 'store'])->middleware('throttle:10,1')->name('documents.sign.store');
Route::get('/sign/{token}/signed', [\App\Http\Controllers\Frontend\DocumentSignController::class, 'download'])->middleware('throttle:30,1')->name('documents.sign.download');
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{post}', [BlogController::class, 'show'])->name('blog.show');
Route::get('/blog/category/{category}', [BlogController::class, 'category'])->name('blog.category');
Route::get('/events', [EventController::class, 'index'])->name('events.index');
Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
Route::get('/restaurant', [RestaurantController::class, 'index'])->name('restaurant.index');
Route::get('/conference', [ConferenceController::class, 'index'])->name('conference.index');
Route::post('/conference/inquiry', [ConferenceController::class, 'storeInquiry'])->name('conference.inquiry');
Route::get('/page/{slug}', [PageController::class, 'show'])->name('page.show');

// Admin Routes
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    // Two-factor sign-in (App\Services\TwoFactor): signed in by password but not yet past admin.auth
    Route::controller(\App\Http\Controllers\Admin\TwoFactorController::class)->prefix('two-factor')->name('two-factor.')->group(function () {
        Route::get('/', 'challenge')->name('challenge');
        Route::post('/', 'verify')->middleware('throttle:10,1')->name('verify');
        Route::post('/recovery', 'recovery')->middleware('throttle:10,1')->name('recovery');
        Route::get('/setup', 'setup')->name('setup');
        Route::post('/setup', 'confirm')->middleware('throttle:10,1')->name('confirm');
        Route::get('/recovery-codes', 'codes')->name('codes');
    });
    // Username accounts: the 6-digit code and the "waiting for device approval" page (App\Services\UsernameLogin)
    Route::controller(\App\Http\Controllers\Admin\LoginCodeController::class)->prefix('sign-in')->name('login-code.')->group(function () {
        Route::get('/code', 'show')->name('show');
        Route::post('/code', 'verify')->middleware('throttle:10,1')->name('verify');
        Route::get('/waiting', 'wait')->name('wait');
        Route::get('/waiting/status', 'status')->middleware('throttle:60,1')->name('status');
        Route::post('/waiting/retry', 'retry')->middleware('throttle:10,1')->name('retry');
    });
    // Every route below is checked against the staff member's permissions (App\Support\Permissions)
    Route::middleware(['admin.auth', 'admin.permission', 'admin.history', 'admin.prefs'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        // My account
        Route::get('/section/{section}', \App\Http\Controllers\Admin\SectionController::class)->name('section');
        // Help & docs (App\Support\Docs: every article, block and picture is gated per user)
        Route::controller(\App\Http\Controllers\Admin\DocsController::class)->prefix('docs')->name('docs.')->group(function () {
            Route::get('/', 'index')->name('home');
            Route::get('/{article}', 'show')->where('article', '[a-z0-9-]+')->name('show');
            Route::get('/{article}/shots/{shot}', 'shot')->where(['article' => '[a-z0-9-]+', 'shot' => '[a-z0-9-]+'])->name('shot');
        });
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
        Route::post('/profile/two-factor/forget', [ProfileController::class, 'forgetDevices'])->name('profile.two-factor.forget');
        Route::post('/profile/two-factor/codes', [ProfileController::class, 'newRecoveryCodes'])->name('profile.two-factor.codes');
        Route::post('/profile/two-factor/reset', [ProfileController::class, 'resetTwoFactor'])->name('profile.two-factor.reset');
        // Staff & permissions (super admin only)
        Route::post('/staff/{staff}/reset-password', [StaffController::class, 'resetPassword'])->name('staff.reset-password');
        Route::post('/staff/{staff}/toggle', [StaffController::class, 'toggle'])->name('staff.toggle');
        Route::post('/staff/{staff}/two-factor-reset', [StaffController::class, 'resetTwoFactor'])->name('staff.two-factor-reset');
        Route::post('/staff/{staff}/login-code/show', [StaffController::class, 'showLoginCode'])->name('staff.login-code.show');
        Route::post('/staff/{staff}/login-code/regenerate', [StaffController::class, 'regenerateLoginCode'])->name('staff.login-code.regenerate');
        Route::post('/staff/{staff}/unblock', [StaffController::class, 'unblock'])->name('staff.unblock');
        Route::post('/staff/{staff}/devices/revoke-all', [StaffController::class, 'revokeAllDevices'])->name('staff.devices.revoke-all');
        Route::post('/staff/{staff}/devices/{device}/revoke', [StaffController::class, 'revokeDevice'])->name('staff.devices.revoke');
        // Device approvals for username accounts (super admin only)
        Route::get('/device-approvals', [\App\Http\Controllers\Admin\DeviceApprovalController::class, 'index'])->name('device-approvals.index');
        Route::get('/device-approvals/count', [\App\Http\Controllers\Admin\DeviceApprovalController::class, 'count'])->name('device-approvals.count');
        Route::post('/device-approvals/{device}/approve', [\App\Http\Controllers\Admin\DeviceApprovalController::class, 'approve'])->name('device-approvals.approve');
        Route::post('/device-approvals/{device}/reject', [\App\Http\Controllers\Admin\DeviceApprovalController::class, 'reject'])->name('device-approvals.reject');
        Route::resource('/staff', StaffController::class)->except('show')->parameters(['staff' => 'staff']);
        Route::resource('/room-types', RoomTypeController::class);
        Route::resource('/rooms', RoomAdminController::class);
        Route::post('/rooms/{room}/toggle-status', [RoomAdminController::class, 'toggleStatus'])->name('rooms.toggle');
        Route::get('/bookings/create', [BookingAdminController::class, 'create'])->name('bookings.create');
        Route::post('/bookings', [BookingAdminController::class, 'store'])->name('bookings.store');
        Route::get('/bookings', [BookingAdminController::class, 'index'])->name('bookings.index');
        Route::get('/bookings/open', [BookingAdminController::class, 'open'])->name('bookings.open');
        Route::get('/bookings/calendar', [BookingAdminController::class, 'calendar'])->name('bookings.calendar');
        Route::get('/bookings/export', [BookingAdminController::class, 'export'])->name('bookings.export');
        Route::get('/bookings/{booking}', [BookingAdminController::class, 'show'])->name('bookings.show');
        Route::patch('/bookings/{booking}/status', [BookingAdminController::class, 'updateStatus'])->name('bookings.status');
        Route::post('/bookings/{booking}/no-show', [BookingAdminController::class, 'markNoShow'])->name('bookings.no-show');
        Route::post('/bookings/{booking}/send-confirmation-email', [BookingAdminController::class, 'sendConfirmationEmail'])->name('bookings.send-confirmation-email');
        Route::post('/bookings/{booking}/send-complete-email', [BookingAdminController::class, 'sendCompleteEmail'])->name('bookings.send-complete-email');
        Route::post('/bookings/{booking}/email-preview', [BookingAdminController::class, 'previewEmail'])->name('bookings.email-preview');
        Route::get('/bookings/{booking}/tab/emails', [BookingAdminController::class, 'tabEmails'])->name('bookings.tab-emails');
        Route::get('/bookings/{booking}/tab/history', [BookingAdminController::class, 'tabHistory'])->name('bookings.tab-history');
        Route::patch('/bookings/{booking}/notes', [BookingAdminController::class, 'updateNotes'])->name('bookings.notes');
        Route::get('/bookings/{booking}/email-composer', [BookingAdminController::class, 'composer'])->name('bookings.email-composer');
        Route::get('/bookings/{booking}/emails/{email}', [BookingAdminController::class, 'showEmail'])->name('bookings.emails.show');
        Route::patch('/bookings/{booking}/payment', [BookingAdminController::class, 'updatePayment'])->name('bookings.payment');
        Route::patch('/bookings/{booking}/dates', [BookingAdminController::class, 'updateDates'])->name('bookings.dates');
        Route::post('/bookings/{booking}/people', [BookingAdminController::class, 'personStore'])->name('bookings.people.store');
        Route::patch('/bookings/{booking}/people/{person}', [BookingAdminController::class, 'personUpdate'])->name('bookings.people.update');
        Route::patch('/bookings/{booking}/people/{person}/dates', [BookingAdminController::class, 'personDates'])->name('bookings.people.dates');
        Route::patch('/bookings/{booking}/people/{person}/stay', [BookingAdminController::class, 'personStay'])->name('bookings.people.stay');
        Route::patch('/bookings/{booking}/people/{person}/room', [BookingAdminController::class, 'personRoom'])->name('bookings.people.room');
        Route::patch('/bookings/{booking}/people/{person}/price', [BookingAdminController::class, 'personPrice'])->name('bookings.people.price');
        Route::patch('/bookings/{booking}/people/{person}/primary', [BookingAdminController::class, 'personPrimary'])->name('bookings.people.primary');
        Route::patch('/bookings/{booking}/people/{person}/check-in', [BookingAdminController::class, 'personCheckIn'])->name('bookings.people.check-in');
        Route::patch('/bookings/{booking}/people/{person}/check-out', [BookingAdminController::class, 'personCheckOut'])->name('bookings.people.check-out');
        Route::patch('/bookings/{booking}/check-in-all', [BookingAdminController::class, 'checkInAll'])->name('bookings.check-in-all');
        Route::patch('/bookings/{booking}/check-out-all', [BookingAdminController::class, 'checkOutAll'])->name('bookings.check-out-all');
        Route::delete('/bookings/{booking}/people/{person}', [BookingAdminController::class, 'personDestroy'])->name('bookings.people.destroy');
        Route::patch('/bookings/{booking}/price', [BookingAdminController::class, 'updatePrice'])->name('bookings.price');
        Route::patch('/bookings/{booking}/tax-exempt', [BookingAdminController::class, 'updateTaxExempt'])->name('bookings.tax-exempt');
        Route::post('/bookings/{booking}/invoice', [\App\Http\Controllers\Admin\BookingInvoiceController::class, 'store'])->name('bookings.invoice.store');
        Route::get('/bookings/{booking}/invoice', [\App\Http\Controllers\Admin\BookingInvoiceController::class, 'show'])->name('bookings.invoice.show');
        Route::delete('/bookings/{booking}/invoice', [\App\Http\Controllers\Admin\BookingInvoiceController::class, 'destroy'])->name('bookings.invoice.destroy');
        Route::get('/amount-alerts', [\App\Http\Controllers\Admin\AmountAlertController::class, 'index'])->name('amount-alerts.index');
        Route::post('/amount-alerts/review', [\App\Http\Controllers\Admin\AmountAlertController::class, 'review'])->name('amount-alerts.review');
        Route::post('/disparities/{disparity}/resolve', [\App\Http\Controllers\Admin\DisparityController::class, 'resolve'])->name('disparities.resolve');
        Route::post('/disparities/{disparity}/reject', [\App\Http\Controllers\Admin\DisparityController::class, 'reject'])->name('disparities.reject');
        Route::delete('/bookings/{booking}', [BookingAdminController::class, 'destroy'])->name('bookings.destroy');
        Route::get('/guests', [GuestController::class, 'index'])->name('guests.index');
        Route::get('/guests/{guest}', [GuestController::class, 'show'])->name('guests.show');
        Route::get('/guests/{guest}/edit', [GuestController::class, 'edit'])->name('guests.edit');
        Route::patch('/guests/{guest}', [GuestController::class, 'update'])->name('guests.update');
        Route::delete('/guests/{guest}', [GuestController::class, 'destroy'])->name('guests.destroy');
        Route::post('/guests/{guest}/note', [GuestController::class, 'addNote'])->name('guests.note');
        // Analytics
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/analytics/sessions', [AnalyticsController::class, 'sessions'])->name('analytics.sessions');
        Route::get('/analytics/sessions/{session}', [AnalyticsController::class, 'showSession'])->name('analytics.sessions.show');
        Route::get('/analytics/leads', [AnalyticsController::class, 'leads'])->name('analytics.leads');
        Route::get('/analytics/daily-sheet', \App\Http\Controllers\Admin\DailySheetReportController::class)->name('analytics.daily-sheet');
        Route::get('/analytics/daily-sheet/csv', [\App\Http\Controllers\Admin\DailySheetReportController::class, 'csv'])->name('analytics.daily-sheet.csv');

        // Report and Analytics → Bulk upload
        Route::get('/bulk-upload', [\App\Http\Controllers\Admin\BulkUploadController::class, 'index'])->name('bulk-upload.index');
        Route::get('/bulk-upload/inventory', [\App\Http\Controllers\Admin\BulkUploadController::class, 'inventory'])->name('bulk-upload.inventory');
        Route::get('/bulk-upload/inventory/template', [\App\Http\Controllers\Admin\BulkUploadController::class, 'template'])->name('bulk-upload.template');
        Route::post('/bulk-upload/inventory', [\App\Http\Controllers\Admin\BulkUploadController::class, 'read'])->name('bulk-upload.read');
        Route::get('/bulk-upload/inventory/{token}', [\App\Http\Controllers\Admin\BulkUploadController::class, 'preview'])->name('bulk-upload.preview')->where('token', '[A-Za-z0-9]{40}');
        Route::post('/bulk-upload/inventory/{token}', [\App\Http\Controllers\Admin\BulkUploadController::class, 'store'])->name('bulk-upload.store')->where('token', '[A-Za-z0-9]{40}');
        // Leads / enquiry pipeline
        Route::patch('/leads/{lead}/status', [LeadController::class, 'updateStatus'])->name('leads.status');
        Route::post('/leads/{lead}/activity', [LeadController::class, 'addActivity'])->name('leads.activity');
        Route::get('/leads/{lead}/tab/activity', [LeadController::class, 'tabActivity'])->name('leads.tab-activity');   // lead page tabs loaded when first opened
        Route::get('/leads/{lead}/tab/stays', [LeadController::class, 'tabStays'])->name('leads.tab-stays');
        Route::get('/leads/{lead}/tab/journey', [LeadController::class, 'tabJourney'])->name('leads.tab-journey');
        Route::get('/leads/{lead}/activity-files/{file}', [LeadController::class, 'activityFile'])->name('leads.activity-files.show'); // signed link to a private file
        Route::patch('/leads/{lead}/quick', [LeadController::class, 'quickUpdate'])->name('leads.quick-update');
        Route::post('/leads/{lead}/company', [LeadController::class, 'createCompany'])->name('leads.create-company'); // "Create company from this lead"
        Route::post('/leads/{lead}/emails', [LeadEmailController::class, 'store'])->name('leads.emails.store');
        Route::post('/leads/{lead}/emails/preview', [LeadEmailController::class, 'preview'])->name('leads.emails.preview');
        Route::get('/leads/{lead}/emails/{email}', [LeadEmailController::class, 'show'])->name('leads.emails.show');
        Route::post('/leads/{lead}/assign', [LeadController::class, 'assign'])->name('leads.assign');
        Route::post('/leads/{lead}/claim', [LeadController::class, 'claim'])->name('leads.claim');
        Route::delete('/leads/spam/purge', [LeadController::class, 'purgeSpam'])->name('leads.spam.purge'); // delete every lead in the Spam tab
        Route::post('/leads/{lead}/spam', [LeadController::class, 'markSpam'])->name('leads.spam');
        Route::delete('/leads/{lead}/spam', [LeadController::class, 'notSpam'])->name('leads.spam.restore');
        Route::post('/leads/{lead}/requirements/amend', [LeadController::class, 'amendRequirements'])->name('leads.requirements.amend');
        Route::post('/leads/{lead}/proformas', [LeadController::class, 'storeProforma'])->name('leads.proformas.store');
        Route::get('/leads/{lead}/proformas/{proforma}', [LeadController::class, 'showProforma'])->name('leads.proformas.show');
        Route::delete('/leads/{lead}/proformas/{proforma}', [LeadController::class, 'destroyProforma'])->name('leads.proformas.destroy');
        Route::post('/leads/{lead}/invoices', [\App\Http\Controllers\Admin\LeadInvoiceController::class, 'store'])->name('leads.invoices.store');
        Route::get('/leads/{lead}/invoices/{invoice}', [\App\Http\Controllers\Admin\LeadInvoiceController::class, 'show'])->name('leads.invoices.show');
        Route::get('/leads/{lead}/invoices/{invoice}/pdf', [\App\Http\Controllers\Admin\LeadInvoiceController::class, 'pdf'])->name('leads.invoices.pdf');
        Route::delete('/leads/{lead}/invoices/{invoice}', [\App\Http\Controllers\Admin\LeadInvoiceController::class, 'destroy'])->name('leads.invoices.destroy');
        // Proposal tab: stage 2 of the client lifecycle, "Service proposal submitted" (by email / physical delivery)
        Route::post('/leads/{lead}/proposals', [\App\Http\Controllers\Admin\LeadProposalController::class, 'store'])->name('leads.proposals.store');
        Route::put('/leads/{lead}/proposals/{proposal}', [\App\Http\Controllers\Admin\LeadProposalController::class, 'update'])->name('leads.proposals.update'); // multipart form posted with _method=PUT
        Route::patch('/leads/{lead}/proposals/{proposal}/status', [\App\Http\Controllers\Admin\LeadProposalController::class, 'status'])->name('leads.proposals.status');
        Route::delete('/leads/{lead}/proposals/{proposal}', [\App\Http\Controllers\Admin\LeadProposalController::class, 'destroy'])->name('leads.proposals.destroy');
        Route::get('/leads/{lead}/proposal-files/{file}', [\App\Http\Controllers\Admin\LeadProposalController::class, 'file'])->name('leads.proposals.file'); // signed link to a private file
        Route::resource('/leads', LeadController::class);
        Route::resource('/blog', BlogAdminController::class);
        Route::resource('/blog-categories', BlogCategoryController::class);
        // Menu routes — edit/update/destroy work on MenuItem (type hint resolves correctly)
        Route::post('/menus/reorder', [MenuController::class, 'reorder'])->name('menus.reorder');
        Route::get('/menus', [MenuController::class, 'index'])->name('menus.index');
        Route::get('/menus/create', [MenuController::class, 'create'])->name('menus.create');
        Route::post('/menus', [MenuController::class, 'store'])->name('menus.store');
        Route::get('/menus/{menu}/edit', [MenuController::class, 'edit'])->name('menus.edit');
        Route::put('/menus/{menu}', [MenuController::class, 'update'])->name('menus.update');
        Route::delete('/menus/{menu}', [MenuController::class, 'destroy'])->name('menus.destroy');
        // SEO image removal
        Route::post('/seo/{seo}/remove-image', [SeoController::class, 'removeImage'])->name('seo.remove-image');
        // Image library
        Route::get('/images', [ImageController::class, 'index'])->name('images.index');
        Route::post('/images/save', [ImageController::class, 'save'])->name('images.save');
        Route::delete('/images/{image}', [ImageController::class, 'destroy'])->name('images.destroy');
        Route::delete('/gallery/bulk', [GalleryController::class, 'bulkDestroy'])->name('gallery.bulkDestroy');
        Route::get('/gallery/cloudinary-library', [GalleryController::class, 'cloudinaryLibrary'])->name('gallery.cloudinaryLibrary');
        Route::post('/gallery/import', [GalleryController::class, 'importToGallery'])->name('gallery.import');
        Route::post('/gallery/reorder', [GalleryController::class, 'reorder'])->name('gallery.reorder');
        Route::resource('/gallery', GalleryController::class);
        Route::resource('/testimonials', TestimonialController::class);
        Route::get('/history', [\App\Http\Controllers\Admin\HistoryController::class, 'index'])->name('history.index');
        Route::get('/reviews', [\App\Http\Controllers\Admin\ReviewController::class, 'index'])->name('reviews.index');
        Route::patch('/reviews/{review}/status', [\App\Http\Controllers\Admin\ReviewController::class, 'updateStatus'])->name('reviews.status');
        Route::delete('/reviews/{review}', [\App\Http\Controllers\Admin\ReviewController::class, 'destroy'])->name('reviews.destroy');
        Route::resource('/pages', PageAdminController::class);
        // Page Builder routes
        Route::get('/pages/{page}/builder', [PageBuilderController::class, 'editPage'])->name('builder.editPage');
        Route::post('/pages/{page}/builder/save', [PageBuilderController::class, 'savePage'])->name('builder.savePage');
        Route::get('/home/builder', [PageBuilderController::class, 'editHome'])->name('builder.editHome');
        Route::post('/home/builder/save', [PageBuilderController::class, 'saveHome'])->name('builder.saveHome');
        Route::get('/contact/builder', [PageBuilderController::class, 'editContact'])->name('builder.editContact');
        Route::post('/contact/builder/save', [PageBuilderController::class, 'saveContact'])->name('builder.saveContact');
        Route::get('/faqs/by-category', [FaqController::class, 'byCategory'])->name('faqs.by-category');
        Route::resource('/faqs', FaqController::class);
        Route::resource('/events', EventAdminController::class)->except('show');
        // Restaurant page (singleton — no delete route, only toggle is_active)
        Route::get('/restaurant', [RestaurantAdminController::class, 'edit'])->name('restaurant.edit');
        Route::post('/restaurant', [RestaurantAdminController::class, 'update'])->name('restaurant.update');
        Route::post('/restaurant/categories/reorder', [RestaurantMenuCategoryController::class, 'reorder'])->name('restaurant.categories.reorder');
        Route::resource('/restaurant/categories', RestaurantMenuCategoryController::class)
            ->parameters(['categories' => 'category'])
            ->except('show')
            ->names('restaurant.categories');
        Route::post('/restaurant/menu-items/reorder', [RestaurantMenuItemController::class, 'reorder'])->name('restaurant.menu-items.reorder');
        Route::post('/restaurant/menu-items/{menuItem}/toggle-status', [RestaurantMenuItemController::class, 'toggleStatus'])->name('restaurant.menu-items.toggle-status');
        Route::resource('/restaurant/menu-items', RestaurantMenuItemController::class)
            ->except('show')
            ->names('restaurant.menu-items');
        // Conference page (singleton — no delete route, only toggle is_active)
        Route::get('/conference', [ConferenceAdminController::class, 'edit'])->name('conference.edit');
        Route::post('/conference', [ConferenceAdminController::class, 'update'])->name('conference.update');
        Route::get('/conference/inquiries', [ConferenceInquiryController::class, 'index'])->name('conference-inquiries.index');
        Route::get('/conference/inquiries/{inquiry}', [ConferenceInquiryController::class, 'show'])->name('conference-inquiries.show');
        Route::patch('/conference/inquiries/{inquiry}', [ConferenceInquiryController::class, 'update'])->name('conference-inquiries.update');
        Route::delete('/conference/inquiries/{inquiry}', [ConferenceInquiryController::class, 'destroy'])->name('conference-inquiries.destroy');
        Route::resource('/amenities', AmenityController::class);
        Route::get('/pricing', [PricingOptimizerController::class, 'index'])->name('pricing.index');
        Route::post('/pricing/{room}/apply', [PricingOptimizerController::class, 'apply'])->name('pricing.apply');
        Route::post('/pricing/{room}/reset', [PricingOptimizerController::class, 'reset'])->name('pricing.reset');
        Route::post('/pricing/{room}/clear-cooldown', [PricingOptimizerController::class, 'clearCooldown'])->name('pricing.clear-cooldown');
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/mail-accounts', [MailAccountController::class, 'store'])->name('settings.mail-accounts.store');
        Route::put('/settings/mail-accounts/{mailAccount}', [MailAccountController::class, 'update'])->name('settings.mail-accounts.update');
        Route::delete('/settings/mail-accounts/{mailAccount}', [MailAccountController::class, 'destroy'])->name('settings.mail-accounts.destroy');
        Route::post('/settings/mail-accounts/{mailAccount}/test', [MailAccountController::class, 'test'])->name('settings.mail-accounts.test');
        // Settings → Statuses → Lead status (AJAX; each needs the "Manage lead statuses" extra, see App\Support\Permissions)
        Route::post('/settings/lead-statuses', [\App\Http\Controllers\Admin\LeadStatusController::class, 'store'])->name('settings.lead-statuses.store');
        Route::put('/settings/lead-statuses/order', [\App\Http\Controllers\Admin\LeadStatusController::class, 'reorder'])->name('settings.lead-statuses.reorder');
        Route::patch('/settings/lead-statuses/{leadStatus}', [\App\Http\Controllers\Admin\LeadStatusController::class, 'update'])->name('settings.lead-statuses.update');
        Route::put('/settings/lead-statuses/{leadStatus}/triggers', [\App\Http\Controllers\Admin\LeadStatusController::class, 'triggers'])->name('settings.lead-statuses.triggers');
        Route::delete('/settings/lead-statuses/{leadStatus}', [\App\Http\Controllers\Admin\LeadStatusController::class, 'destroy'])->name('settings.lead-statuses.destroy');
        // Settings → Leads → Rate types: the discounts a proposal is offered at (AJAX; each needs the "Manage rate types" extra)
        Route::post('/settings/rate-types', [\App\Http\Controllers\Admin\RateTypeController::class, 'store'])->name('settings.rate-types.store');
        Route::patch('/settings/rate-types/{rateType}', [\App\Http\Controllers\Admin\RateTypeController::class, 'update'])->name('settings.rate-types.update');
        Route::delete('/settings/rate-types/{rateType}', [\App\Http\Controllers\Admin\RateTypeController::class, 'destroy'])->name('settings.rate-types.destroy');
        Route::get('/email-templates', [EmailTemplateController::class, 'index'])->name('email-templates.index');
        Route::get('/email-templates/{emailTemplate}/edit', [EmailTemplateController::class, 'edit'])->name('email-templates.edit');
        Route::put('/email-templates/{emailTemplate}', [EmailTemplateController::class, 'update'])->name('email-templates.update');
        Route::get('/settings/email-design', [EmailDesignController::class, 'index'])->name('email-design.index');
        Route::put('/settings/email-design', [EmailDesignController::class, 'update'])->name('email-design.update');
        Route::get('/settings/email-design/preview/{design}', [EmailDesignController::class, 'preview'])->name('email-design.preview');

        require __DIR__.'/inventory.php';
        require __DIR__.'/documents.php';
        require __DIR__.'/invoices.php';
        require __DIR__.'/sheet.php';
        require __DIR__.'/engineering.php';
    });
});
