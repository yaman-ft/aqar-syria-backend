<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->text('app_authentication_secret')->nullable());
        Schema::create('catalog_admin_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('catalog', 64);
            $table->string('record_key', 36);
            $table->string('action', 32);
            $table->timestampTz('created_at');
        });
        Schema::create('account_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('from_status', 32);
            $table->string('to_status', 32);
            $table->string('reason', 500);
            $table->timestampTz('created_at');
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_admin_history');
        Schema::dropIfExists('account_status_history');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('app_authentication_secret'));
    }
};
