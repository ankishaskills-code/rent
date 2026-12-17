<?php

use Database\Seeders\PageSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each page gets a full Hindi version, shown when the site is in Hindi (no more half-English pages). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->string('title_hi')->nullable()->after('title');
            $table->longText('body_hi')->nullable()->after('body');
            $table->string('meta_title_hi')->nullable()->after('meta_title');
            $table->string('meta_description_hi', 300)->nullable()->after('meta_description');
        });
        (new PageSeeder)->run();
    }

    public function down(): void
    {
        Schema::table('pages', fn (Blueprint $table) => $table->dropColumn(['title_hi', 'body_hi', 'meta_title_hi', 'meta_description_hi']));
    }
};
