<?php

use App\Http\Controllers\Tenant\MessageController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\DocumentController;
use App\Http\Controllers\Tenant\InformationController;
use App\Http\Controllers\Tenant\InvoiceController;
use App\Http\Controllers\Tenant\MaintenanceController;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'tenant', 'as' => 'tenant.', 'middleware' => ['auth', 'tenant']], function () {
    Route::get('/', [DashboardController::class, 'dashboard'])->name('dashboard');
    Route::get('notification', [DashboardController::class, 'notification'])->name('notification');
    Route::get('notices', [DashboardController::class, 'notices'])->name('notices');

    Route::get('statement', [\App\Http\Controllers\BillingDocumentController::class, 'statement'])->name('statement');
    Route::group(['prefix' => 'invoice', 'as' => 'invoice.'], function () {
        Route::get('/', [InvoiceController::class, 'index'])->name('index');
        Route::get('print/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'invoice'])->name('print');
        Route::get('receipt/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'receipt'])->name('receipt');
        Route::get('view/{id}', [InvoiceController::class, 'view'])->name('view');
        Route::get('pay/{id}', [InvoiceController::class, 'pay'])->name('pay');
        Route::get('get-currency-by-gateway', [InvoiceController::class, 'getCurrencyByGateway'])->name('get.currency');
    });

    Route::group(['prefix' => 'information', 'as' => 'information.'], function () {
        Route::get('/', [InformationController::class, 'index'])->name('index');
        Route::get('get-info', [InformationController::class, 'getInfo'])->name('get.info'); // ajax
    });

    Route::group(['prefix' => 'document', 'as' => 'document.'], function () {
        Route::get('/', [DocumentController::class, 'index'])->name('index');
        Route::post('store', [DocumentController::class, 'store'])->name('store');
        Route::get('get-info', [DocumentController::class, 'getInfo'])->name('get.info'); // ajax
        Route::get('get-config-info', [DocumentController::class, 'getConfigInfo'])->name('get.config.info'); // ajax
        Route::delete('delete/{id}', [DocumentController::class, 'delete'])->name('delete');
        Route::get('lease/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'lease'])->name('lease');
        Route::get('notice/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'notice'])->name('notice');
    });


    Route::group(['prefix' => 'maintenance', 'as' => 'maintenance.'], function () {
        Route::get('/', [MaintenanceController::class, 'index'])->name('index');
        Route::get('details/{id}', [MaintenanceController::class, 'details'])->whereNumber('id')->name('details');
        Route::post('store', [MaintenanceController::class, 'store'])->name('store');
        Route::post('reply', [MaintenanceController::class, 'reply'])->name('reply');
        Route::post('status-change', [MaintenanceController::class, 'statusChange'])->name('status.change');
        Route::delete('delete/{id}', [MaintenanceController::class, 'delete'])->whereNumber('id')->name('delete');
    });
    // Old Tickets and Maintenance Request addresses
    Route::get('ticket', [MaintenanceController::class, 'legacyTicket']);
    Route::get('ticket/details/{id}', [MaintenanceController::class, 'legacyTicket'])->whereNumber('id');
    Route::get('maintenance-request', [MaintenanceController::class, 'legacyRequest']);
    Route::get('maintenance-request/view/{id}', [MaintenanceController::class, 'legacyRequest'])->whereNumber('id');
    Route::group(['prefix' => 'chats', 'as' => 'chats.'], function () {
        Route::get('/', [MessageController::class, 'index'])->name('index');
        Route::get('single-user-chat', [MessageController::class, 'thread'])->name('single_user_chat');
        Route::get('poll', [MessageController::class, 'poll'])->name('poll');
        Route::get('file/{id}', [MessageController::class, 'attachment'])->whereNumber('id')->name('file');
        Route::post('send-message', [MessageController::class, 'send'])->name('send_message');
    });
});
