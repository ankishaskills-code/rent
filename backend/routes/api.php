<?php

use App\Http\Controllers\Api\V1\Admin;
use App\Http\Controllers\Api\V1\Support;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Billing\BillingController;
use App\Http\Controllers\Api\V1\Billing\RazorpayWebhookController;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\Engagement\BlockController;
use App\Http\Controllers\Api\V1\Engagement\ContactController;
use App\Http\Controllers\Api\V1\Engagement\ConversationController;
use App\Http\Controllers\Api\V1\Engagement\DashboardController;
use App\Http\Controllers\Api\V1\Engagement\DataExportController;
use App\Http\Controllers\Api\V1\Engagement\DeviceController;
use App\Http\Controllers\Api\V1\Engagement\EnquiryController;
use App\Http\Controllers\Api\V1\Engagement\FavouriteController;
use App\Http\Controllers\Api\V1\Engagement\SearchAlertController;
use App\Http\Controllers\Api\V1\Engagement\NotificationController;
use App\Http\Controllers\Api\V1\Engagement\ReportController;
use App\Http\Controllers\Api\V1\Engagement\VerificationSubmitController;
use App\Http\Controllers\Api\V1\Engagement\VisitController;
use App\Http\Controllers\Api\V1\LocalityController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\Owner\PgRoomController;
use App\Http\Controllers\Api\V1\Owner\PropertyController as OwnerPropertyController;
use App\Http\Controllers\Api\V1\Owner\PropertyMediaController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\PropertySearchController;
use App\Http\Controllers\Api\V1\Roommates\RoommateConnectionController;
use App\Http\Controllers\Api\V1\Roommates\RoommateProfileController;
use Illuminate\Support\Facades\Route;

// Payment gateway webhooks: no user auth; authenticity is proven by the HMAC signature.
Route::post('v1/webhooks/razorpay', RazorpayWebhookController::class)->middleware('throttle:webhooks');

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    // Public reference data
    Route::get('config', [MetaController::class, 'config']);
    Route::get('cities', [MetaController::class, 'cities']);
    Route::get('cities/{citySlug}/localities', [LocalityController::class, 'index']);
    Route::get('categories', [MetaController::class, 'categories']);
    Route::get('amenities', [MetaController::class, 'amenities']);
    Route::get('plans', [MetaController::class, 'plans']);
    Route::get('faq', [MetaController::class, 'faq']);

    // Public listings & search
    Route::get('properties', [PropertySearchController::class, 'index']);
    Route::get('properties/{id}', [PropertySearchController::class, 'show'])->where('id', '[0-9A-Za-z]{26}');
    Route::get('search/suggest', [PropertySearchController::class, 'suggest']);

    // Public CMS content
    Route::get('pages/{slug}', [ContentController::class, 'page'])->where('slug', '[a-z0-9\-_]+');
    Route::get('banners', [ContentController::class, 'banners']);
    Route::get('seo', [ContentController::class, 'seo']);

    // "Contact us" form (login optional)
    Route::get('contact/topics', [Support\ContactMessageController::class, 'topics']);
    Route::post('contact', [Support\ContactMessageController::class, 'store'])->middleware('throttle:engage');
    Route::post('track', \App\Http\Controllers\Api\V1\TrackController::class)->middleware('throttle:track');
    Route::post('track/search', [\App\Http\Controllers\Api\V1\TrackController::class, 'search'])->middleware('throttle:track');
    Route::post('suggestions', [Support\ContactMessageController::class, 'suggest'])->middleware('throttle:engage');

    // Authentication
    Route::prefix('auth')->group(function () {
        Route::post('otp/send', [AuthController::class, 'sendOtp'])->middleware('throttle:otp');
        Route::post('otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:auth');
        Route::post('firebase', [AuthController::class, 'firebase'])->middleware('throttle:auth');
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
        Route::get('me/export', DataExportController::class)->middleware('throttle:engage');

        // Tenant side
        $pid = '[0-9A-Za-z]{26}';
        Route::get('dashboard', [DashboardController::class, 'tenant']);
        Route::get('favourites', [FavouriteController::class, 'index']);
        Route::put('favourites/{id}', [FavouriteController::class, 'store'])->where('id', $pid);
        Route::delete('favourites/{id}', [FavouriteController::class, 'destroy'])->where('id', $pid);
        Route::get('recently-viewed', [FavouriteController::class, 'recentlyViewed']);
        Route::post('properties/{id}/enquiries', [EnquiryController::class, 'store'])->where('id', $pid)->middleware('throttle:engage');
        Route::post('properties/{id}/visits', [VisitController::class, 'store'])->where('id', $pid)->middleware('throttle:engage');
        Route::get('properties/{id}/contact', [ContactController::class, 'show'])->where('id', $pid);
        Route::post('properties/{id}/contact', [ContactController::class, 'reveal'])->where('id', $pid)->middleware('throttle:engage');
        Route::get('me/contact-access', [ContactController::class, 'access']);
        Route::get('me/alerts', [SearchAlertController::class, 'index']);
        Route::post('me/alerts', [SearchAlertController::class, 'store'])->middleware('throttle:engage');
        Route::patch('me/alerts/{alert}', [SearchAlertController::class, 'update']);
        Route::delete('me/alerts/{alert}', [SearchAlertController::class, 'destroy']);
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

        // Billing
        Route::prefix('billing')->group(function () {
            Route::post('quote', [BillingController::class, 'quote']);
            Route::post('checkout', [BillingController::class, 'checkout'])->middleware('throttle:payments');
            Route::post('verify', [BillingController::class, 'verify'])->middleware('throttle:payments');
            Route::get('payments', [BillingController::class, 'payments']);
            Route::get('payments/{payment}', [BillingController::class, 'payment']);
            Route::get('subscriptions', [BillingController::class, 'subscriptions']);
            Route::get('invoices/{invoice}/pdf', [BillingController::class, 'invoicePdf']);
        });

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

        Route::post('devices', [DeviceController::class, 'store']);
        Route::delete('devices', [DeviceController::class, 'destroy']);
        Route::get('me/notification-preferences', [DeviceController::class, 'preferences']);
        Route::put('me/notification-preferences', [DeviceController::class, 'updatePreference']);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read', [NotificationController::class, 'markRead']);

        Route::post('cities/{citySlug}/localities', [LocalityController::class, 'store'])->middleware('role:owner|pg_owner|agent');

        // Owner listing management
        Route::prefix('owner')->middleware('role:owner|pg_owner|agent')->group(function () {
            Route::get('dashboard', [DashboardController::class, 'owner']);
            Route::get('verifications', [VerificationSubmitController::class, 'index']);
            Route::post('verifications', [VerificationSubmitController::class, 'store'])->middleware('throttle:uploads');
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

        // ---------------- Admin (every route also checks its own permission) ----------------
        Route::prefix('admin')->middleware('permission:dashboard.view')->group(function () {
            Route::get('stats', Admin\StatsController::class);
            Route::get('analytics', Admin\AnalyticsController::class);

            Route::middleware('permission:users.view')->group(function () {
                Route::get('users', [Admin\UserController::class, 'index']);
                Route::get('users/{user}', [Admin\UserController::class, 'show']);
            });
            Route::post('users/{user}/suspend', [Admin\UserController::class, 'suspend'])->middleware('permission:users.suspend');
            Route::post('users/{user}/unsuspend', [Admin\UserController::class, 'unsuspend'])->middleware('permission:users.suspend');
            Route::put('users/{user}/roles', [Admin\UserController::class, 'roles'])->middleware('permission:roles.manage');
            Route::delete('users/{user}', [Admin\UserController::class, 'destroy'])->middleware('permission:users.manage');

            Route::get('listings', [Admin\ListingModerationController::class, 'index'])->middleware('permission:listings.view|listings.approve');
            Route::get('listings/{property}', [Admin\ListingModerationController::class, 'show'])->middleware('permission:listings.view|listings.approve');
            Route::middleware('permission:listings.approve')->group(function () {
                Route::post('listings/{property}/approve', [Admin\ListingModerationController::class, 'approve']);
                Route::post('listings/{property}/reject', [Admin\ListingModerationController::class, 'reject']);
            });
            // Owner outreach on WhatsApp: staff send each message themselves, one at a time.
            Route::middleware('permission:notifications.send')->prefix('outreach')->group(function () {
                Route::get('/', [Admin\OutreachController::class, 'index']);
                Route::get('next', [Admin\OutreachController::class, 'next']);
                Route::post('import', [Admin\OutreachController::class, 'import']);
                Route::post('{contact}/messaged', [Admin\OutreachController::class, 'messaged']);
                Route::patch('{contact}', [Admin\OutreachController::class, 'update']);
            });
            Route::middleware('permission:listings.manage')->group(function () {
                // Post a listing for an owner (drafts only; submit goes through normal review).
                Route::post('users/{user}/properties', [Admin\AssistedListingController::class, 'store']);
                Route::prefix('assist/properties/{property}')->middleware(\App\Http\Middleware\AssistDraftOnly::class)->group(function () {
                    Route::get('/', [OwnerPropertyController::class, 'show']);
                    Route::patch('/', [OwnerPropertyController::class, 'update']);
                    Route::post('submit', [Admin\AssistedListingController::class, 'submit']);
                    Route::post('media', [PropertyMediaController::class, 'store'])->middleware('throttle:uploads');
                    Route::put('media-order', [PropertyMediaController::class, 'reorder']);
                    Route::patch('media/{media}', [PropertyMediaController::class, 'update']);
                    Route::delete('media/{media}', [PropertyMediaController::class, 'destroy']);
                });
                Route::post('listings/{property}/suspend', [Admin\ListingModerationController::class, 'suspend']);
                Route::post('listings/{property}/unsuspend', [Admin\ListingModerationController::class, 'unsuspend']);
                Route::delete('listings/{property}', [Admin\ListingModerationController::class, 'destroy']);
            });
            Route::post('listings/{property}/feature', [Admin\ListingModerationController::class, 'feature'])->middleware('permission:listings.feature');

            Route::middleware('permission:categories.manage')->group(function () {
                Route::get('categories', [Admin\CatalogController::class, 'categories']);
                Route::post('categories', [Admin\CatalogController::class, 'storeCategory']);
                Route::patch('categories/{category}', [Admin\CatalogController::class, 'updateCategory']);
            });
            Route::middleware('permission:amenities.manage')->group(function () {
                Route::get('amenities', [Admin\CatalogController::class, 'amenities']);
                Route::post('amenities', [Admin\CatalogController::class, 'storeAmenity']);
                Route::patch('amenities/{amenity}', [Admin\CatalogController::class, 'updateAmenity']);
            });
            Route::middleware('permission:locations.manage')->group(function () {
                Route::get('cities', [Admin\LocationController::class, 'cities']);
                Route::post('cities', [Admin\LocationController::class, 'storeCity']);
                Route::patch('cities/{city}', [Admin\LocationController::class, 'updateCity']);
                Route::get('localities', [Admin\LocationController::class, 'localities']);
                Route::post('localities', [Admin\LocationController::class, 'storeLocality']);
                Route::patch('localities/{locality}', [Admin\LocationController::class, 'updateLocality']);
                Route::post('localities/{locality}/approve', [Admin\LocationController::class, 'approve']);
                Route::post('localities/{locality}/merge', [Admin\LocationController::class, 'merge']);
            });

            Route::get('verifications', [Admin\VerificationController::class, 'index'])->middleware('permission:verifications.view');
            Route::get('verifications/{verification}/document', [Admin\VerificationController::class, 'document'])->middleware('permission:verifications.view_documents');
            Route::post('verifications/{verification}/decide', [Admin\VerificationController::class, 'decide'])->middleware('permission:verifications.decide');

            Route::get('reports', [Admin\ReportController::class, 'index'])->middleware('permission:reports.view');
            Route::get('reports/{report}', [Admin\ReportController::class, 'show'])->middleware('permission:reports.view');
            Route::post('reports/{report}/resolve', [Admin\ReportController::class, 'resolve'])->middleware('permission:reports.resolve');
            Route::get('contact-messages', [Admin\ContactMessageAdminController::class, 'index'])->middleware('permission:reports.view');
            Route::post('contact-messages/{message}/done', [Admin\ContactMessageAdminController::class, 'done'])->middleware('permission:reports.resolve');

            Route::get('roommates', [Admin\RoommateModerationController::class, 'index'])->middleware('permission:roommates.view');
            Route::post('roommates/{profile}/status', [Admin\RoommateModerationController::class, 'status'])->middleware('permission:roommates.moderate')->whereNumber('profile');
            Route::get('enquiries', [Admin\EnquiryAdminController::class, 'index'])->middleware('permission:enquiries.view');

            Route::get('payments', [Admin\BillingAdminController::class, 'payments'])->middleware('permission:payments.view');
            Route::post('payments/{payment}/refund', [Admin\BillingAdminController::class, 'refund'])->middleware('permission:payments.refund');
            Route::get('subscriptions', [Admin\BillingAdminController::class, 'subscriptions'])->middleware('permission:payments.view');
            Route::middleware('permission:coupons.manage')->group(function () {
                Route::get('coupons', [Admin\BillingAdminController::class, 'coupons']);
                Route::post('coupons', [Admin\BillingAdminController::class, 'saveCoupon']);
                Route::patch('coupons/{coupon}', [Admin\BillingAdminController::class, 'saveCoupon']);
            });
            Route::get('plans', [Admin\PlanController::class, 'index'])->middleware('permission:plans.manage');
            Route::patch('plans/{plan}', [Admin\PlanController::class, 'update'])->middleware('permission:plans.manage');

            Route::middleware('permission:pages.manage')->group(function () {
                Route::get('pages', [Admin\ContentController::class, 'pages']);
                Route::get('pages/{page}', [Admin\ContentController::class, 'showPage']);
                Route::post('pages', [Admin\ContentController::class, 'savePage']);
                Route::patch('pages/{page}', [Admin\ContentController::class, 'savePage']);
            });
            Route::middleware('permission:banners.manage')->group(function () {
                Route::get('banners', [Admin\ContentController::class, 'banners']);
                Route::post('banners', [Admin\ContentController::class, 'saveBanner']);
                Route::post('banners/{banner}', [Admin\ContentController::class, 'saveBanner']); // multipart update
                Route::delete('banners/{banner}', [Admin\ContentController::class, 'deleteBanner']);
            });
            Route::get('seo', [Admin\ContentController::class, 'seo'])->middleware('permission:seo.manage');
            Route::put('seo', [Admin\ContentController::class, 'saveSeo'])->middleware('permission:seo.manage');

            Route::get('settings', [Admin\SettingController::class, 'index'])->middleware('permission:settings.manage');
            Route::patch('settings', [Admin\SettingController::class, 'update'])->middleware('permission:settings.manage');
            Route::middleware('permission:roles.manage')->group(function () {
                Route::get('roles', [Admin\RoleController::class, 'index']);
                Route::post('roles', [Admin\RoleController::class, 'store']);
                Route::put('roles/{role}', [Admin\RoleController::class, 'update']);
            });
            Route::get('audit-logs', [Admin\AuditLogController::class, 'index'])->middleware('permission:audit.view');
            Route::post('broadcasts', [Admin\BroadcastController::class, 'store'])->middleware(['permission:notifications.send', 'throttle:engage']);
        });
    });
});
