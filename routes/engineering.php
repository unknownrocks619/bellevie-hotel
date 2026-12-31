<?php

/*
 * Engineering (spec: docs/superpowers/specs/2026-12-30-engineering-design.md): machines, problems, regular checks.
 * Required inside the admin route group of routes/web.php, so names get the `admin.` prefix.
 * Permission module "engineering"; which tick each route needs: App\Support\Permissions.
 */

use App\Http\Controllers\Admin\Engineering\DetailsController;
use App\Http\Controllers\Admin\Engineering\JobController;
use App\Http\Controllers\Admin\Engineering\MachineController;
use App\Http\Controllers\Admin\Engineering\ReportController;
use App\Http\Controllers\Admin\Engineering\SetupController;
use App\Http\Controllers\Admin\Engineering\WorkController;
use Illuminate\Support\Facades\Route;

Route::prefix('engineering')->name('engineering.')->group(function () {
    Route::get('/', [WorkController::class, 'index'])->name('work.index');

    Route::get('/machines', [MachineController::class, 'index'])->name('machines.index');
    Route::get('/machines/create', [MachineController::class, 'create'])->name('machines.create');
    Route::post('/machines', [MachineController::class, 'store'])->name('machines.store');
    Route::get('/machines/{asset}', [MachineController::class, 'show'])->whereNumber('asset')->name('machines.show');
    Route::put('/machines/{asset}', [MachineController::class, 'update'])->whereNumber('asset')->name('machines.update');
    Route::post('/machines/{asset}/move', [MachineController::class, 'move'])->whereNumber('asset')->name('machines.move');
    Route::post('/machines/{asset}/retire', [MachineController::class, 'retire'])->whereNumber('asset')->name('machines.retire');
    // {asset} = the piece from stock being put into use
    Route::post('/machines/{asset}/install', [MachineController::class, 'install'])->whereNumber('asset')->name('machines.install');
    // {asset} = the piece or typed part whose fitting was recorded by mistake
    Route::post('/machines/{asset}/undo-fitting', [MachineController::class, 'undoFitting'])->whereNumber('asset')->name('machines.undo-fitting');
    // GET = the form, POST = save it (one name, so one permission)
    Route::match(['get', 'post'], '/machines/{asset}/check', [MachineController::class, 'check'])->whereNumber('asset')->name('machines.check');

    Route::get('/report', [ReportController::class, 'create'])->name('report.create');
    Route::post('/report', [ReportController::class, 'store'])->name('report.store');
    Route::get('/report/machines', [ReportController::class, 'machines'])->name('report.machines');

    Route::match(['get', 'post'], '/jobs/{job}/finish', [JobController::class, 'finish'])->whereNumber('job')->name('jobs.finish');
    Route::post('/jobs/{job}/cancel', [JobController::class, 'cancel'])->whereNumber('job')->name('jobs.cancel');
    Route::get('/jobs/{job}/photos/{photo}', [JobController::class, 'photo'])->whereNumber(['job', 'photo'])->name('jobs.photos.show');

    // {asset} = any piece of the group (one stock entry, one item) whose details are filled in together
    Route::get('/details', [DetailsController::class, 'index'])->name('details.index');
    Route::get('/details/{asset}', [DetailsController::class, 'edit'])->whereNumber('asset')->name('details.edit');
    Route::put('/details/{asset}', [DetailsController::class, 'update'])->whereNumber('asset')->name('details.update');

    Route::get('/setup', [SetupController::class, 'index'])->name('setup.index');
    Route::put('/setup', [SetupController::class, 'update'])->name('setup.update');
});
