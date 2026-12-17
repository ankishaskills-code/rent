<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Amenity;
use App\Models\City;
use App\Models\PropertyCategory;
use App\Models\Setting;
use App\Models\SubscriptionPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Public reference data used by the website and app (cached).
 * Cache only plain arrays: cache unserialization of objects is disabled (config/cache.php serializable_classes).
 */
class MetaController extends Controller
{
    public function config(): JsonResponse
    {
        $public = Cache::remember('meta.config', 600, fn () => Setting::where('is_public', true)->pluck('value', 'key')->all());

        return response()->json(['data' => [
            'brand' => config('rentmatch.brand'),
            'currency' => 'INR',
            'timezone' => config('app.timezone'),
            'locales' => ['en', 'hi'],
            'otp_length' => config('rentmatch.otp.length'),
            'auth' => $this->authConfig(),
            'furnishing_items' => \App\Support\FurnishingItems::catalog(),
            'photo_labels' => \App\Support\PhotoLabels::catalog(),
            'settings' => $public,
        ]]);
    }

    /** Tells the website and app how to verify phone numbers. Only public Firebase web config is sent. */
    private function authConfig(): array
    {
        $fb = config('rentmatch.auth.firebase');
        $firebase = config('rentmatch.auth.phone_provider') === 'firebase';

        return [
            'phone_provider' => $firebase ? 'firebase' : 'server',
            'app_phone_check' => config('rentmatch.auth.app_phone_check'),
            'firebase' => $firebase ? [
                'apiKey' => $fb['api_key'], 'authDomain' => $fb['auth_domain'], 'projectId' => $fb['project_id'], 'appId' => $fb['app_id'],
                'emulator' => app()->isProduction() ? null : ($fb['emulator_host'] ?: null),
            ] : null,
        ];
    }

    public function cities(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('meta.cities', 600, fn () => City::active()
            ->with('state:id,name,slug')->orderBy('sort')->orderBy('name')
            ->get(['id', 'state_id', 'name', 'name_hi', 'slug', 'lat', 'lng', 'is_launched'])->toArray())]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('meta.categories', 600, fn () => PropertyCategory::where('is_active', true)
            ->whereNull('parent_id')->orderBy('sort')
            ->with(['children' => fn ($q) => $q->where('is_active', true)])
            ->get()->toArray())]);
    }

    public function amenities(): JsonResponse
    {
        // furnishing_key: this amenity is furniture covered by the furnishing checklist (hide it for furnished listings).
        return response()->json(['data' => Cache::remember('meta.amenities.v2', 600, fn () => Amenity::where('is_active', true)
            ->orderBy('group')->orderBy('sort')->get(['id', 'name', 'name_hi', 'slug', 'icon', 'group'])
            ->map(fn ($a) => $a->toArray() + ['furnishing_key' => \App\Support\FurnishingItems::AMENITY_KEYS[$a->slug] ?? null])->all())]);
    }

    /** GET /faq — questions and answers in English and Hindi, with live plan prices. */
    public function faq(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('meta.faq', 600, fn () => \App\Support\Faq::sections())]);
    }

    public function plans(): JsonResponse
    {
        return response()->json(['data' => SubscriptionPlan::where('is_active', true)->orderBy('sort')->get()
            ->map(fn ($p) => $p->only(['code', 'name', 'scope', 'description', 'price', 'duration_days', 'max_active_listings',
                'max_photos', 'contact_credits', 'allow_video', 'is_premium_badge', 'is_featured', 'has_analytics', 'has_lead_management', 'features']))]);
    }
}
