<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('submitter_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('property_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('status', ['pending_review', 'verified', 'rejected', 'revoked'])->default('pending_review');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
            $table->index(['submitter_id', 'id']);
            $table->index(['status', 'id']);
        });
        foreach (['user_id', 'organization_id', 'property_id'] as $subject) {
            DB::statement("CREATE UNIQUE INDEX verification_active_$subject ON verification_requests ($subject) WHERE status IN ('pending_review','verified')");
        }
        $this->check('verification_requests', 'verification_subject', '(CASE WHEN user_id IS NULL THEN 0 ELSE 1 END
            + CASE WHEN organization_id IS NULL THEN 0 ELSE 1 END + CASE WHEN property_id IS NULL THEN 0 ELSE 1 END) = 1
            AND (user_id IS NULL OR user_id = submitter_id)', ['user_id', 'organization_id', 'property_id', 'submitter_id']);

        Schema::create('verification_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('verification_request_id')->constrained()->restrictOnDelete();
            $table->string('path')->unique();
            $table->string('mime', 64);
            $table->unsignedInteger('size');
            $table->index('verification_request_id');
        });
        Schema::create('listing_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->enum('reason', ['fraud', 'misleading_information', 'duplicate_listing', 'inappropriate_content', 'incorrect_price', 'unavailable_property', 'other']);
            $table->text('description')->nullable();
            $table->enum('status', ['open', 'under_review', 'resolved', 'dismissed'])->default('open');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('decision_reason')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
            $table->index(['reporter_id', 'id']);
            $table->index(['status', 'id']);
        });
        DB::statement("CREATE UNIQUE INDEX listing_reports_one_open ON listing_reports (reporter_id,listing_id) WHERE status IN ('open','under_review')");
        Schema::create('trust_audit_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->enum('subject_type', ['verification', 'report']);
            $table->unsignedBigInteger('subject_id');
            $table->string('from_status', 32);
            $table->string('to_status', 32);
            $table->timestampTz('created_at');
            $table->index(['subject_type', 'subject_id', 'id']);
        });
        Schema::create('marketplace_notification_events', function (Blueprint $table): void {
            $table->id();
            $table->string('event_key', 150)->unique();
            $table->string('type', 64);
            $table->unsignedBigInteger('subject_id');
            $table->string('transition', 32);
            $table->string('cycle', 32)->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('queued_at')->nullable();
            $table->timestampTz('processed_at')->nullable();
            $table->index(['processed_at', 'queued_at', 'id']);
        });
        Schema::create('marketplace_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('marketplace_notification_events')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('emailed_at')->nullable();
            $table->unique(['user_id', 'event_id']);
            $table->index(['user_id', 'read_at', 'id']);
            $table->index(['user_id', 'id']);
        });
    }

    private function check(string $table, string $name, string $condition, array $columns): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE $table ADD CONSTRAINT $name CHECK ($condition)");

            return;
        }

        $expression = preg_replace('/\b('.implode('|', $columns).')\b/', 'NEW.$1', $condition);
        foreach (['insert', 'update'] as $operation) {
            DB::unprepared("CREATE TRIGGER {$name}_{$operation} BEFORE $operation ON $table WHEN NOT ($expression)
                BEGIN SELECT RAISE(ABORT, '$name'); END");
        }
    }

    public function down(): void
    {
        foreach (['marketplace_notifications', 'marketplace_notification_events', 'trust_audit_entries', 'listing_reports', 'verification_documents', 'verification_requests'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
