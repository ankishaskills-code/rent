<?php

use App\Support\HindiNames;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Hindi names for amenities and property sub-types, only where an admin hasn't set one. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (HindiNames::AMENITIES as $slug => $hi) {
            DB::table('amenities')->where('slug', $slug)->where(fn ($q) => $q->whereNull('name_hi')->orWhere('name_hi', ''))->update(['name_hi' => $hi]);
        }
        foreach (HindiNames::CATEGORIES as $slug => $hi) {
            DB::table('property_categories')->where('slug', $slug)->where(fn ($q) => $q->whereNull('name_hi')->orWhere('name_hi', ''))->update(['name_hi' => $hi]);
        }
        foreach (['meta.amenities', 'meta.amenities.v2', 'meta.categories'] as $k) {
            Cache::forget($k);
        }
    }

    public function down(): void {}
};
