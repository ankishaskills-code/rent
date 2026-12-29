<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Numbers staff contact one by one on WhatsApp (owner outreach), with where they stand. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outreach_contacts', function (Blueprint $t) {
            $t->id();
            $t->string('phone', 15)->unique();
            $t->string('name', 80)->nullable();
            $t->string('source', 80)->nullable();
            // new → messaged → replied / interested / listed, or not_interested / do_not_contact / invalid
            $t->string('status', 20)->default('new')->index();
            $t->timestamp('messaged_at')->nullable()->index();
            $t->foreignId('messaged_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outreach_contacts');
    }
};
