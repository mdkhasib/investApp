<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BusinessController;
use App\Http\Controllers\Api\GroupChatController;
use App\Http\Controllers\Api\GroupController;
use App\Http\Controllers\Api\GroupLedgerController;
use App\Http\Controllers\Api\InvestmentController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('ping', fn () => ['app' => config('app.name'), 'status' => 'ok']);

    Route::middleware('throttle:10,1')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register']);
        Route::post('auth/login', [AuthController::class, 'login']);
        Route::post('auth/otp/verify', [AuthController::class, 'verifyOtp']);
        Route::post('auth/otp/resend', [AuthController::class, 'resendOtp']);
        Route::post('auth/password/forgot', [AuthController::class, 'forgotPassword']);
        Route::post('auth/password/reset', [AuthController::class, 'resetPassword']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::put('me', [AuthController::class, 'update']);
        Route::post('me/device', [AuthController::class, 'device']);

        Route::get('dashboard', [ReportController::class, 'dashboard']);
        Route::get('reports/portfolio', [ReportController::class, 'portfolio']);
        Route::get('reports/portfolio/export', [ReportController::class, 'export']);
        Route::get('reports/portfolio/export-link', [ReportController::class, 'exportLink']);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('notifications/{notification}/read', [NotificationController::class, 'read']);

        // Business directory, reviews and risk ratings
        Route::get('my/businesses', [BusinessController::class, 'mine']);
        Route::get('businesses', [BusinessController::class, 'index']);
        Route::post('businesses', [BusinessController::class, 'store']);
        Route::get('businesses/{business}', [BusinessController::class, 'show']);
        Route::post('businesses/{business}/claim', [BusinessController::class, 'claim']);
        Route::post('businesses/{business}/documents', [BusinessController::class, 'document']);
        Route::post('businesses/{business}/reviews', [ReviewController::class, 'store']);

        // News and offers from business owners, with investor comments
        Route::get('feed', [PostController::class, 'feed']);
        Route::post('businesses/{business}/posts', [PostController::class, 'store']);
        Route::get('posts/{post}', [PostController::class, 'show']);
        Route::put('posts/{post}', [PostController::class, 'update']);
        Route::delete('posts/{post}', [PostController::class, 'destroy']);
        Route::post('posts/{post}/comments', [PostController::class, 'comment'])->middleware('throttle:30,1');
        Route::delete('post-comments/{comment}', [PostController::class, 'destroyComment']);
        Route::get('my/reviews', [ReviewController::class, 'mine']);
        Route::post('reviews/{review}/info', [ReviewController::class, 'info']);
        Route::post('reviews/{review}/reply', [ReviewController::class, 'reply']);
        Route::post('reviews/{review}/disputes', [ReviewController::class, 'dispute']);

        // Individual investments (type=all|individual|group lists the whole portfolio)
        Route::get('investments', [InvestmentController::class, 'index']);
        Route::post('investments', [InvestmentController::class, 'store']);
        Route::get('investments/{investment}', [InvestmentController::class, 'show']);
        Route::put('investments/{investment}', [InvestmentController::class, 'update']);
        Route::get('investments/{investment}/schedule', [InvestmentController::class, 'schedule']);
        Route::post('investments/{investment}/transactions', [InvestmentController::class, 'storeTransaction']);
        Route::delete('investments/{investment}/transactions/{transaction}', [InvestmentController::class, 'destroyTransaction']);
        Route::post('investments/{investment}/documents', [InvestmentController::class, 'document']);

        // Group investments
        Route::get('groups', [GroupController::class, 'index']);
        Route::post('groups', [GroupController::class, 'store']);
        Route::get('invitations', [GroupController::class, 'invitations']);
        Route::get('groups/{group}', [GroupController::class, 'show']);
        Route::post('groups/{group}/respond', [GroupController::class, 'respond']);
        Route::post('groups/{group}/members', [GroupController::class, 'addMember']);
        Route::put('groups/{group}/members/{member}', [GroupController::class, 'updateMember']);
        Route::delete('groups/{group}/members/{member}', [GroupController::class, 'removeMember']);
        Route::post('groups/{group}/leave', [GroupController::class, 'leave']);
        Route::post('groups/{group}/confirm-contribution', [GroupController::class, 'confirmContribution']);
        Route::post('groups/{group}/documents', [GroupController::class, 'document']);
        Route::get('groups/{group}/report', [GroupController::class, 'report']);

        Route::get('groups/{group}/ledger', [GroupLedgerController::class, 'index']);
        Route::post('groups/{group}/ledger', [GroupLedgerController::class, 'store']);
        Route::post('groups/{group}/ledger/{entry}/reverse', [GroupLedgerController::class, 'reverse']);
        Route::get('groups/{group}/ledger/{entry}/comments', [GroupLedgerController::class, 'comments']);
        Route::post('groups/{group}/ledger/{entry}/comments', [GroupLedgerController::class, 'comment']);
        Route::post('groups/{group}/ledger/{entry}/confirm', [GroupLedgerController::class, 'confirm']);

        Route::get('groups/{group}/messages', [GroupChatController::class, 'messages']);
        Route::post('groups/{group}/messages', [GroupChatController::class, 'send']);
        Route::get('groups/{group}/polls', [GroupChatController::class, 'polls']);
        Route::post('groups/{group}/polls', [GroupChatController::class, 'createPoll']);
        Route::post('groups/{group}/polls/{poll}/vote', [GroupChatController::class, 'vote']);
        Route::post('groups/{group}/polls/{poll}/close', [GroupChatController::class, 'closePoll']);
    });
});
