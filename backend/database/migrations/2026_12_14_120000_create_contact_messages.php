<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** "Contact us" form messages (read in the admin panel) and the public support WhatsApp number. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 80);
            $t->string('phone', 15);
            $t->string('email', 120)->nullable();
            $t->string('topic', 20);
            $t->text('message');
            $t->string('status', 10)->default('new'); // new | done
            $t->string('reply_note', 500)->nullable();
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('handled_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });

        if (! DB::table('settings')->where('key', 'support_whatsapp')->exists()) {
            DB::table('settings')->insert([
                'key' => 'support_whatsapp', 'group' => 'general', 'value' => json_encode('919839099630'), 'is_public' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Cache::forget('settings.all');
        Cache::forget('meta.config');
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
        DB::table('settings')->where('key', 'support_whatsapp')->delete();
        Cache::forget('settings.all');
        Cache::forget('meta.config');
    }
};
