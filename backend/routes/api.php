<?php

use App\Http\Controllers\Api\V1\Admin\ListingModerationController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\LocalityController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\Owner\PropertyController as OwnerPropertyController;
use App\Http\Controllers\Api\V1\Owner\PropertyMediaController;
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

        Route::post('cities/{citySlug}/localities', [LocalityController::class, 'store'])->middleware('role:owner|pg_owner|agent');

        // Owner listing management
        Route::prefix('owner')->middleware('role:owner|pg_owner|agent')->group(function () {
            Route::apiResource('properties', OwnerPropertyController::class);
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
