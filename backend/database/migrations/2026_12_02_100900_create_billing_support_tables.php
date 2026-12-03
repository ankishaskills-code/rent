<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gap-free invoice numbering per financial year (GST requires a consecutive series).
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->string('series', 20)->primary(); // e.g. RM/2026-27
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('place_of_supply', 2)->nullable()->after('billing_address'); // state code
            $table->unsignedBigInteger('cgst')->default(0)->after('tax');
            $table->unsignedBigInteger('sgst')->default(0)->after('cgst');
            $table->unsignedBigInteger('igst')->default(0)->after('sgst');
            $table->string('description')->nullable()->after('billing_name');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('refund_id', 64)->nullable()->after('gateway_payment_id');
            $table->timestamp('refunded_at')->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn(['refund_id', 'refunded_at']));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['place_of_supply', 'cgst', 'sgst', 'igst', 'description']));
        Schema::dropIfExists('invoice_sequences');
    }
};
