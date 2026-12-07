<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->string('registration_number', 100)->nullable();
            $table->string('license_number', 100)->nullable();
            $table->unsignedSmallInteger('established_year')->nullable();
            $table->string('logo_url', 2048)->nullable();
            $table->string('cover_image_url', 2048)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('whatsapp', 32)->nullable();
            $table->string('website_url', 2048)->nullable();
            $table->jsonb('social_links')->nullable();
            $table->foreignUuid('location_id')->nullable()->index()->constrained('locations')->restrictOnDelete();
            $table->string('address', 500)->nullable();
            $table->jsonb('working_hours')->nullable();
            $table->string('verification_status', 32)->default('unverified');
            $table->timestamp('application_submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('rejection_reason')->nullable();

            $table->index(['created_by', 'application_submitted_at']);
            $table->index(['status', 'application_submitted_at']);
        });

        Schema::table('organization_members', function (Blueprint $table): void {
            $table->unique(['id', 'organization_id'], 'organization_members_invitation_identity');
            $table->index(['user_id', 'membership_status']);
            $table->index(['organization_id', 'membership_status']);
        });

        Schema::create('organization_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('invited_by_membership_id');
            $table->string('email');
            $table->char('token_hash', 64)->unique();
            $table->enum('status', ['pending', 'accepted', 'rejected', 'revoked'])->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->foreign(['invited_by_membership_id', 'organization_id'], 'organization_invitations_inviter_fk')
                ->references(['id', 'organization_id'])->on('organization_members')->restrictOnDelete();
            $table->index(['invited_by_membership_id', 'organization_id'], 'organization_invitations_inviter_index');
            $table->index(['organization_id', 'id']);
        });

        DB::statement("CREATE UNIQUE INDEX organization_invitations_one_pending
            ON organization_invitations (organization_id, email) WHERE status = 'pending'");
    }

    public function down(): void
    {
        throw new LogicException('Use a forward migration to preserve organization profiles, decisions and invitations.');
    }
};
