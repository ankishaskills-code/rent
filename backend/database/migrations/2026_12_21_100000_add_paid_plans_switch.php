<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/** Launch switch: paid plans start switched off, so everything is free until an admin turns them on. */
return new class extends Migration
{
    public function up(): void
    {
        Setting::firstOrCreate(['key' => 'paid_plans_enabled'], ['group' => 'billing', 'value' => false, 'is_public' => true]);
    }

    public function down(): void
    {
        Setting::where('key', 'paid_plans_enabled')->delete();
    }
};
