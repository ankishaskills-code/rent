<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SeoMeta extends Model
{
    protected $table = 'seo_meta';

    protected $fillable = ['path', 'title', 'description', 'canonical', 'og_image', 'intro_html', 'noindex'];

    protected function casts(): array
    {
        return ['noindex' => 'boolean'];
    }
}
