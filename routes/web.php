<?php

use App\Http\Controllers\EssayController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('homePage');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [EssayController::class, 'index'])->name('dashboard');
    Route::patch('essays/{essay}', [EssayController::class, 'update'])->whereNumber('essay')->name('essays.update');
    Route::delete('essays/{essay}', [EssayController::class, 'destroy'])->whereNumber('essay')->name('essays.destroy');
    Route::post('reviews/{id}/retry', [EssayController::class, 'retry'])->whereNumber('id')->name('reviews.retry');
    Route::delete('reviews/{id}', [EssayController::class, 'cancel'])->whereNumber('id')->name('reviews.cancel');
    Route::post('essays', [EssayController::class, 'store'])->name('essays.store');
    Route::get('essays/status/{token}', [EssayController::class, 'status'])->whereUuid('token')->name('essays.status');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
