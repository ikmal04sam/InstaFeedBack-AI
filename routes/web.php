<?php

use App\Http\Controllers\AdministrationController;
use App\Http\Controllers\EssayController;
use App\Http\Controllers\PracticeController;
use App\Http\Controllers\TutorController;
use App\Http\Controllers\UatController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('homePage');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('uat', [UatController::class, 'index'])->name('uat.index');
    Route::post('uat', [UatController::class, 'save'])->middleware('throttle:12,1,uat')->name('uat.save');
    Route::delete('uat', [UatController::class, 'withdraw'])->name('uat.withdraw');
    Route::delete('uat/earlier', [UatController::class, 'withdrawEarlier'])->name('uat.earlier.withdraw');
    Route::middleware('can:view-administration')->group(function () {
        Route::get('admin/uat', [UatController::class, 'results'])->name('admin.uat');
        Route::get('admin/uat/export', [UatController::class, 'export'])->name('admin.uat.export');
        Route::get('admin', [AdministrationController::class, 'index'])->name('admin.index');
        Route::get('admin/brief/{format}', [AdministrationController::class, 'brief'])->whereIn('format', ['html', 'csv', 'json'])->name('admin.brief');
        Route::get('admin/comparison/{format}', [AdministrationController::class, 'comparison'])->whereIn('format', ['html', 'csv', 'json'])->name('admin.comparison');
        Route::get('admin/ellipse/{format}', [AdministrationController::class, 'ellipse'])->whereIn('format', ['html', 'csv', 'json'])->name('admin.ellipse');
        Route::get('admin/export', [AdministrationController::class, 'export'])->name('admin.export');
    });
    Route::post('practice', [PracticeController::class, 'answer'])->middleware('throttle:40,1')->name('practice.answer');
    Route::patch('practice/goal', [PracticeController::class, 'goal'])->name('practice.goal');
    Route::get('dashboard', [EssayController::class, 'index'])->name('dashboard');
    Route::post('essays/{essay}/tutor', [TutorController::class, 'ask'])->whereNumber('essay')->middleware('throttle:10,1')->name('tutor.ask');
    Route::delete('essays/{essay}/tutor', [TutorController::class, 'clear'])->whereNumber('essay')->name('tutor.clear');
    Route::patch('essays/{essay}', [EssayController::class, 'update'])->whereNumber('essay')->name('essays.update');
    Route::delete('essays/{essay}', [EssayController::class, 'destroy'])->whereNumber('essay')->name('essays.destroy');
    Route::post('reviews/{id}/retry', [EssayController::class, 'retry'])->whereNumber('id')->middleware('throttle:assessments')->name('reviews.retry');
    Route::delete('reviews/{id}', [EssayController::class, 'cancel'])->whereNumber('id')->name('reviews.cancel');
    Route::post('essays', [EssayController::class, 'store'])->middleware('throttle:assessments')->name('essays.store');
    Route::get('essays/status/{token}', [EssayController::class, 'status'])->whereUuid('token')->name('essays.status');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
