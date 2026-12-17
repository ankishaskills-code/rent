<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $fillable = ['slug', 'title', 'body', 'meta_title', 'meta_description', 'title_hi', 'body_hi', 'meta_title_hi', 'meta_description_hi', 'is_published'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }
}
