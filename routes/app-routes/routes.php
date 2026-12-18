<?php

use App\Http\Controllers\Administration\Admin\AdminController;
use App\Http\Controllers\Administration\Admin\DashboardController;
use App\Http\Controllers\Administration\Client\ClientController;
use App\Http\Controllers\Administration\Client\ImportClientController;
use App\Http\Controllers\Administration\Diagnostique\DiagnostiqueController;
use App\Http\Controllers\Administration\Import\CSVImportController;
use App\Http\Controllers\Administration\PDF\GenerateReportController;
use App\Http\Controllers\Administration\Profil\ProfilController;
use App\Http\Controllers\Administration\Reparation\ReparationController;
use App\Http\Controllers\Administration\Ticket\TicketController;
use App\Http\Controllers\Administration\Ticket\TicketPlanningController;
use App\Http\Controllers\Administration\Warranty\WarrantyController;
use App\Http\Controllers\Rapport\RapportController;
use Illuminate\Support\Facades\Route;

Route::get('/admin', [DashboardController::class, 'index'])->name('home');
Route::get('/admin/tickets-livrable', [DashboardController::class, 'ticketLivrable'])->name('tickets.livrable');
Route::post('/admin/tickets-livrable', [DashboardController::class, 'confirmLivrable'])->can('ticket.delivery.confirm')->name('tickets.livrablePost');
Route::post('/admin/tickets-livrable-admin', [DashboardController::class, 'confirmLivrableAdmin'])->can('ticket.delivery.admin_confirm')->name('tickets.livrablePostAdmin');
Route::get('/admin/tickets-invoiceable', [DashboardController::class, 'invoiceable2'])->name('tickets.invoiceable');

Route::group(['prefix' => 'auth'], function () {
    Route::group(['prefix' => 'admins'], function () {
        Route::get('/', [AdminController::class, 'index'])->can('admin.browse')->name('admins');
        Route::get('/create', [AdminController::class, 'create'])->can('admin.create')->name('admins.create');
        Route::post('/create', [AdminController::class, 'store'])->can('admin.create')->name('admins.createPost');
        Route::delete('/delete', [AdminController::class, 'delete'])->middleware('role:SuperAdmin')->name('admins.delete');

        Route::get('/edit/{admin}', [AdminController::class, 'edit'])->can('admin.edit')->name('admins.edit');
        Route::post('/edit/{admin}', [AdminController::class, 'update'])->can('admin.edit')->name('admins.update');

        Route::get('/edit/permissions/{admin}', [AdminController::class, 'permissions'])->can('admin.permissions.manage')->name('admins.permissions');
        Route::put('/edit/permissions/{admin}', [AdminController::class, 'syncPermission'])->can('admin.permissions.manage')->name('admins.syncPermissions');
    });
});

Route::group(['prefix' => 'tickets'], function () {
    Route::get('/', [TicketController::class, 'index'])->can('ticket.browse')->name('tickets.list');
    Route::get('/planning', [TicketPlanningController::class, 'index'])->can('ticket.planning.browse')->name('tickets.planning');
    Route::post('/planning/capacity', [TicketPlanningController::class, 'updateCapacity'])->can('ticket.planning.capacity')->name('tickets.planning.capacity');
    Route::get('/create', [TicketController::class, 'create'])->can('ticket.create')->name('tickets.create');
    Route::post('/create', [TicketController::class, 'store'])->can('ticket.create')->name('tickets.createPost');
    Route::delete('/delete', [TicketController::class, 'delete'])->can('ticket.delete')->name('tickets.delete');

    Route::group(['prefix' => 'overview'], function () {
        Route::get('/ticket/{ticket}', [TicketController::class, 'show'])->can('ticket.browse')->name('tickets.single');

        Route::get('/ticket/edit/{ticket}', [TicketController::class, 'edit'])->can('ticket.edit')->name('tickets.edit');
        Route::put('/ticket/edit/{ticket}', [TicketController::class, 'update'])->can('ticket.edit')->name('tickets.update');

        Route::post('/ticket/edit/{ticket}', [TicketController::class, 'attachements'])->name('tickets.attachements');
        Route::post('/ticket/download-files', [TicketController::class, 'downloadFiles'])->name('tickets.downloadFiles');

        // Super Admin ticket reassignment
        Route::post('/ticket/reassign/{ticket}', [TicketController::class, 'reassign'])->name('tickets.reassign');

        // Forced close (SuperAdmin or ticket.close permission)
        Route::post('/ticket/{ticket}/close', [TicketController::class, 'close'])->can('ticket.close')->name('tickets.close');
    });

    Route::group(['prefix' => 'diagnose'], function () {
        Route::get('/{ticket}', [DiagnostiqueController::class, 'diagnose'])->name('tickets.diagnose');
        Route::post('/{ticket}', [DiagnostiqueController::class, 'storeDiagnose'])->name('tickets.diagnose.store');

        Route::post('/send-confirm/{ticket}', [DiagnostiqueController::class, 'sendConfirm'])->name('tickets.diagnose.send-confirm');
    });

    Route::group(['prefix' => 'media'], function () {
        Route::get('/{ticket}', [TicketController::class, 'media'])->name('tickets.media');
        Route::delete('/{ticket}', [TicketController::class, 'deleteMedia'])->name('tickets.media.delete');
    });

    Route::group(['prefix' => 'historiques'], function () {
        Route::get('/{ticket}', [TicketController::class, 'historical'])->name('tickets.historical');
    });

    Route::group(['prefix' => 'old'], function () {
        Route::get('/', [TicketController::class, 'oldTow'])->name('tickets.list.old');
    });

    Route::group(['prefix' => 'PDF_/ticket'], function () {
        Route::get('/{ticket}', [GenerateReportController::class, 'ticketReport'])->name('tickets.report.generate');
    });

    Route::post('/', [TicketController::class, 'ticketSettings'])->name('tickets.settings');
});

Route::group(['prefix' => 'diagnostic'], function () {
    Route::get('/', [DiagnostiqueController::class, 'index'])->name('diagnostic.index');
});

Route::group(['prefix' => 'reparations'], function () {
    Route::group(['prefix' => 'overview'], function () {
        Route::get('/ticket/{ticket}', [ReparationController::class, 'single'])->name('reparations.single');
        Route::post('/ticket/{ticket}', [ReparationController::class, 'store'])->name('reparations.store');
    });
});

Route::group(['prefix' => 'rapports'], function () {
    Route::get('/', [RapportController::class, 'index'])->can('report.browse')->name('rapports.index');

    Route::get('/editions/', [RapportController::class, 'editions'])->can('report.edit')->name('rapports.editions.index');
    Route::get('/edit/{ticket}', [RapportController::class, 'edit'])->can('report.edit')->name('rapports.editions.edit');
    Route::put('/edit/{ticket}', [RapportController::class, 'update'])->can('report.edit')->name('rapports.editions.update');

    Route::group(['prefix' => 'PDF_'], function () {
        Route::get('/{ticket}', [RapportController::class, 'generateRepport'])->can('report.browse')->name('rapports.report.generate');
    });
});

Route::group(['prefix' => 'clients'], function () {
    Route::get('/', [ClientController::class, 'index'])->can('client.browse')->name('clients.index');
    Route::get('/export/{format}', [ClientController::class, 'export'])->can('client.browse')->whereIn('format', ['xlsx', 'pdf'])->name('clients.export');
    Route::get('/create', [ClientController::class, 'create'])->can('client.create')->name('clients.create');
    Route::post('/create', [ClientController::class, 'store'])->can('client.create')->name('clients.createPost');
    Route::delete('/delete', [ClientController::class, 'delete'])->can('client.delete')->name('clients.delete');

    Route::get('/edit/{client}', [ClientController::class, 'edit'])->can('client.edit')->name('client.edit');
    Route::post('/edit/{client}', [ClientController::class, 'update'])->can('client.edit')->name('client.update');

    Route::post('/edit/{client}/emails', [ClientController::class, 'addEmails'])->can('client.edit')->name('client.add.emails');

    Route::post('/edit/{client}/phones', [ClientController::class, 'addPhones'])->can('client.edit')->name('client.add.phones');

    Route::delete('edit/delete-phone', [ClientController::class, 'deletePhone'])->can('client.delete')->name('client.delete.phone');
    Route::delete('edit/delete-email', [ClientController::class, 'deleteEmail'])->can('client.delete')->name('client.delete.email');

    Route::group(['prefix' => 'overview'], function () {
        Route::get('/client/{client}', [ClientController::class, 'show'])->can('client.browse')->name('clients.show');
    });

    Route::post('/import', [ImportClientController::class, 'import'])->name('clients.import');
});

Route::group(['prefix' => 'files-importers', 'middleware' => 'can:imports.csv.browse'], function () {
    Route::get('/csv', [CSVImportController::class, 'index'])->name('files.importers.csv');
    Route::post('/csv', [CSVImportController::class, 'store'])->name('files.importers.csv.store');
    Route::get('/csv/batches/{batch}', [CSVImportController::class, 'progress'])->name('files.importers.csv.progress');
});

Route::group(['prefix' => 'profile'], function () {
    Route::get('/', [ProfilController::class, 'index'])->name('profile.index');

    Route::get('/settings', [ProfilController::class, 'settings'])->name('profile.settings');
    Route::post('/settings', [ProfilController::class, 'update'])->name('profile.settings.update');

    Route::post('/settings/company', [ProfilController::class, 'updateCompany'])->can('companies.edit')->name('profile.settings.update.company');
});

Route::group(['prefix' => 'warranties'], function () {
    Route::get('/', [WarrantyController::class, 'index'])->can('warranty.browse')->name('warranty.index');
    Route::get('/export/{format}', [WarrantyController::class, 'export'])->whereIn('format', ['xlsx', 'pdf'])->can('warranty.browse')->name('warranty.export');

    Route::get('/create', [WarrantyController::class, 'create'])->can('warranty.create')->name('warranty.create');
    Route::post('/create', [WarrantyController::class, 'store'])->can('warranty.create')->name('warranty.store');

    Route::get('/{warranty}/edit', [WarrantyController::class, 'edit'])->can('warranty.edit')->name('warranty.edit');
    Route::put('/{warranty}', [WarrantyController::class, 'update'])->can('warranty.edit')->name('warranty.update');
    Route::delete('/{warranty}', [WarrantyController::class, 'destroy'])->can('warranty.delete')->name('warranty.destroy');
});
