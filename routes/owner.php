<?php

use App\Http\Controllers\AiInsightController;
use App\Http\Controllers\Owner\CurrencyController;
use App\Http\Controllers\Owner\DashboardController;
use App\Http\Controllers\Owner\DocumentController;
use App\Http\Controllers\Owner\ExpenseController;
use App\Http\Controllers\Owner\ExpenseTypeController;
use App\Http\Controllers\Owner\GatewayController;
use App\Http\Controllers\Owner\InformationController;
use App\Http\Controllers\Owner\InvoiceController;
use App\Http\Controllers\Owner\InvoiceRecurringController;
use App\Http\Controllers\Owner\InvoiceTypeController;
use App\Http\Controllers\Owner\KycConfigController;
use App\Http\Controllers\Owner\LocationController;
use App\Http\Controllers\Owner\MaintainerController;
use App\Http\Controllers\Owner\MaintenanceIssueController;
use App\Http\Controllers\Owner\MaintenanceController;
use App\Http\Controllers\Owner\MessageController;
use App\Http\Controllers\Owner\NoticeBoardController;
use App\Http\Controllers\Owner\PropertyController;
use App\Http\Controllers\Owner\ReportController;
use App\Http\Controllers\Owner\RolePermissionController;
use App\Http\Controllers\Owner\SettingController;
use App\Http\Controllers\Owner\TeamMemberController;
use App\Http\Controllers\Owner\TenantController;
use App\Http\Controllers\Owner\TicketTopicController;
use App\Http\Controllers\Tenancy\DomainController;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'owner', 'as' => 'owner.', 'middleware' => ['auth', 'owner']], function () {
    Route::get('/', [DashboardController::class, 'dashboard'])->name('dashboard');

    Route::group(['prefix' => 'ai-insights', 'as' => 'ai.'], function () {
        Route::get('/', [AiInsightController::class, 'index'])->name('index');
        Route::post('report', [AiInsightController::class, 'report'])->name('report')->middleware('throttle:6,1');
        Route::post('ask', [AiInsightController::class, 'ask'])->name('ask')->middleware('throttle:15,1');
    });
    Route::get('top-search', [DashboardController::class, 'topSearch'])->name('top.search');
    Route::get('notification', [DashboardController::class, 'notification'])->name('notification');
    Route::get('dashboard-data', [DashboardController::class, 'data'])->name('dashboard.data');

    Route::group(['prefix' => 'property', 'as' => 'property.'], function () {
        Route::get('all-property', [PropertyController::class, 'allProperty'])->name('allProperty')->middleware('can:Manage Property');
        Route::get('all-unit', [PropertyController::class, 'allUnit'])->name('allUnit')->middleware('can:Manage Property');
        Route::get('own-property', [PropertyController::class, 'ownProperty'])->name('ownProperty')->middleware('can:Manage Property');
        Route::get('lease-property', [PropertyController::class, 'leaseProperty'])->name('leaseProperty')->middleware('can:Manage Property');
        Route::get('add', [PropertyController::class, 'add'])->name('add');
        Route::get('show/{id}', [PropertyController::class, 'show'])->name('show');
        Route::get('unit/{id}', [PropertyController::class, 'unitShow'])->name('unit.show');
        Route::get('edit/{id}', [PropertyController::class, 'edit'])->name('edit');
        Route::delete('destroy/{id}', [PropertyController::class, 'destroy'])->name('destroy');
        Route::get('delete/{id}', [PropertyController::class, 'destroy'])->name('delete');
        Route::post('property-information/store', [PropertyController::class, 'propertyInformationStore'])->name('property-information.store');
        Route::post('location/store', [PropertyController::class, 'locationStore'])->name('location.store');
        Route::post('unit/store', [PropertyController::class, 'unitStore'])->name('unit.store');
        Route::delete('unit/delete/{id}', [PropertyController::class, 'unitDelete'])->name('unit.delete');
        Route::post('rent-charge/store', [PropertyController::class, 'rentChargeStore'])->name('rentCharge.store');
        Route::get('image/doc', [PropertyController::class, 'getImageDoc'])->name('image.doc');
        Route::post('image/store/{id?}', [PropertyController::class, 'imageStore'])->name('image.store');
        Route::get('image/delete/{id}', [PropertyController::class, 'imageDelete'])->name('image.delete');
        Route::post('thumbnail-image/update/{id}', [PropertyController::class, 'thumbnailImageUpdate'])->name('thumbnailImage.update');

        Route::get('get-property-information', [PropertyController::class, 'getPropertyInformation'])->name('getPropertyInformation');
        Route::get('get-location', [PropertyController::class, 'getLocation'])->name('getLocation');
        Route::get('get-unit', [PropertyController::class, 'getUnitByPropertyId'])->name('getUnitByPropertyId');
        Route::get('get-unit-by-property-ids', [PropertyController::class, 'getUnitByPropertyIds'])->name('getUnitByPropertyIds');
        Route::get('get-rent-charge', [PropertyController::class, 'getRentCharge'])->name('getRentCharge');
        Route::get('get-property-units', [PropertyController::class, 'getPropertyUnits'])->name('getPropertyUnits');
        Route::get('get-property-with-units-by-id', [PropertyController::class, 'getPropertyWithUnitsById'])->name('getPropertyWithUnitsById');
        Route::get('own-property-search', [PropertyController::class, 'ownPropertySearch'])->name('own-property-search');
    });

    Route::group(['prefix' => 'tenant', 'as' => 'tenant.'], function () {
        Route::get('/', [TenantController::class, 'index'])->name('index')->middleware('can:Manage Tenant');
        Route::get('create', [TenantController::class, 'create'])->name('create');
        Route::get('edit/{id}', [TenantController::class, 'edit'])->name('edit');
        Route::post('store', [TenantController::class, 'store'])->name('store');
        Route::get('document/delete/{id}', [TenantController::class, 'documentDestroy'])->name('document.destroy');
        Route::get('details/{id}', [TenantController::class, 'details'])->name('details');
        Route::get('statement/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'statement'])->name('statement');
        Route::post('statement/email/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'emailStatement'])->name('statement.email');
        Route::post('close-history-store/{id}', [TenantController::class, 'closeHistoryStore'])->name('close.history.store');
        Route::post('delete', [TenantController::class, 'delete'])->name('delete');
    });

    Route::group(['prefix' => 'information', 'as' => 'information.'], function () {
        Route::get('/', [InformationController::class, 'index'])->name('index')->middleware('can:Manage Information');
        Route::post('store', [InformationController::class, 'store'])->name('store');
        Route::get('get-info', [InformationController::class, 'getInfo'])->name('get.info'); // ajax
        Route::get('delete/{id}', [InformationController::class, 'delete'])->name('delete');
    });

    Route::group(['prefix' => 'maintainer', 'as' => 'maintainer.', 'middleware' => 'can:Manage Maintains'], function () {
        Route::get('/', [MaintainerController::class, 'index'])->name('index');
        Route::post('store', [MaintainerController::class, 'store'])->name('store');
        Route::get('get-info', [MaintainerController::class, 'getInfo'])->name('get.info'); // ajax
        Route::post('delete/{id}', [MaintainerController::class, 'delete'])->name('delete');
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

    Route::group(['prefix' => 'notice-board', 'as' => 'noticeboard.'], function () {
        Route::get('/', [NoticeBoardController::class, 'index'])->name('index')->middleware('can:Manage Noticeboard');
        Route::post('store', [NoticeBoardController::class, 'store'])->name('store');
        Route::get('get-info', [NoticeBoardController::class, 'getInfo'])->name('get.info'); // ajax
        Route::get('delete/{id}', [NoticeBoardController::class, 'delete'])->name('delete');
    });

    Route::group(['prefix' => 'expense', 'as' => 'expense.'], function () {
        Route::get('/', [ExpenseController::class, 'index'])->name('index')->middleware('can:Manage Expenses');
        Route::get('details/{id}', [ExpenseController::class, 'details'])->name('details');
        Route::post('store', [ExpenseController::class, 'store'])->name('store');
        Route::post('update/{id}', [ExpenseController::class, 'update'])->name('update');
        Route::get('destroy/{id}', [ExpenseController::class, 'destroy'])->name('destroy');
        Route::post('new-expense-type', [ExpenseController::class, 'expenseTypeStore'])->name('expenseType.store');
    });

    Route::group(['prefix' => 'documents', 'as' => 'documents.'], function () {
        Route::get('/', [DocumentController::class, 'index'])->name('index')->middleware('can:Manage Documents');
        Route::get('status/{id}', [DocumentController::class, 'statusChange'])->name('status');
        Route::get('get-info', [DocumentController::class, 'getInfo'])->name('get.info'); // ajax
        Route::post('reject-reason', [DocumentController::class, 'rejectReasonStore'])->name('reject.reason.store');
        Route::get('delete/{id}', [DocumentController::class, 'delete'])->name('delete');
    });

    Route::group(['prefix' => 'leases', 'as' => 'leases.', 'middleware' => 'can:Manage Tenant'], function () {
        Route::get('/', [\App\Http\Controllers\Owner\LeaseController::class, 'index'])->name('index');
        Route::post('renew/{id}', [\App\Http\Controllers\Owner\LeaseController::class, 'renew'])->name('renew');
        Route::post('move-out/{id}', [\App\Http\Controllers\Owner\LeaseController::class, 'moveOut'])->name('move-out');
    });

    Route::group(['prefix' => 'lease-agreements', 'as' => 'lease-agreement.', 'middleware' => 'can:Manage Tenant'], function () {
        Route::get('/', [\App\Http\Controllers\Owner\LeaseAgreementController::class, 'index'])->name('index');
        Route::get('terms/{tenant}', [\App\Http\Controllers\Owner\LeaseAgreementController::class, 'terms'])->name('terms');
        Route::post('issue-all', [\App\Http\Controllers\Owner\LeaseAgreementController::class, 'issueAll'])->name('issue-all');
        Route::post('store/{tenant}', [\App\Http\Controllers\Owner\LeaseAgreementController::class, 'store'])->name('store');
        Route::post('withdraw/{id}', [\App\Http\Controllers\Owner\LeaseAgreementController::class, 'withdraw'])->name('withdraw');
        Route::get('print/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'lease'])->name('print');
        Route::post('email/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'emailLease'])->name('email');
    });

    Route::group(['prefix' => 'notices', 'as' => 'notices.', 'middleware' => 'can:Manage Tenant'], function () {
        Route::get('/', [\App\Http\Controllers\Owner\TenantNoticeController::class, 'index'])->name('index');
        Route::get('defaults/{tenant}', [\App\Http\Controllers\Owner\TenantNoticeController::class, 'defaults'])->name('defaults');
        Route::post('store/{tenant}', [\App\Http\Controllers\Owner\TenantNoticeController::class, 'store'])->name('store');
        Route::post('withdraw/{id}', [\App\Http\Controllers\Owner\TenantNoticeController::class, 'withdraw'])->name('withdraw');
        Route::get('print/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'notice'])->name('print');
        Route::post('email/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'emailNotice'])->name('email');
    });

    Route::group(['prefix' => 'rent-roll', 'as' => 'rent-roll.', 'middleware' => 'can:Manage Billing'], function () {
        Route::get('/', [\App\Http\Controllers\Owner\RentRollController::class, 'index'])->name('index');
        Route::get('cell', [\App\Http\Controllers\Owner\RentRollController::class, 'cell'])->name('cell');
        Route::post('save', [\App\Http\Controllers\Owner\RentRollController::class, 'save'])->name('save');
    });

    Route::group(['prefix' => 'arrears', 'as' => 'arrears.', 'middleware' => 'can:Manage Billing'], function () {
        Route::get('/', [\App\Http\Controllers\Owner\ArrearsController::class, 'index'])->name('index');
        Route::post('email/{tenantId}', [\App\Http\Controllers\Owner\ArrearsController::class, 'email'])->name('email');
        Route::post('weekly', [\App\Http\Controllers\Owner\ArrearsController::class, 'weekly'])->name('weekly');
    });

    Route::group(['prefix' => 'invoice', 'as' => 'invoice.'], function () {
        Route::get('/', [InvoiceController::class, 'index'])->name('index')->middleware('can:Manage Billing');
        Route::get('paid', [InvoiceController::class, 'paidInvoiceIndex'])->name('paid');
        Route::get('pending', [InvoiceController::class, 'pendingInvoiceIndex'])->name('pending');
        Route::get('bank-pending', [InvoiceController::class, 'bankPendingInvoice'])->name('bank.pending');
        Route::get('overdue', [InvoiceController::class, 'overDueInvoiceIndex'])->name('overdue');
        Route::get('details/{id}', [InvoiceController::class, 'details'])->name('details');
        Route::post('store', [InvoiceController::class, 'store'])->name('store');
        Route::put('update/{id}', [InvoiceController::class, 'update'])->name('update');
        Route::post('destroy/{id}', [InvoiceController::class, 'destroy'])->name('destroy');
        Route::get('types', [InvoiceController::class, 'types'])->name('types');
        Route::post('payment/status', [InvoiceController::class, 'paymentStatus'])->name('payment.status');
        Route::get('print/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'invoice'])->name('print');
        Route::get('receipt/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'receipt'])->name('receipt');
        Route::post('email/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'emailInvoice'])->name('email');
        Route::post('email-selected', [\App\Http\Controllers\BillingDocumentController::class, 'emailSelected'])->name('email.selected');
        Route::get('download/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'downloadInvoice'])->name('download');
        Route::get('download-selected', [\App\Http\Controllers\BillingDocumentController::class, 'downloadSelected'])->name('download.selected');
        Route::post('receipt/email/{id}', [\App\Http\Controllers\BillingDocumentController::class, 'emailReceipt'])->name('receipt.email');
        Route::post('pay/{id}', [InvoiceController::class, 'pay'])->name('pay');
        Route::get('rent-run/preview', [\App\Http\Controllers\Owner\RentRunController::class, 'preview'])->name('rent-run.preview')->middleware('can:Manage Billing');
        Route::post('rent-run', [\App\Http\Controllers\Owner\RentRunController::class, 'store'])->name('rent-run.store')->middleware('can:Manage Billing');
        Route::post('record-payment/{id}', [\App\Http\Controllers\Owner\InvoicePaymentController::class, 'record'])->name('payment.record')->middleware('can:Manage Billing');
        Route::post('decline-request/{id}', [\App\Http\Controllers\Owner\InvoicePaymentController::class, 'decline'])->name('payment.decline')->middleware('can:Manage Billing');
        Route::post('undo-payment/{id}', [\App\Http\Controllers\Owner\InvoicePaymentController::class, 'undo'])->name('payment.undo')->middleware('can:Manage Billing');
        Route::post('sendNotification', [InvoiceController::class, 'sendNotification'])->name('send.notification');
        Route::get('get-currency-by-gateway', [InvoiceController::class, 'getCurrencyByGateway'])->name('get.currency');
        // recurring
        Route::group(['prefix' => 'recurring-setting', 'as' => 'recurring-setting.'], function () {
            Route::get('/', [InvoiceRecurringController::class, 'index'])->name('index')->middleware('can:Manage Billing');
            Route::post('store', [InvoiceRecurringController::class, 'store'])->name('store');
            Route::get('details/{id}', [InvoiceRecurringController::class, 'details'])->name('details');
            Route::get('destroy/{id}', [InvoiceRecurringController::class, 'destroy'])->name('destroy');
        });
    });

    Route::group(['prefix' => 'location', 'as' => 'location.'], function () {
        Route::get('country-list', [LocationController::class, 'countryList'])->name('country.list');
        Route::get('state-list', [LocationController::class, 'stateList'])->name('state.list');
        Route::get('city-list', [LocationController::class, 'cityList'])->name('city.list');
    });

    Route::get('cache-clear', [SettingController::class, 'cache_clear'])->name('cache.clear');


    Route::group(['prefix' => 'reports', 'as' => 'reports.'], function () {
        Route::get('earning', [ReportController::class, 'earning'])->name('earning')->middleware('can:Manage Report');
        Route::get('loss-profit', [ReportController::class, 'lossProfitByMonth'])->name('loss-profit.by.month')->middleware('can:Manage Report');
        Route::get('loss-profit/print', [ReportController::class, 'lossProfitPrint'])->name('loss-profit.print')->middleware('can:Manage Report');
        Route::get('loss-profit/excel', [ReportController::class, 'lossProfitExcel'])->name('loss-profit.excel')->middleware('can:Manage Report');
        Route::get('expenses', [ReportController::class, 'expenses'])->name('expenses')->middleware('can:Manage Report');
        Route::get('lease', [ReportController::class, 'lease'])->name('lease')->middleware('can:Manage Report');
        Route::get('occupancy', [ReportController::class, 'occupancy'])->name('occupancy')->middleware('can:Manage Report');
        Route::get('maintenance', [ReportController::class, 'maintenance'])->name('maintenance')->middleware('can:Manage Report');
        Route::get('tenant', [ReportController::class, 'tenant'])->name('tenant')->middleware('can:Manage Report');
    });

    // Start:: Setting
    Route::group(['prefix' => 'setting', 'as' => 'setting.'], function () {
        Route::get('general-setting', [SettingController::class, 'generalSetting'])->name('general-setting');
        Route::post('general-settings-update', [SettingController::class, 'generalSettingUpdate'])->name('general-setting.update');
        Route::get('color-setting', [SettingController::class, 'colorSetting'])->name('color-setting');
        Route::get('tax-setting', [SettingController::class, 'taxSetting'])->name('tax-setting')->middleware('can:Manage Settings');
        Route::post('tax-setting-update', [SettingController::class, 'taxSettingUpdate'])->name('tax-update');
        Route::get('smtp-setting', [SettingController::class, 'smtpSetting'])->name('smtp.setting');
        Route::post('general-settings-env-update', [SettingController::class, 'generalSettingEnvUpdate'])->name('general-setting-env.update');

        //Start:: Currency Settings
        Route::group(['prefix' => 'currency', 'as' => 'currency.'], function () {
            Route::get('', [CurrencyController::class, 'index'])->name('index');
            Route::post('store', [CurrencyController::class, 'store'])->name('store');
            Route::put('update/{id}', [CurrencyController::class, 'update'])->name('update');
            Route::delete('destroy/{id}', [CurrencyController::class, 'delete'])->name('destroy');
        });
        //End:: Currency Settings

        Route::group(['prefix' => 'gateway', 'as' => 'gateway.'], function () {
            Route::get('/', [GatewayController::class, 'index'])->name('index')->middleware('can:Manage Settings');
            Route::post('store', [GatewayController::class, 'store'])->name('store');
            Route::get('get-info', [GatewayController::class, 'getInfo'])->name('get.info');
            Route::get('delete/{gateway}', [GatewayController::class, 'delete'])->name('delete');
            Route::get('sync', [GatewayController::class, 'sync'])->name('sync');
        });

        Route::group(['prefix' => 'document-config', 'as' => 'document-config.'], function () {
            Route::get('/', [KycConfigController::class, 'index'])->name('index')->middleware('can:Manage Settings');
            Route::post('store', [KycConfigController::class, 'store'])->name('store');
            Route::get('get-info', [KycConfigController::class, 'getInfo'])->name('get.info'); // ajax
            Route::delete('delete/{id}', [KycConfigController::class, 'delete'])->name('delete');
        });

        // Maintenance issue types are part of the one category list now
        Route::get('maintenance-issue', [MaintenanceIssueController::class, 'index'])->name('maintenance-issue.index');

        Route::group(['prefix' => 'ticket-topic', 'as' => 'ticket-topic.'], function () {
            Route::get('/', [TicketTopicController::class, 'index'])->name('index')->middleware('can:Manage Settings');
            Route::post('store', [TicketTopicController::class, 'store'])->name('store')->middleware('can:Manage Settings');
            Route::delete('destroy/{id}', [TicketTopicController::class, 'destroy'])->name('destroy')->middleware('can:Manage Settings');
        });

        Route::group(['prefix' => 'expense-type', 'as' => 'expense-type.'], function () {
            Route::get('/', [ExpenseTypeController::class, 'index'])->name('index')->middleware('can:Manage Settings');
            Route::post('store', [ExpenseTypeController::class, 'store'])->name('store');
            Route::delete('destroy/{id}', [ExpenseTypeController::class, 'destroy'])->name('destroy');
        });

        Route::group(['prefix' => 'invoice-type', 'as' => 'invoice-type.'], function () {
            Route::get('/', [InvoiceTypeController::class, 'index'])->name('index')->middleware('can:Manage Settings');
            Route::post('store', [InvoiceTypeController::class, 'store'])->name('store');
            Route::delete('destroy/{id}', [InvoiceTypeController::class, 'destroy'])->name('destroy');
        });
    });
    // setting end

    // Tenancy setting
    Route::group(['prefix' => 'domain', 'as' => 'domain.'], function () {
        Route::get('/', [DomainController::class, 'index'])->name('index')->middleware('can:Manage Domain Config');
        Route::post('store', [DomainController::class, 'store'])->name('store');
        Route::get('info', [DomainController::class, 'info'])->name('info');
    });

    Route::group(['prefix' => 'role-permission', 'as' => 'role-permission.'], function () {
        Route::get('roles', [RolePermissionController::class, 'getRoleData'])->name('role-list')->middleware('can:Manage Team');
        Route::get('get-info', [RolePermissionController::class, 'getInfo'])->name('get-info');
        Route::post('store', [RolePermissionController::class, 'store'])->name('store');
        Route::get('delete/{id}', [RolePermissionController::class, 'delete'])->name('delete');
        Route::get('permission/{id}', [RolePermissionController::class, 'permission'])->name('permission');
        Route::post('permission-update', [RolePermissionController::class, 'permissionUpdate'])->name('permission-update');
    });

    Route::group(['prefix' => 'team-member', 'as' => 'team-member.'], function () {
        Route::get('/', [TeamMemberController::class, 'index'])->name('index')->middleware('can:Manage Team');
        Route::get('edit/{id}', [TeamMemberController::class, 'edit'])->name('edit');
        Route::post('store', [TeamMemberController::class, 'store'])->name('store');
        Route::get('delete/{id}', [TeamMemberController::class, 'delete'])->name('delete');
    });
    // Chat route start
    Route::group(['prefix' => 'chats', 'as' => 'chats.'], function () {
        Route::get('/', [MessageController::class, 'index'])->name('index');
        Route::get('single-user-chat', [MessageController::class, 'thread'])->name('single_user_chat');
        Route::get('poll', [MessageController::class, 'poll'])->name('poll');
        Route::get('file/{id}', [MessageController::class, 'attachment'])->whereNumber('id')->name('file');
        Route::post('send-message', [MessageController::class, 'send'])->name('send_message');
    });

});
