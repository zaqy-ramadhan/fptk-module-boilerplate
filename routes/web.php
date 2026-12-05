<?php

use App\Http\Controllers\modules\FptkController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:admin,manager,user'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/fptks', [FptkController::class, 'index'])->name('fptks.index');
    Route::get('/fptks/create', [FptkController::class, 'create'])->name('fptks.create');
    Route::post('/fptks', [FptkController::class, 'store'])->name('fptks.store');
    Route::get('/fptks/api/workflow-approvers', [FptkController::class, 'getWorkflowApproversApi'])->name('fptks.api.workflow-approvers');
    Route::get('/fptks/api/employee-info/{id}', [FptkController::class, 'getEmployeeInfo'])->name('fptks.api.employee-info');
    Route::get('/fptks/{fptk}', [FptkController::class, 'show'])->name('fptks.show');
    Route::get('/fptks/{fptk}/edit', [FptkController::class, 'edit'])->name('fptks.edit');
    Route::put('/fptks/{fptk}', [FptkController::class, 'update'])->name('fptks.update');
    Route::delete('/fptks/{fptk}', [FptkController::class, 'destroy'])->name('fptks.destroy');
    Route::post('/fptks/{fptk}/approve', [FptkController::class, 'approve'])->name('fptks.approve');
    Route::post('/fptks/{fptk}/reject', [FptkController::class, 'reject'])->name('fptks.reject');
    Route::get('/fptks/{fptk}/approval-logs', [FptkController::class, 'getApprovalLogs'])->name('fptks.approval-logs');
    Route::get('/fptks/{fptk}/print', [FptkController::class, 'print'])->name('fptks.print');
});
