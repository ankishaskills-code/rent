<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Suggestion box: visitors can send a suggestion without a phone number, with an optional 1–5 rating and where it was sent from. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $t) {
            $t->string('name', 80)->nullable()->change();
            $t->string('phone', 15)->nullable()->change();
            $t->unsignedTinyInteger('rating')->nullable()->after('message');
            $t->string('source', 20)->nullable()->after('rating');
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $t) {
            $t->dropColumn(['rating', 'source']);
        });
    }
};
