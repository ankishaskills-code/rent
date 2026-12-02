<?php

namespace App\Jobs;

use App\Models\PropertyMedia;
use App\Services\Listings\ImageProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessPropertyImage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $mediaId) {}

    public function handle(ImageProcessor $processor): void
    {
        $media = PropertyMedia::find($this->mediaId);
        if (! $media || $media->status === 'ready') {
            return;
        }
        $tmpDisk = Storage::disk('local');
        $tmpPath = $media->path;

        try {
            $result = $processor->process($tmpDisk->path($tmpPath));
        } catch (Throwable $e) {
            Log::warning('Image processing failed', ['media' => $media->id, 'error' => $e->getMessage()]);
            $media->update(['status' => 'failed']);
            $tmpDisk->delete($tmpPath);

            return;
        }

        $public = Storage::disk($media->disk);
        $base = 'properties/'.$media->property_id.'/'.$media->id.'-'.bin2hex(random_bytes(4));
        $paths = [];
        $size = 0;
        foreach ($result['variants'] as $name => $binary) {
            $public->put($paths[$name] = "{$base}-{$name}.webp", $binary, 'public');
            $size += strlen($binary);
        }
        $tmpDisk->delete($tmpPath);

        // Same photo already used on another owner's listing → flag for moderation.
        $dupe = PropertyMedia::where('phash', $result['phash'])->where('id', '!=', $media->id)
            ->whereHas('property', fn ($q) => $q->where('user_id', '!=', $media->property->user_id))->value('id');

        $media->update([
            'status' => 'ready', 'path' => $paths['large'], 'variants' => $paths, 'mime' => 'image/webp',
            'width' => $result['width'], 'height' => $result['height'], 'size_bytes' => $size,
            'phash' => $result['phash'], 'duplicate_of_media_id' => $dupe,
        ]);

        // First ready image becomes the thumbnail.
        if (! PropertyMedia::where('property_id', $media->property_id)->where('is_thumbnail', true)->exists()) {
            $media->update(['is_thumbnail' => true]);
        }
    }
}
