<?php

use App\Http\Controllers\Api\V1\Admin\ListingModerationController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Engagement\BlockController;
use App\Http\Controllers\Api\V1\Engagement\ContactController;
use App\Http\Controllers\Api\V1\Engagement\ConversationController;
use App\Http\Controllers\Api\V1\Engagement\DashboardController;
use App\Http\Controllers\Api\V1\Engagement\EnquiryController;
use App\Http\Controllers\Api\V1\Engagement\FavouriteController;
use App\Http\Controllers\Api\V1\Engagement\NotificationController;
use App\Http\Controllers\Api\V1\Engagement\ReportController;
use App\Http\Controllers\Api\V1\Engagement\VisitController;
use App\Http\Controllers\Api\V1\LocalityController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\Owner\PropertyController as OwnerPropertyController;
use App\Http\Controllers\Api\V1\Owner\PgRoomController;
use App\Http\Controllers\Api\V1\Owner\PropertyMediaController;
use App\Http\Controllers\Api\V1\Roommates\RoommateConnectionController;
use App\Http\Controllers\Api\V1\Roommates\RoommateProfileController;
use App\Http\Controllers\Api\V1\PropertySearchController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    // Public reference data
    Route::get('config', [MetaController::class, 'config']);
    Route::get('cities', [MetaController::class, 'cities']);
    Route::get('cities/{citySlug}/localities', [LocalityController::class, 'index']);
    Route::get('categories', [MetaController::class, 'categories']);
    Route::get('amenities', [MetaController::class, 'amenities']);
    Route::get('plans', [MetaController::class, 'plans']);

    // Public listings & search
    Route::get('properties', [PropertySearchController::class, 'index']);
    Route::get('properties/{id}', [PropertySearchController::class, 'show'])->where('id', '[0-9A-Za-z]{26}');
    Route::get('search/suggest', [PropertySearchController::class, 'suggest']);

    // Authentication
    Route::prefix('auth')->group(function () {
        Route::post('otp/send', [AuthController::class, 'sendOtp'])->middleware('throttle:otp');
        Route::post('otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:auth');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth');
        Route::post('password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:auth');

        Route::middleware(['auth:sanctum', 'active'])->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::post('logout-all', [AuthController::class, 'logoutAll']);
            Route::get('sessions', [AuthController::class, 'sessions']);
            Route::delete('sessions/{id}', [AuthController::class, 'revokeSession'])->whereNumber('id');
        });
    });

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('me', [ProfileController::class, 'show']);
        Route::patch('me', [ProfileController::class, 'update']);
        Route::post('me/avatar', [ProfileController::class, 'avatar']);
        Route::post('me/roles', [ProfileController::class, 'addRole']);
        Route::put('me/password', [ProfileController::class, 'password']);
        Route::delete('me', [ProfileController::class, 'requestDeletion']);

        // Tenant side
        $pid = '[0-9A-Za-z]{26}';
        Route::get('dashboard', [DashboardController::class, 'tenant']);
        Route::get('favourites', [FavouriteController::class, 'index']);
        Route::put('favourites/{id}', [FavouriteController::class, 'store'])->where('id', $pid);
        Route::delete('favourites/{id}', [FavouriteController::class, 'destroy'])->where('id', $pid);
        Route::get('recently-viewed', [FavouriteController::class, 'recentlyViewed']);
        Route::post('properties/{id}/enquiries', [EnquiryController::class, 'store'])->where('id', $pid)->middleware('throttle:engage');
        Route::post('properties/{id}/visits', [VisitController::class, 'store'])->where('id', $pid)->middleware('throttle:engage');
        Route::post('properties/{id}/contact', [ContactController::class, 'reveal'])->where('id', $pid)->middleware('throttle:engage');
        Route::get('enquiries', [EnquiryController::class, 'mine']);
        Route::get('visits', [VisitController::class, 'mine']);
        Route::patch('visits/{visit}', [VisitController::class, 'update']);

        // Messaging & safety
        Route::get('conversations', [ConversationController::class, 'index']);
        Route::get('conversations/{conversation}/messages', [ConversationController::class, 'messages']);
        Route::post('conversations/{conversation}/messages', [ConversationController::class, 'send'])->middleware('throttle:messages');
        Route::get('blocks', [BlockController::class, 'index']);
        Route::post('blocks', [BlockController::class, 'store']);
        Route::delete('blocks/{userId}', [BlockController::class, 'destroy'])->whereNumber('userId');
        Route::post('reports', [ReportController::class, 'store'])->middleware('throttle:engage');

        // Roommates
        Route::prefix('roommate')->group(function () {
            Route::get('profile', [RoommateProfileController::class, 'mine']);
            Route::put('profile', [RoommateProfileController::class, 'upsert']);
            Route::post('profile/photo', [RoommateProfileController::class, 'photo'])->middleware('throttle:uploads');
            Route::delete('profile', [RoommateProfileController::class, 'destroy']);
            Route::get('matches', [RoommateProfileController::class, 'matches']);
            Route::get('profiles/{id}', [RoommateProfileController::class, 'show'])->whereNumber('id');
            Route::get('connections', [RoommateConnectionController::class, 'index']);
            Route::post('connections', [RoommateConnectionController::class, 'store'])->middleware('throttle:engage');
            Route::patch('connections/{connection}', [RoommateConnectionController::class, 'update']);
        });

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read', [NotificationController::class, 'markRead']);

        Route::post('cities/{citySlug}/localities', [LocalityController::class, 'store'])->middleware('role:owner|pg_owner|agent');

        // Owner listing management
        Route::prefix('owner')->middleware('role:owner|pg_owner|agent')->group(function () {
            Route::get('dashboard', [DashboardController::class, 'owner']);
            Route::apiResource('properties', OwnerPropertyController::class);
            Route::get('properties/{property}/analytics', [DashboardController::class, 'listing']);
            Route::get('properties/{property}/rooms', [PgRoomController::class, 'index']);
            Route::post('properties/{property}/rooms', [PgRoomController::class, 'store']);
            Route::patch('properties/{property}/rooms/{room}', [PgRoomController::class, 'update']);
            Route::delete('properties/{property}/rooms/{room}', [PgRoomController::class, 'destroy']);
            Route::post('properties/{property}/rooms/{room}/occupancy', [PgRoomController::class, 'occupancy']);
            Route::get('enquiries', [EnquiryController::class, 'received']);
            Route::patch('enquiries/{enquiry}', [EnquiryController::class, 'update']);
            Route::get('visits', [VisitController::class, 'received']);
            Route::post('properties/{property}/{action}', [OwnerPropertyController::class, 'transition'])
                ->whereIn('action', ['submit', 'pause', 'resume', 'rented', 'renew']);
            Route::post('properties/{property}/media', [PropertyMediaController::class, 'store'])->middleware('throttle:uploads');
            Route::put('properties/{property}/media-order', [PropertyMediaController::class, 'reorder']);
            Route::patch('properties/{property}/media/{media}', [PropertyMediaController::class, 'update']);
            Route::delete('properties/{property}/media/{media}', [PropertyMediaController::class, 'destroy']);
        });

        // Admin moderation (full admin panel in Phase 7)
        Route::prefix('admin')->middleware('permission:listings.approve')->group(function () {
            Route::get('listings', [ListingModerationController::class, 'index']);
            Route::post('listings/{property}/approve', [ListingModerationController::class, 'approve']);
            Route::post('listings/{property}/reject', [ListingModerationController::class, 'reject']);
        });
    });
});
