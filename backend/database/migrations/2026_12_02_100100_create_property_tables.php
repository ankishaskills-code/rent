<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('property_categories')->restrictOnDelete();
            $table->string('group', 16)->index(); // home|flat|room|pg|hostel|roommate|coliving
            $table->string('name');
            $table->string('name_hi')->nullable();
            $table->string('slug')->unique();
            $table->string('icon')->nullable();
            $table->json('field_schema')->nullable(); // which listing fields apply / are required
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('amenities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_hi')->nullable();
            $table->string('slug')->unique();
            $table->string('icon')->nullable();
            $table->string('group', 20)->default('general'); // general|safety|kitchen|room|building
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained('property_categories')->restrictOnDelete();
            $table->foreignId('city_id')->constrained()->restrictOnDelete();
            $table->foreignId('locality_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->string('slug', 180);
            $table->text('description')->nullable();
            $table->string('address', 500)->nullable();   // private until enquiry/contact rules allow
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            // money in paise
            $table->unsignedBigInteger('rent');
            $table->unsignedBigInteger('deposit')->default(0);
            $table->unsignedBigInteger('maintenance')->default(0);
            $table->date('available_from')->nullable();
            $table->string('furnishing', 16)->nullable(); // unfurnished|semi|full
            $table->unsignedTinyInteger('bedrooms')->nullable();
            $table->unsignedTinyInteger('bathrooms')->nullable();
            $table->smallInteger('floor')->nullable();
            $table->unsignedSmallInteger('total_floors')->nullable();
            $table->unsignedInteger('area_sqft')->nullable();
            $table->string('parking', 16)->nullable(); // none|bike|car|both
            $table->string('water_supply', 20)->nullable();
            $table->boolean('power_backup')->default(false);
            $table->boolean('electricity_included')->default(false);
            $table->string('gender_pref', 8)->default('any'); // male|female|any
            $table->string('tenant_pref', 10)->default('any'); // family|bachelor|any
            $table->boolean('food_available')->default(false);
            $table->text('rules')->nullable();
            $table->string('contact_pref', 16)->default('chat'); // chat|call|whatsapp|all
            $table->string('status', 16)->default('draft'); // draft|pending|active|paused|rented|rejected|expired|suspended
            $table->string('rejection_reason')->nullable();
            $table->boolean('is_premium')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->timestamp('featured_until')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('saves_count')->default(0);
            $table->unsignedInteger('enquiries_count')->default(0);
            $table->char('dedupe_hash', 64)->nullable()->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['city_id', 'status', 'category_id', 'rent']);
            $table->index(['locality_id', 'status', 'rent']);
            $table->index(['status', 'is_featured', 'published_at']);
            $table->index(['user_id', 'status']);
            $table->index(['status', 'expires_at']);
            $table->fullText(['title', 'description']);
        });

        Schema::create('property_amenity', function (Blueprint $table) {
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('amenity_id')->constrained()->restrictOnDelete();
            $table->primary(['property_id', 'amenity_id']);
            $table->index('amenity_id');
        });

        Schema::create('property_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('type', 8)->default('image'); // image|video
            $table->string('disk', 20)->default('public');
            $table->string('path');
            $table->json('variants')->nullable(); // thumb/medium/large webp paths
            $table->unsignedInteger('size_bytes')->nullable();
            $table->char('phash', 16)->nullable()->index(); // perceptual hash for duplicate detection
            $table->boolean('is_thumbnail')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['property_id', 'sort']);
        });

        Schema::create('pg_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('label', 50);
            $table->unsignedTinyInteger('sharing'); // beds per room
            $table->unsignedSmallInteger('total_rooms')->default(1);
            $table->unsignedSmallInteger('total_beds');
            $table->unsignedSmallInteger('occupied_beds')->default(0);
            $table->unsignedBigInteger('rent_per_bed'); // paise
            $table->unsignedBigInteger('food_charges')->default(0); // paise / month
            $table->boolean('ac')->default(false);
            $table->boolean('attached_bathroom')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['property_id', 'label']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pg_rooms');
        Schema::dropIfExists('property_media');
        Schema::dropIfExists('property_amenity');
        Schema::dropIfExists('properties');
        Schema::dropIfExists('amenities');
        Schema::dropIfExists('property_categories');
    }
};
