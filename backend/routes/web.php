<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('/about', [SiteController::class, 'about'])->name('about');
Route::get('/contact', [SiteController::class, 'contact'])->name('contact');
Route::post('/contact', [SiteController::class, 'sendContact'])->middleware('throttle:5,1')->name('contact.send');
Route::get('/download', [SiteController::class, 'download'])->name('download');
Route::get('/download/{abi}', [SiteController::class, 'downloadFile'])->where('abi', 'arm64|v7a')->name('download.file');
Route::get('/setup', [SiteController::class, 'setup'])->name('setup');
Route::get('/setup/qr.svg', [SiteController::class, 'qr'])->name('setup.qr');

// Short-lived signed links for private files (documents and review evidence).
Route::middleware('signed')->group(function () {
    Route::get('files/documents/{document}', [DocumentController::class, 'document'])->name('files.document');
    Route::get('files/evidence/{evidence}', [DocumentController::class, 'evidence'])->name('files.evidence');
    Route::get('files/export/{user}', [ReportController::class, 'exportSigned'])->name('files.export');
});

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('login', [AdminController::class, 'loginForm'])->name('login');
    Route::post('login', [AdminController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('staff')->group(function () {
        Route::post('logout', [AdminController::class, 'logout'])->name('logout');
        Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');

        Route::get('reviews', [AdminController::class, 'reviews'])->name('reviews');
        Route::get('reviews/{review}', [AdminController::class, 'review'])->name('reviews.show');
        Route::post('reviews/{review}/decide', [AdminController::class, 'decide'])->name('reviews.decide');

        Route::get('documents', [AdminController::class, 'documents'])->name('documents');
        Route::get('documents/{businessDocument}/view', [AdminController::class, 'viewDocument'])->name('documents.view');
        Route::post('documents/{businessDocument}/verify', [AdminController::class, 'verifyDocument'])->name('documents.verify');
        Route::get('evidence/{evidence}/view', [AdminController::class, 'viewEvidence'])->name('evidence.view');

        Route::get('businesses', [AdminController::class, 'businesses'])->name('businesses');
        Route::get('businesses/{business}', [AdminController::class, 'business'])->name('businesses.show');
        Route::post('businesses/{business}', [AdminController::class, 'updateBusiness'])->name('businesses.update');

        Route::get('disputes', [AdminController::class, 'disputes'])->name('disputes');
        Route::post('disputes/{dispute}', [AdminController::class, 'resolveDispute'])->name('disputes.resolve');

        Route::get('messages', [SettingsController::class, 'messages'])->name('messages');
        Route::post('messages/{message}/read', [SettingsController::class, 'markRead'])->name('messages.read');
        Route::post('messages/{message}/delete', [SettingsController::class, 'destroyMessage'])->name('messages.delete');
        Route::get('settings', [SettingsController::class, 'show'])->name('settings');
        Route::post('settings', [SettingsController::class, 'update'])->name('settings.update');

        Route::get('users', [AdminController::class, 'users'])->name('users');
        Route::post('users/{user}/role', [AdminController::class, 'setRole'])->name('users.role');
        Route::post('users/{user}/verify-phone', [AdminController::class, 'verifyPhone'])->name('users.verify');

        Route::get('posts', [AdminController::class, 'posts'])->name('posts');
        Route::get('posts/{post}', [AdminController::class, 'post'])->name('posts.show');
        Route::post('posts/{post}/status', [AdminController::class, 'setPostStatus'])->name('posts.status');
        Route::post('posts/{post}/delete', [AdminController::class, 'deletePost'])->name('posts.delete');
        Route::post('comments/{comment}/delete', [AdminController::class, 'deleteComment'])->name('comments.delete');
    });
});
