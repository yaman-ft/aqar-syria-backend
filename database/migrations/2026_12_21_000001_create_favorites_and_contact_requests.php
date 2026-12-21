<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_favorites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained()->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['user_id', 'listing_id']);
            $table->index(['user_id', 'id']);
        });

        Schema::create('contact_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('seeker_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('status', ['new', 'contacted', 'closed'])->default('new');
            $table->text('message');
            $table->enum('contact_method', ['email']);
            $table->text('shared_contact');
            $table->timestampTz('consented_at');
            $table->timestampsTz();
            $table->index(['seeker_id', 'id']);
            $table->index(['recipient_user_id', 'id']);
            $table->index(['organization_id', 'id']);
            $table->index(['listing_id', 'seeker_id', 'id']);
            $table->foreign(['listing_id', 'organization_id'])->references(['id', 'organization_id'])->on('listings');
        });

        DB::statement("CREATE UNIQUE INDEX contact_requests_one_open ON contact_requests (seeker_id, listing_id) WHERE status IN ('new', 'contacted')");
        $condition = '((recipient_user_id IS NOT NULL AND organization_id IS NULL AND recipient_user_id <> seeker_id)
            OR (recipient_user_id IS NULL AND organization_id IS NOT NULL))';
        if (DB::getDriverName() === 'sqlite') {
            $expression = preg_replace('/\b(recipient_user_id|organization_id|seeker_id)\b/', 'NEW.$1', $condition);
            foreach (['insert', 'update'] as $operation) {
                DB::unprepared("CREATE TRIGGER contact_recipient_{$operation} BEFORE {$operation} ON contact_requests
                    WHEN NOT ($expression) BEGIN SELECT RAISE(ABORT, 'contact_recipient'); END");
            }
        } else {
            DB::statement("ALTER TABLE contact_requests ADD CONSTRAINT contact_recipient CHECK ($condition)");
        }

        Schema::create('contact_request_status_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->enum('from_status', ['new', 'contacted'])->nullable();
            $table->enum('to_status', ['new', 'contacted', 'closed']);
            $table->timestampTz('created_at');
            $table->index(['contact_request_id', 'id']);
        });

        Schema::create('contact_request_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestampTz('created_at');
            $table->index(['contact_request_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['contact_request_notes', 'contact_request_status_changes', 'contact_requests', 'listing_favorites'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
