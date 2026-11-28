<?php

use App\Http\Controllers\FactController;
use App\Http\Controllers\FactReviewController;
use App\Http\Controllers\GenerateSiteController;
use App\Http\Controllers\ReadSourcesController;
use App\Http\Controllers\RegenerateSectionController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SourceController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// No email-verification gate: the app must be usable straight after sign-up.
Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [SiteController::class, 'index'])->name('dashboard');

    Route::get('sites/create', [SiteController::class, 'create'])->name('sites.create');
    Route::post('sites', [SiteController::class, 'store'])->name('sites.store');
    Route::get('sites/{site}', [SiteController::class, 'show'])->name('sites.show');
    Route::post('sites/{site}/read', ReadSourcesController::class)->name('sites.read');
    Route::post('sites/{site}/generate', GenerateSiteController::class)->name('sites.generate');

    Route::get('sites/{site}/sections/{section}', [SectionController::class, 'edit'])
        ->scopeBindings()
        ->name('sections.edit');
    Route::patch('sites/{site}/sections/{section}', [SectionController::class, 'update'])
        ->scopeBindings()
        ->name('sections.update');
    Route::post('sites/{site}/sections/{section}/regenerate', RegenerateSectionController::class)
        ->scopeBindings()
        ->name('sections.regenerate');

    Route::get('sites/{site}/review', [FactReviewController::class, 'index'])->name('sites.review');
    Route::post('sites/{site}/review/complete', [FactReviewController::class, 'complete'])
        ->name('sites.review.complete');
    Route::post('sites/{site}/facts/confirm-all', [FactController::class, 'confirmAll'])
        ->name('sites.facts.confirm-all');
    Route::post('sites/{site}/facts', [FactController::class, 'store'])->name('sites.facts.store');
    Route::patch('sites/{site}/facts/{fact}', [FactController::class, 'update'])
        ->scopeBindings()
        ->name('sites.facts.update');

    Route::get('sites/{site}/sources/{source}/file', SourceController::class)
        ->scopeBindings()
        ->name('sources.file');
});

require __DIR__.'/settings.php';
