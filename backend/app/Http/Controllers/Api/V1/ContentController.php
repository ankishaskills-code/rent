<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Page;
use App\Models\SeoMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** Public CMS content for the website and app. */
class ContentController extends Controller
{
    public function page(string $slug): JsonResponse
    {
        // Arrays only in the cache (object unserialization is disabled).
        $page = Cache::remember("page.{$slug}", 600, fn () => Page::where('slug', $slug)->where('is_published', true)->first()
            ?->only(['slug', 'title', 'body', 'meta_title', 'meta_description', 'title_hi', 'body_hi', 'meta_title_hi', 'meta_description_hi', 'updated_at']));
        abort_unless($page, 404);

        return response()->json(['data' => $page]);
    }

    public function banners(Request $request): JsonResponse
    {
        $request->validate(['placement' => ['nullable', 'in:home,search,app_home'], 'city' => ['nullable', 'integer']]);
        $all = collect(Cache::remember('public.banners', 300, fn () => Banner::where('is_active', true)->orderBy('sort')
            ->get(['id', 'title', 'image_path', 'link_url', 'placement', 'city_id', 'starts_at', 'ends_at'])
            ->map(fn ($b) => $b->only(['id', 'title', 'image_path', 'link_url', 'placement', 'city_id']) + [
                'starts_at' => $b->starts_at?->timestamp, 'ends_at' => $b->ends_at?->timestamp,
            ])->all()));
        $now = now()->timestamp;
        $city = (int) $request->query('city');

        return response()->json(['data' => $all
            ->where('placement', $request->query('placement', 'home'))
            ->filter(fn ($b) => (! $b['starts_at'] || $b['starts_at'] <= $now) && (! $b['ends_at'] || $b['ends_at'] > $now))
            ->filter(fn ($b) => ! $b['city_id'] || ! $city || $b['city_id'] === $city)
            ->map(fn ($b) => ['id' => $b['id'], 'title' => $b['title'], 'image_url' => Storage::disk('public')->url($b['image_path']), 'link_url' => $b['link_url']])
            ->values()]);
    }

    /** GET /seo?path=/lakhimpur-kheri/pg-for-boys — admin-set overrides for a page's meta. */
    public function seo(Request $request): JsonResponse
    {
        $path = $request->validate(['path' => ['required', 'string', 'max:200']])['path'];
        $meta = Cache::remember('seo.'.md5($path), 600, fn () => SeoMeta::where('path', $path)->first()
            ?->only(['path', 'title', 'description', 'canonical', 'og_image', 'intro_html', 'noindex']));

        return response()->json(['data' => $meta]);
    }
}
