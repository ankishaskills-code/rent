<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Page;
use App\Models\SeoMeta;
use App\Services\Audit\AuditLogger;
use App\Support\HtmlSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** CMS pages (pages.manage), banners (banners.manage), SEO meta (seo.manage). */
class ContentController extends Controller
{
    // ---- Pages ----
    public function pages(): JsonResponse
    {
        return response()->json(['data' => Page::orderBy('slug')->get(['id', 'slug', 'title', 'is_published', 'updated_at'])]);
    }

    public function showPage(Page $page): JsonResponse
    {
        return response()->json(['data' => $page]);
    }

    public function savePage(Request $request, ?Page $page = null): JsonResponse
    {
        $data = $request->validate([
            'slug' => [$page ? 'sometimes' : 'required', 'alpha_dash', 'max:60', Rule::unique('pages', 'slug')->ignore($page?->id)],
            'title' => [$page ? 'sometimes' : 'required', 'string', 'max:150'],
            'body' => [$page ? 'sometimes' : 'required', 'string', 'max:100000'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:70'], 'meta_description' => ['sometimes', 'nullable', 'string', 'max:300'],
            'title_hi' => ['sometimes', 'nullable', 'string', 'max:150'], 'body_hi' => ['sometimes', 'nullable', 'string', 'max:100000'],
            'meta_title_hi' => ['sometimes', 'nullable', 'string', 'max:120'], 'meta_description_hi' => ['sometimes', 'nullable', 'string', 'max:300'],
            'is_published' => ['sometimes', 'boolean'],
        ]);
        foreach (['body', 'body_hi'] as $k) {
            if (isset($data[$k])) {
                $data[$k] = HtmlSanitizer::clean($data[$k]);
            }
        }
        $page ??= new Page;
        $page->fill($data)->save();
        AuditLogger::log('page.saved', $page);
        Cache::forget("page.{$page->slug}");

        return response()->json(['data' => $page], $page->wasRecentlyCreated ? 201 : 200);
    }

    // ---- Banners ----
    public function banners(): JsonResponse
    {
        return response()->json(['data' => Banner::orderBy('placement')->orderBy('sort')->get()
            ->map(fn ($b) => $b->toArray() + ['image_url' => Storage::disk('public')->url($b->image_path)])]);
    }

    public function saveBanner(Request $request, ?Banner $banner = null): JsonResponse
    {
        $data = $request->validate([
            'title' => [$banner ? 'sometimes' : 'required', 'string', 'max:120'],
            'image' => [$banner ? 'sometimes' : 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'link_url' => ['sometimes', 'nullable', 'string', 'max:255', 'regex:#^(https://|/(?!/))#'],
            'placement' => ['sometimes', Rule::in(['home', 'search', 'app_home'])], 'city_id' => ['sometimes', 'nullable', 'exists:cities,id'],
            'starts_at' => ['sometimes', 'nullable', 'date'], 'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
            'is_active' => ['sometimes', 'boolean'], 'sort' => ['sometimes', 'integer'],
        ]);
        $banner ??= new Banner;
        $banner->fill(collect($data)->except('image')->all());
        if ($request->hasFile('image')) {
            $processed = app(\App\Services\Listings\ImageProcessor::class)->process($request->file('image')->getRealPath());
            $path = 'banners/'.bin2hex(random_bytes(8)).'.webp';
            Storage::disk('public')->put($path, $processed['variants']['large'], 'public');
            if ($banner->image_path) {
                Storage::disk('public')->delete($banner->image_path);
            }
            $banner->image_path = $path;
        }
        $banner->save();
        AuditLogger::log('banner.saved', $banner);
        Cache::forget('public.banners');

        return response()->json(['data' => $banner], $banner->wasRecentlyCreated ? 201 : 200);
    }

    public function deleteBanner(Banner $banner): JsonResponse
    {
        Storage::disk('public')->delete($banner->image_path);
        $banner->delete();
        AuditLogger::log('banner.deleted', $banner);
        Cache::forget('public.banners');

        return response()->json(['message' => 'Banner deleted.']);
    }

    // ---- SEO ----
    public function seo(): JsonResponse
    {
        return response()->json(['data' => SeoMeta::orderBy('path')->paginate(50)]);
    }

    public function saveSeo(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:200', 'regex:#^/[a-z0-9\-/]*$#'],
            'title' => ['required', 'string', 'max:70'], 'description' => ['nullable', 'string', 'max:300'],
            'canonical' => ['nullable', 'string', 'max:255', 'regex:#^(https://|/)#'], 'og_image' => ['nullable', 'url', 'max:255'],
            'intro_html' => ['nullable', 'string', 'max:5000'], 'noindex' => ['sometimes', 'boolean'],
        ]);
        $data['intro_html'] = isset($data['intro_html']) ? HtmlSanitizer::clean($data['intro_html']) : null;
        $meta = SeoMeta::updateOrCreate(['path' => $data['path']], $data);
        AuditLogger::log('seo.saved', $meta);
        Cache::forget('seo.'.md5($meta->path));

        return response()->json(['data' => $meta]);
    }
}
