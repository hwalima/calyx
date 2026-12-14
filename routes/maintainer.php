<?php


use App\Http\Controllers\Maintainer\DashboardController;
use App\Http\Controllers\Maintainer\InformationController;
use App\Http\Controllers\Maintainer\MaintenanceController;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'maintainer', 'as' => 'maintainer.', 'middleware' => ['auth', 'maintainer']], function () {
    Route::get('/', [DashboardController::class, 'dashboard'])->name('dashboard');
    Route::get('notification', [DashboardController::class, 'notification'])->name('notification');

    Route::group(['prefix' => 'information', 'as' => 'information.'], function () {
        Route::get('/', [InformationController::class, 'index'])->name('index');
        Route::get('get-info', [InformationController::class, 'getInfo'])->name('get.info'); // ajax
    });

    Route::group(['prefix' => 'maintenance', 'as' => 'maintenance.'], function () {
        Route::get('/', [MaintenanceController::class, 'index'])->name('index');
        Route::get('details/{id}', [MaintenanceController::class, 'details'])->whereNumber('id')->name('details');
        Route::post('store', [MaintenanceController::class, 'store'])->name('store');
        Route::post('reply', [MaintenanceController::class, 'reply'])->name('reply');
        Route::post('status-change', [MaintenanceController::class, 'statusChange'])->name('status.change');
        Route::post('priority', [MaintenanceController::class, 'priority'])->name('priority');
        Route::post('category', [MaintenanceController::class, 'category'])->name('category');
        Route::post('cost', [MaintenanceController::class, 'cost'])->name('cost');
        Route::delete('delete/{id}', [MaintenanceController::class, 'delete'])->whereNumber('id')->name('delete');
        Route::get('export/pdf', [MaintenanceController::class, 'exportPdf'])->name('export.pdf');
        Route::get('export/excel', [MaintenanceController::class, 'exportExcel'])->name('export.excel');
    });
    // Old Tickets and Maintenance Request addresses
    Route::get('ticket', [MaintenanceController::class, 'legacyTicket']);
    Route::get('ticket/details/{id}', [MaintenanceController::class, 'legacyTicket'])->whereNumber('id');
    Route::get('maintenance-request', [MaintenanceController::class, 'legacyRequest']);
    Route::get('maintenance-request/view/{id}', [MaintenanceController::class, 'legacyRequest'])->whereNumber('id');
});
