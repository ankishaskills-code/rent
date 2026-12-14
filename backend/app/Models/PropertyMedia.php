<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PropertyMedia extends Model
{
    protected $table = 'property_media';

    protected $fillable = ['property_id', 'type', 'status', 'disk', 'path', 'mime', 'width', 'height', 'variants',
        'size_bytes', 'phash', 'duplicate_of_media_id', 'is_thumbnail', 'sort', 'room_type', 'caption'];

    protected function casts(): array
    {
        return ['variants' => 'array', 'is_thumbnail' => 'boolean'];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** Public URLs for each ready variant. Never exposes the temporary upload. */
    public function urls(): ?array
    {
        if ($this->status !== 'ready') {
            return null;
        }
        $disk = Storage::disk($this->disk);

        if ($this->type === 'video') {
            return ['video' => $disk->url($this->path)];
        }

        return collect($this->variants ?? [])->map(fn ($p) => $disk->url($p))->all();
    }
}
