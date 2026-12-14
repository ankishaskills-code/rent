<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Amenity;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Categories (categories.manage) and amenities (amenities.manage). Things in use are deactivated, never deleted. */
class CatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        return response()->json(['data' => PropertyCategory::whereNull('parent_id')->orderBy('sort')->with('children')->get()
            ->each(fn ($c) => $c->setAttribute('listings_count', Property::whereIn('category_id', $c->children->pluck('id'))->count()))]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate([
            'parent_id' => ['required', Rule::exists('property_categories', 'id')->whereNull('parent_id')],
            'name' => ['required', 'string', 'max:60'], 'name_hi' => ['nullable', 'string', 'max:60'],
            'slug' => ['nullable', 'alpha_dash', 'max:60', 'unique:property_categories,slug'],
            'sort' => ['nullable', 'integer', 'between:0,999'],
        ]);
        $parent = PropertyCategory::findOrFail($data['parent_id']);
        $cat = new PropertyCategory($data + ['slug' => $data['slug'] ?? Str::slug($data['name'])]);
        $cat->fill(['group' => $parent->group, 'field_schema' => $parent->field_schema, 'is_active' => true])->save();
        AuditLogger::log('category.created', $cat, null, $cat->only(['name', 'slug']));
        $this->bust();

        return response()->json(['data' => $cat], 201);
    }

    public function updateCategory(Request $request, PropertyCategory $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:60'], 'name_hi' => ['sometimes', 'nullable', 'string', 'max:60'],
            'is_active' => ['sometimes', 'boolean'], 'sort' => ['sometimes', 'integer', 'between:0,999'], 'icon' => ['sometimes', 'nullable', 'string', 'max:40'],
            'field_schema.required' => ['sometimes', 'array'], 'field_schema.required.*' => [Rule::in(Property::OWNER_FIELDS)],
            'field_schema.hidden' => ['sometimes', 'array'], 'field_schema.hidden.*' => [Rule::in(Property::OWNER_FIELDS)],
        ]);
        $before = $category->only(array_keys($data));
        if (isset($data['field_schema'])) {
            $data['field_schema'] = array_merge($category->field_schema ?? [], $data['field_schema']);
        }
        $category->update($data);
        AuditLogger::log('category.updated', $category, $before, $data);
        $this->bust();

        return response()->json(['data' => $category]);
    }

    public function amenities(): JsonResponse
    {
        return response()->json(['data' => Amenity::orderBy('group')->orderBy('sort')->get()]);
    }

    public function storeAmenity(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'name_hi' => ['nullable', 'string', 'max:60'],
            'group' => ['required', Rule::in(['general', 'safety', 'kitchen', 'room', 'building'])], 'icon' => ['nullable', 'string', 'max:40']]);
        $slug = Str::slug($data['name']);
        abort_if(Amenity::where('slug', $slug)->exists(), 422, 'An amenity with this name already exists.');
        $a = Amenity::create($data + ['slug' => $slug, 'is_active' => true]);
        AuditLogger::log('amenity.created', $a);
        $this->bust();

        return response()->json(['data' => $a], 201);
    }

    public function updateAmenity(Request $request, Amenity $amenity): JsonResponse
    {
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:60'], 'name_hi' => ['sometimes', 'nullable', 'string', 'max:60'],
            'is_active' => ['sometimes', 'boolean'], 'sort' => ['sometimes', 'integer'], 'icon' => ['sometimes', 'nullable', 'string', 'max:40']]);
        $amenity->update($data);
        AuditLogger::log('amenity.updated', $amenity, null, $data);
        $this->bust();

        return response()->json(['data' => $amenity]);
    }

    private function bust(): void
    {
        Cache::forget('meta.categories');
        Cache::forget('meta.amenities');
        Cache::forget('meta.amenities.v2');
    }
}
