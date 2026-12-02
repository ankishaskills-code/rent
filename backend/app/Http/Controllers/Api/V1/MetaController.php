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

/** Public reference data used by the website and app (cached). */
class MetaController extends Controller
{
    public function config(): JsonResponse
    {
        $public = Cache::remember('meta.config', 600, fn () => Setting::where('is_public', true)->pluck('value', 'key'));

        return response()->json(['data' => [
            'brand' => config('rentmatch.brand'),
            'currency' => 'INR',
            'timezone' => config('app.timezone'),
            'locales' => ['en', 'hi'],
            'otp_length' => config('rentmatch.otp.length'),
            'settings' => $public,
        ]]);
    }

    public function cities(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('meta.cities', 600, fn () => City::active()
            ->with('state:id,name,slug')->orderBy('sort')->orderBy('name')
            ->get(['id', 'state_id', 'name', 'name_hi', 'slug', 'lat', 'lng', 'is_launched']))]);
    }

    public function localities(string $citySlug): JsonResponse
    {
        $city = City::active()->where('slug', $citySlug)->firstOrFail();

        return response()->json(['data' => Cache::remember("meta.localities.{$city->id}", 600, fn () => $city->localities()
            ->active()->orderByDesc('is_popular')->orderBy('name')
            ->get(['id', 'city_id', 'name', 'name_hi', 'slug', 'pincode', 'lat', 'lng', 'is_popular']))]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('meta.categories', 600, fn () => PropertyCategory::where('is_active', true)
            ->whereNull('parent_id')->orderBy('sort')
            ->with(['children' => fn ($q) => $q->where('is_active', true)])
            ->get())]);
    }

    public function amenities(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('meta.amenities', 600, fn () => Amenity::where('is_active', true)
            ->orderBy('group')->orderBy('sort')->get(['id', 'name', 'name_hi', 'slug', 'icon', 'group']))]);
    }

    public function plans(): JsonResponse
    {
        return response()->json(['data' => SubscriptionPlan::where('is_active', true)->orderBy('sort')->get()
            ->map(fn ($p) => $p->only(['code', 'name', 'scope', 'description', 'price', 'duration_days', 'max_active_listings',
                'max_photos', 'allow_video', 'is_premium_badge', 'is_featured', 'has_analytics', 'has_lead_management', 'features']))]);
    }
}
