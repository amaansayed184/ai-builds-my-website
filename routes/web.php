<?php

use App\Http\Controllers\ReadSourcesController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SourceController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [SiteController::class, 'index'])->name('dashboard');

    Route::get('sites/create', [SiteController::class, 'create'])->name('sites.create');
    Route::post('sites', [SiteController::class, 'store'])->name('sites.store');
    Route::get('sites/{site}', [SiteController::class, 'show'])->name('sites.show');
    Route::post('sites/{site}/read', ReadSourcesController::class)->name('sites.read');

    Route::get('sites/{site}/sources/{source}/file', SourceController::class)
        ->scopeBindings()
        ->name('sources.file');
});

require __DIR__.'/settings.php';
