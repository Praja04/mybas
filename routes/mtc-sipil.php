<?php

use App\Http\Controllers\MtcSipil\MtcSipilController;
use Illuminate\Support\Facades\Route;

Route::prefix('mtc-sipil')
    ->name('mtc.sipil.')
    ->middleware(['auth', 'access_log', 'rules:mtc_sipil_menu'])
    ->group(function () {
        Route::get('/', [MtcSipilController::class, 'index'])->name('index');

        Route::middleware(['rules:mtc_sipil_form'])->group(function () {
            Route::get('/form', [MtcSipilController::class, 'formIndex'])->name('form.index');
            Route::get('/config', [MtcSipilController::class, 'getConfig'])->name('config');
            Route::post('/store', [MtcSipilController::class, 'store'])->name('store');
        });

        Route::middleware(['rules:mtc_sipil_agenda'])->group(function () {
            Route::get('/agenda', [MtcSipilController::class, 'agendaIndex'])->name('agenda.index');
            Route::get('/agenda/data', [MtcSipilController::class, 'agendaData'])->name('agenda.data');
        });

        Route::middleware(['rules:mtc_sipil_data'])->group(function () {
            Route::get('/data', [MtcSipilController::class, 'dataIndex'])->name('data.index');
            Route::get('/data/list', [MtcSipilController::class, 'getData'])->name('data.list');
            Route::get('/download/{id}', [MtcSipilController::class, 'downloadPdf'])->name('download');
        });

        Route::middleware(['rules:mtc_sipil_data-plus'])->group(function () {
            Route::post('/update/{id}', [MtcSipilController::class, 'update'])->name('update');
            Route::delete('/delete/{id}', [MtcSipilController::class, 'destroy'])->name('delete');
        });

        Route::get('/detail/{id}', [MtcSipilController::class, 'detail'])->name('detail');
        Route::get('/tracking/{id}', [MtcSipilController::class, 'tracking'])->name('tracking');

        Route::prefix('approval')
            ->name('approval.')
            ->middleware(['rules:mtc_sipil_approval'])
            ->group(function () {
                Route::get('/', [MtcSipilController::class, 'approvalIndex'])->name('index');
                Route::get('/list', [MtcSipilController::class, 'approvalData'])->name('list');
                Route::get('/detail/{id}', [MtcSipilController::class, 'detail'])->name('detail');
                Route::post('/approve/{id}', [MtcSipilController::class, 'approve'])->name('approve');
                Route::post('/reject/{id}', [MtcSipilController::class, 'reject'])->name('reject');
                Route::post('/mass-approve', [MtcSipilController::class, 'massApprove'])->name('mass-approve');
                Route::post('/mass-reject', [MtcSipilController::class, 'massReject'])->name('mass-reject');
            });
    });
