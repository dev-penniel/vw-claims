<?php

use App\Http\Controllers\ClaimDocumentController;
use App\Http\Controllers\ClaimExportController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::get('dashboard', function () {
    return redirect()->route(auth()->user()->dashboardRoute());
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('claims/{claim}/documents/{document}', [ClaimDocumentController::class, 'show'])->name('claims.documents.show');
    Route::get('claims/{claim}/record', [ClaimExportController::class, 'record'])->name('claims.record');
});

Route::middleware(['auth', 'verified', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::livewire('dashboard', 'pages::admin.dashboard')->name('dashboard');
    Route::livewire('claims', 'pages::admin.claims.index')->name('claims.index');
    Route::get('claims/export', [ClaimExportController::class, 'adminClaims'])->name('claims.export');
    Route::livewire('claims/{claim}', 'pages::admin.claims.show')->name('claims.show');
    Route::livewire('dealerships', 'pages::admin.dealerships.index')->name('dealerships.index');
    Route::livewire('dealerships/{dealership}', 'pages::admin.dealerships.show')->name('dealerships.show');
    Route::livewire('activity-categories', 'pages::admin.categories.index')->name('categories.index');
    Route::livewire('settings', 'pages::admin.settings')->name('settings');
    Route::livewire('reports', 'pages::admin.reports')->name('reports');
    Route::get('reports/export', [ClaimExportController::class, 'report'])->name('reports.export');
});

Route::middleware(['auth', 'verified', 'dealership'])->prefix('portal')->name('portal.')->group(function () {
    Route::livewire('dashboard', 'pages::portal.dashboard')->name('dashboard');
    Route::livewire('claims', 'pages::portal.claims.index')->name('claims.index');
    Route::livewire('claims/create', 'pages::portal.claims.create')->name('claims.create');
    Route::get('claims/export', [ClaimExportController::class, 'dealerClaims'])->name('claims.export');
    Route::livewire('claims/{claim}', 'pages::portal.claims.show')->name('claims.show');
});

require __DIR__.'/settings.php';
