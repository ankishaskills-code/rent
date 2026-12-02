<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = ['code', 'type', 'value', 'max_discount', 'plan_codes', 'max_uses', 'per_user_limit',
        'valid_from', 'valid_until', 'is_active'];

    protected function casts(): array
    {
        return ['plan_codes' => 'array', 'valid_from' => 'datetime', 'valid_until' => 'datetime', 'is_active' => 'boolean'];
    }

    protected function setCodeAttribute(string $v): void
    {
        $this->attributes['code'] = strtoupper(trim($v));
    }
}
