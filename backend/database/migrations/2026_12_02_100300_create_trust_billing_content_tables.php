<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---------- Trust & safety ----------
        Schema::create('verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 20); // identity|ownership|authorisation
            $table->string('document_type', 40)->nullable(); // aadhaar|pan|passport|electricity_bill|sale_deed|...
            $table->string('document_path')->nullable(); // private disk, encrypted at rest
            $table->string('document_last4', 4)->nullable(); // never store full ID numbers
            $table->string('status', 16)->default('pending'); // not_submitted|pending|verified|rejected|expired
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'type', 'status']);
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->morphs('reportable'); // property|user|roommate_profile|message
            $table->string('reason', 30); // fake|duplicate|wrong_info|already_rented|spam|abuse|fraud|other
            $table->text('details')->nullable();
            $table->string('status', 16)->default('open'); // open|reviewing|resolved|dismissed
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        // ---------- Billing ----------
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique(); // free|premium_listing|featured_listing|business
            $table->string('name');
            $table->string('scope', 12); // listing|account
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price'); // paise, GST-exclusive
            $table->unsignedSmallInteger('duration_days');
            $table->unsignedSmallInteger('max_active_listings')->nullable(); // null = unlimited
            $table->unsignedTinyInteger('max_photos')->default(5);
            $table->boolean('allow_video')->default(false);
            $table->boolean('is_premium_badge')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->unsignedTinyInteger('priority_weight')->default(0);
            $table->boolean('has_analytics')->default(false);
            $table->boolean('has_lead_management')->default(false);
            $table->json('features')->nullable(); // marketing bullet list
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('type', 8); // flat|percent
            $table->unsignedBigInteger('value'); // paise for flat, basis points*100 for percent (e.g. 10% = 10)
            $table->unsignedBigInteger('max_discount')->nullable();
            $table->json('plan_codes')->nullable(); // restrict to plans
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedSmallInteger('per_user_limit')->default(1);
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('pending'); // pending|active|expired|cancelled|failed
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('expiry_notified_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'ends_at']);
            $table->index(['user_id', 'status']);
            $table->index(['property_id', 'status']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway', 16)->default('razorpay');
            $table->string('gateway_order_id', 64)->unique();
            $table->string('gateway_payment_id', 64)->nullable()->unique();
            $table->unsignedBigInteger('amount_subtotal');
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('tax')->default(0);
            $table->unsignedBigInteger('amount_total');
            $table->char('currency', 3)->default('INR');
            $table->string('status', 12)->default('created'); // created|authorized|captured|failed|refunded
            $table->string('failure_reason')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('discount');
            $table->timestamps();
            $table->index(['coupon_id', 'user_id']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 16);
            $table->string('event_id', 100);
            $table->string('event', 60);
            $table->boolean('signature_valid');
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->string('error')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'event_id']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('number', 30)->unique(); // e.g. RM/2026-27/000001
            $table->string('billing_name');
            $table->string('billing_gstin', 15)->nullable();
            $table->string('billing_address', 500)->nullable();
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('tax');
            $table->unsignedBigInteger('total');
            $table->string('pdf_path')->nullable();
            $table->date('issued_on');
            $table->timestamps();
        });

        // ---------- Notifications ----------
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('event', 40);
            $table->string('channel', 12); // push|email|sms|whatsapp|in_app
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'event', 'channel']);
        });

        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 255)->unique();
            $table->string('platform', 10); // android|ios|web
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // ---------- Content / settings ----------
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('image_path');
            $table->string('link_url')->nullable();
            $table->string('placement', 20)->default('home'); // home|search|app_home
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['placement', 'is_active']);
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique(); // about|terms|privacy|refund|safety|contact
            $table->string('title');
            $table->longText('body');
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 300)->nullable();
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        Schema::create('seo_meta', function (Blueprint $table) {
            $table->id();
            $table->string('path')->unique(); // e.g. /lakhimpur-kheri/pg-for-boys
            $table->string('title');
            $table->string('description', 300)->nullable();
            $table->string('canonical')->nullable();
            $table->string('og_image')->nullable();
            $table->text('intro_html')->nullable();
            $table->boolean('noindex')->default(false);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 30)->default('general');
            $table->string('key', 80)->unique();
            $table->json('value')->nullable();
            $table->boolean('is_public')->default(false); // exposed to web/app config endpoint
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60);
            $table->nullableMorphs('subject');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['action', 'created_at']);
            $table->index(['actor_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'settings', 'seo_meta', 'pages', 'banners', 'device_tokens',
            'notification_preferences', 'notifications', 'invoices', 'webhook_events', 'coupon_redemptions',
            'payments', 'subscriptions', 'coupons', 'subscription_plans', 'reports', 'verifications'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
