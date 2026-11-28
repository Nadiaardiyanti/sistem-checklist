<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\InspectionController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\ExecutiveController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\ChecklistProposalController;
use App\Http\Controllers\ChecklistAdditionController;
use App\Http\Controllers\CompanyController;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {

    // =========================
    // PROFILE
    // =========================

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');


    // =========================
    // INSPEKSI GERAI
    // =========================

    // Daftar inspeksi
    Route::get('/inspections', [InspectionController::class, 'index'])
        ->name('inspections.index');

    // Rekap bulanan: mitra yang sudah / belum diinspeksi
    Route::get('/inspections/monthly', [InspectionController::class, 'monthly'])
        ->name('inspections.monthly');

    Route::get('/inspections/yearly', [InspectionController::class, 'yearly'])
        ->name('inspections.yearly');

    // Form inspeksi baru
    Route::get('/inspections/create', [InspectionController::class, 'create'])
        ->name('inspections.create');

    // Simpan inspeksi baru
    Route::post('/inspections', [InspectionController::class, 'store'])
        ->name('inspections.store');

    // Simpan checklist inspeksi
    Route::put('/inspections/{inspection}/checklist', [InspectionController::class, 'saveChecklist'])
        ->middleware('can:update,inspection')
        ->name('inspections.checklist.save');

    // Usulan tambahan checklist (kriteria / bagian baru) -> menunggu persetujuan Admin
    Route::post('/inspections/{inspection}/checklist-proposals', [ChecklistProposalController::class, 'store'])
        ->middleware(['can:update,inspection', 'throttle:20,1'])
        ->name('inspections.checklist-proposals.store');

    // Form edit identitas inspeksi
    Route::get('/inspections/{inspection}/edit', [InspectionController::class, 'edit'])
        ->middleware('can:update,inspection')
        ->name('inspections.edit');

    // Update identitas inspeksi
    Route::put('/inspections/{inspection}', [InspectionController::class, 'update'])
        ->middleware('can:update,inspection')
        ->name('inspections.update');

    // Simpan temuan inspeksi
    Route::post('/inspections/{inspection}/findings', [InspectionController::class, 'storeFinding'])
        ->middleware('can:update,inspection')
        ->name('inspections.findings.store');

    // Simpan foto inspeksi
    Route::post('/inspections/{inspection}/photos', [InspectionController::class, 'storePhoto'])
        ->middleware(['can:update,inspection', 'throttle:30,1'])
        ->name('inspections.photos.store');

    // Simpan tanda tangan digital Pihak Pertama / Pihak Kedua
    Route::post('/inspections/{inspection}/signatures', [InspectionController::class, 'saveSignature'])
        ->middleware(['can:update,inspection', 'throttle:30,1'])
        ->name('inspections.signatures.save');

    // Detail inspeksi (letakkan setelah route spesifik)
    Route::get('/inspections/{inspection}', [InspectionController::class, 'show'])
        ->name('inspections.show');

    Route::get('/inspections/{inspection}/pdf', [InspectionController::class, 'downloadPdf'])
        ->name('inspections.pdf');


    // =========================
    // LOG AKTIVITAS
    // =========================
    
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])
        ->name('activity-logs.index');



    // =========================
    // SIE - ANALISIS EKSEKUTIF
    // =========================

    // KPI + grafik + drill-down (Terminal -> Brand -> Inspeksi)
    Route::get('/executive', [ExecutiveController::class, 'index'])
        ->name('executive.index');

    // What-if analysis
    Route::get('/executive/what-if', [ExecutiveController::class, 'whatIf'])
        ->name('executive.whatif');

    // Laporan CSV / PDF dari data hasil ETL
    Route::get('/executive/export/csv', [ExecutiveController::class, 'exportCsv'])
        ->middleware('throttle:20,1')
        ->name('executive.export.csv');

    Route::get('/executive/export/pdf', [ExecutiveController::class, 'exportPdf'])
        ->middleware('throttle:20,1')
        ->name('executive.export.pdf');

    // Jalankan ETL manual (admin)
    Route::post('/executive/etl', [ExecutiveController::class, 'runEtl'])
        ->middleware(['role:admin', 'throttle:6,1'])
        ->name('executive.etl');


    // =========================
    // MASTER MITRA
    // =========================

    // Semua pengguna login boleh melihat daftar dan riwayat mitra.
    Route::get('/partners', [PartnerController::class, 'index'])->name('partners.index');

    // Hanya Admin yang boleh mengelola mitra.
    Route::middleware('role:admin')->group(function () {
        Route::get('/partners/import', [PartnerController::class, 'importForm'])->name('partners.import');
        Route::get('/partners/import/template', [PartnerController::class, 'importTemplate'])->name('partners.import.template');
        Route::post('/partners/import', [PartnerController::class, 'import'])
            ->middleware('throttle:10,1')
            ->name('partners.import.store');
        Route::get('/partners/create', [PartnerController::class, 'create'])->name('partners.create');
        Route::post('/partners', [PartnerController::class, 'store'])->name('partners.store');
        Route::get('/partners/{partner}/edit', [PartnerController::class, 'edit'])->name('partners.edit');
        Route::put('/partners/{partner}', [PartnerController::class, 'update'])->name('partners.update');
        Route::patch('/partners/{partner}/archive', [PartnerController::class, 'archive'])->name('partners.archive');
        Route::patch('/partners/{partner}/restore', [PartnerController::class, 'restore'])->name('partners.restore');
        Route::delete('/partners/{partner}', [PartnerController::class, 'destroy'])->name('partners.destroy');
        Route::patch('/companies/{company}', [CompanyController::class, 'update'])->name('companies.update');

        // Hapus kriteria tambahan (bukan kriteria standar).
        Route::delete('/inspections/{inspection}/checklist-items/{item}', [ChecklistAdditionController::class, 'destroyFromInspection'])
            ->name('inspections.checklist-items.destroy');
        Route::delete('/inspections/{inspection}/checklist-sections/{section}', [ChecklistAdditionController::class, 'destroySectionFromInspection'])
            ->where('section', '[A-Za-z0-9]+')
            ->name('inspections.checklist-sections.destroy');
        Route::post('/checklist-template-removals/{removal}/restore', [ChecklistAdditionController::class, 'restore'])
            ->name('checklist-template-removals.restore');
        Route::delete('/checklist-template-items/{item}', [ChecklistAdditionController::class, 'destroyTemplateItem'])
            ->name('checklist-template-items.destroy');
    });

    Route::get('/partners/{partner}', [PartnerController::class, 'show'])->name('partners.show');
    Route::get('/companies/{company}', [CompanyController::class, 'show'])->name('companies.show');


    // =========================
    // PERSETUJUAN CHECKLIST
    // =========================

    // Inspector melihat usulannya sendiri; Admin melihat semua.
    Route::get('/checklist-proposals', [ChecklistProposalController::class, 'index'])
        ->name('checklist-proposals.index');

    Route::middleware('role:admin')->group(function () {
        Route::post('/checklist-proposals/{proposal}/approve', [ChecklistProposalController::class, 'approve'])
            ->name('checklist-proposals.approve');

        Route::post('/checklist-proposals/{proposal}/reject', [ChecklistProposalController::class, 'reject'])
            ->name('checklist-proposals.reject');
    });


    // =========================
    // KSI - KEAMANAN SISTEM
    // =========================

    // Audit keamanan & manajemen peran (admin)
    Route::middleware('role:admin')->group(function () {
        Route::get('/security/audit', [SecurityController::class, 'audit'])
            ->name('security.audit');

        Route::post('/security/users', [SecurityController::class, 'storeUser'])
            ->middleware('throttle:20,1')
            ->name('security.users.store');

        Route::patch('/security/users/{user}/role', [SecurityController::class, 'updateRole'])
            ->name('security.users.role');
    });

});

require __DIR__.'/auth.php';