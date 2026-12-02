<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessPropertyImage;
use App\Models\Property;
use App\Models\PropertyMedia;
use App\Services\Listings\Entitlements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PropertyMediaController extends Controller
{
    public function __construct(private Entitlements $entitlements) {}

    /** POST /owner/properties/{property}/media — multipart: type=image|video, file */
    public function store(Request $request, Property $property): JsonResponse
    {
        $this->authorize('update', $property);
        $request->validate(['type' => ['sometimes', Rule::in(['image', 'video'])]]);
        $type = $request->input('type', 'image');

        return $type === 'video' ? $this->storeVideo($request, $property) : $this->storeImage($request, $property);
    }

    private function storeImage(Request $request, Property $property): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192',
            'dimensions:min_width=400,min_height=300,max_width=10000,max_height=10000']]);

        $media = DB::transaction(function () use ($request, $property) {
            // Lock the listing row so parallel uploads can't exceed the photo limit.
            Property::whereKey($property->id)->lockForUpdate()->first();
            $max = $this->entitlements->maxPhotos($property);
            $count = $property->images()->where('status', '!=', 'failed')->count();
            if ($count >= $max) {
                throw ValidationException::withMessages(['file' => "Your plan allows {$max} photos for this listing. Upgrade to Premium for up to 15."])->status(402);
            }

            // Raw upload goes to the private disk; only re-encoded WebP variants are ever public.
            $tmp = $request->file('file')->store('tmp-uploads', 'local');

            return $property->media()->create([
                'type' => 'image', 'status' => 'processing', 'disk' => 'public', 'path' => $tmp,
                'size_bytes' => $request->file('file')->getSize(), 'sort' => $count,
            ]);
        });

        ProcessPropertyImage::dispatch($media->id);

        return response()->json(['data' => $this->present($media->fresh())], 201);
    }

    private function storeVideo(Request $request, Property $property): JsonResponse
    {
        if (! $this->entitlements->allowsVideo($property)) {
            throw ValidationException::withMessages(['file' => 'Video upload is available on Premium and Featured listings.'])->status(402);
        }
        $request->validate(['file' => ['required', 'file', 'mimetypes:video/mp4,video/quicktime,video/webm', 'max:51200']]);
        if ($property->media()->where('type', 'video')->exists()) {
            throw ValidationException::withMessages(['file' => 'Only one video per listing. Delete the existing video first.']);
        }

        $path = $request->file('file')->store('properties/'.$property->id.'/video', 'public');
        $media = $property->media()->create([
            'type' => 'video', 'status' => 'ready', 'disk' => 'public', 'path' => $path,
            'mime' => $request->file('file')->getMimeType(), 'size_bytes' => $request->file('file')->getSize(), 'sort' => 999,
        ]);

        return response()->json(['data' => $this->present($media)], 201);
    }

    /** PATCH /owner/properties/{property}/media/{media} — { is_thumbnail: true } */
    public function update(Request $request, Property $property, PropertyMedia $media): JsonResponse
    {
        $this->authorize('update', $property);
        abort_unless($media->property_id === $property->id, 404);
        $request->validate(['is_thumbnail' => ['required', 'accepted']]);
        abort_unless($media->type === 'image' && $media->status === 'ready', 422, 'Only a processed photo can be the cover.');

        DB::transaction(function () use ($property, $media) {
            $property->media()->update(['is_thumbnail' => false]);
            $media->update(['is_thumbnail' => true]);
        });

        return response()->json(['data' => $this->present($media->fresh())]);
    }

    /** PUT /owner/properties/{property}/media-order — { ids: [..] } */
    public function reorder(Request $request, Property $property): JsonResponse
    {
        $this->authorize('update', $property);
        $ids = $request->validate(['ids' => ['required', 'array', 'max:20'], 'ids.*' => ['integer', 'distinct']])['ids'];
        $owned = $property->media()->pluck('id')->all();
        abort_if(array_diff($ids, $owned), 422, 'Unknown media id.');

        DB::transaction(function () use ($ids) {
            foreach ($ids as $i => $id) {
                PropertyMedia::whereKey($id)->update(['sort' => $i]);
            }
        });

        return response()->json(['message' => 'Order saved.']);
    }

    public function destroy(Request $request, Property $property, PropertyMedia $media): JsonResponse
    {
        $this->authorize('update', $property);
        abort_unless($media->property_id === $property->id, 404);

        $files = $media->type === 'video' ? [$media->path] : array_values($media->variants ?? []);
        Storage::disk($media->disk)->delete($files);
        if ($media->status === 'processing') {
            Storage::disk('local')->delete($media->path);
        }
        $wasThumb = $media->is_thumbnail;
        $media->delete();

        if ($wasThumb) {
            $property->images()->where('status', 'ready')->first()?->update(['is_thumbnail' => true]);
        }

        return response()->json(['message' => 'Deleted.']);
    }

    private function present(PropertyMedia $m): array
    {
        return ['id' => $m->id, 'type' => $m->type, 'status' => $m->status, 'is_thumbnail' => $m->is_thumbnail, 'urls' => $m->urls()];
    }
}
