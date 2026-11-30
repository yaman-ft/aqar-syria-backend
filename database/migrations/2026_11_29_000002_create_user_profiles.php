<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('avatar_path')->nullable();
            $table->text('bio')->nullable();
            $table->foreignId('country_id')->nullable();
            $table->foreignId('residence_location_id')->nullable();
            $table->string('whatsapp_number', 32)->nullable();
            $table->string('preferred_contact_method')->nullable();
            $table->string('preferred_language', 10)->default('ar');
            $table->foreignId('preferred_currency_id')->nullable();
            $table->timestamp('onboarding_completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_profiles');
    }
};
