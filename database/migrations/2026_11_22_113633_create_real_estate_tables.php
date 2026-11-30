<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users', 'uuid')->cascadeOnDelete();
            $table->string('license_number')->unique();
            $table->boolean('verified_badge')->default(false);
            $table->timestamps();
        });

        Schema::create('agents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('developers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users', 'uuid')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('governorate');
            $table->string('city');
            $table->string('district');
            $table->unique(['governorate', 'city', 'district']);
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('developer_id')->constrained('developers')->cascadeOnDelete();
            $table->string('name');
            $table->json('boundary')->nullable();
            $table->timestamps();
        });

        Schema::create('project_phases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('properties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('owner_id')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignUuid('location_id')->constrained('locations')->restrictOnDelete();
            $table->string('title');
            $table->text('description');
            $table->decimal('price', 16, 2);
            $table->decimal('area', 12, 2);
            $table->unsignedSmallInteger('rooms')->nullable();
            $table->unsignedSmallInteger('age')->nullable();
            $table->enum('type', ['sale', 'rent']);
            $table->json('location');
            $table->enum('status', ['draft', 'pending_review', 'rejected', 'published', 'featured', 'reserved', 'sold', 'expired', 'archived'])->default('draft');
            $table->boolean('is_featured')->storedAs("status = 'featured'");
            $table->decimal('ai_estimated_price', 16, 2)->nullable();
            $table->index(['location_id', 'status', 'type', 'price']);
            $table->timestamps();
        });

        Schema::create('payment_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->unsignedSmallInteger('installments');
            $table->decimal('down_payment', 16, 2);
            $table->date('start_date');
            $table->timestamps();
        });

        Schema::create('media', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('property_id')->nullable()->constrained('properties')->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained('projects')->cascadeOnDelete();
            $table->text('url');
            $table->enum('type', ['image', 'video', 'tour_360']);
            $table->decimal('duration', 10, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('favorites', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('property_id')->constrained('properties')->cascadeOnDelete();
            $table->primary(['user_id', 'property_id']);
            $table->timestamps();
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('property_id')->constrained('properties')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->boolean('is_reported')->default(false);
            $table->unique(['user_id', 'property_id']);
            $table->timestamps();
        });

        Schema::create('smart_alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->json('criteria');
            $table->enum('channel', ['push', 'whatsapp']);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users', 'uuid')->cascadeOnDelete();
            $table->foreignUuid('smart_alert_id')->nullable()->constrained('smart_alerts')->nullOnDelete();
            $table->text('message');
            $table->enum('channel', ['push', 'whatsapp']);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('smart_alerts');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('media');
        Schema::dropIfExists('payment_plans');
        Schema::dropIfExists('properties');
        Schema::dropIfExists('project_phases');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('developers');
        Schema::dropIfExists('agents');
        Schema::dropIfExists('companies');
    }
};
