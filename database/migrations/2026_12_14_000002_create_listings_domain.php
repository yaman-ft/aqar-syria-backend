<?php

use App\Enums\ListingStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreign(['property_id', 'organization_id'])->references(['id', 'organization_id'])->on('properties');
            $table->string('title', 160);
            $table->string('slug')->unique();
            $table->text('description');
            $table->enum('purpose', ['sale', 'rent']);
            $table->string('advertiser_relationship', 100);
            $table->decimal('price', 14, 2);
            $table->foreignId('currency_id')->constrained()->restrictOnDelete();
            $table->boolean('is_negotiable')->default(false);
            $table->string('rental_period', 50)->nullable();
            $table->decimal('security_deposit', 14, 2)->nullable();
            $table->string('payment_method', 100)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('contact_whatsapp', 40)->nullable();
            $table->enum('publication_status', array_column(ListingStatus::cases(), 'value'))->default('draft');
            foreach (['submitted_at', 'approved_at', 'published_at', 'expires_at', 'expired_at', 'last_renewed_at', 'closed_at'] as $name) {
                $table->timestampTz($name, 6)->nullable();
            }
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('renewal_count')->default(0);
            $table->string('closed_reason', 500)->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->unique(['id', 'organization_id']);
            $table->index(['publication_status', 'expires_at', 'id']);
            $table->index(['property_id', 'publication_status']);
            $table->index(['organization_id', 'id']);
        });
        $this->constrainListings();

        Schema::create('listing_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->enum('decision', ['approved', 'rejected', 'suspended']);
            $table->string('reason', 500);
            $table->timestampTz('reviewed_at', 6);
            $table->index(['listing_id', 'id']);
        });

        Schema::create('listing_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->restrictOnDelete();
            $table->string('old_status')->nullable();
            $table->string('new_status');
            $table->string('reason', 500)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('changed_at', 6);
            $table->index(['listing_id', 'id']);
        });

        Schema::create('listing_price_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->restrictOnDelete();
            $table->decimal('old_price', 14, 2);
            $table->decimal('new_price', 14, 2);
            $table->foreignId('old_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('new_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('changed_at', 6);
            $table->index(['listing_id', 'id']);
        });

        Schema::create('listing_renewals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('previous_expires_at', 6);
            $table->timestampTz('new_expires_at', 6)->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled']);
            $table->string('reason', 500)->nullable();
            $table->timestampTz('requested_at', 6);
            $table->timestampTz('reviewed_at', 6)->nullable();
            $table->index(['listing_id', 'id']);
        });
        DB::statement("CREATE UNIQUE INDEX listing_renewals_one_pending ON listing_renewals (listing_id) WHERE status = 'pending'");

        Schema::create('listing_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('organization_member_id');
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('assigned_at', 6);
            $table->timestampTz('unassigned_at', 6)->nullable();
            $table->index(['listing_id', 'id']);
            $table->foreign(['listing_id', 'organization_id'])->references(['id', 'organization_id'])->on('listings');
            $table->foreign(['organization_member_id', 'organization_id'], 'listing_assignment_membership_fk')
                ->references(['id', 'organization_id'])->on('organization_members');
        });
        DB::statement('CREATE UNIQUE INDEX listing_assignments_one_active ON listing_assignments (listing_id, organization_member_id) WHERE unassigned_at IS NULL');
    }

    public function down(): void
    {
        throw new LogicException('Use a forward migration to preserve listings and moderation history.');
    }

    private function constrainListings(): void
    {
        $check = "price > 0 AND (security_deposit IS NULL OR security_deposit >= 0)
            AND (publication_status <> 'published' OR (
                published_at IS NOT NULL AND approved_at IS NOT NULL AND approved_by IS NOT NULL
                AND expires_at IS NOT NULL AND expires_at > published_at
            ))";

        if (DB::getDriverName() === 'sqlite') {
            $expression = preg_replace('/\b(price|security_deposit|publication_status|published_at|approved_at|approved_by|expires_at)\b/', 'NEW.$1', $check);
            foreach (['insert', 'update'] as $event) {
                DB::unprepared("CREATE TRIGGER listings_publication_{$event} BEFORE {$event} ON listings
                    WHEN NOT ({$expression}) BEGIN SELECT RAISE(ABORT, 'listings_publication'); END");
            }

            return;
        }

        DB::statement("ALTER TABLE listings ADD CONSTRAINT listings_publication CHECK ({$check}
            AND (publication_status <> 'published' OR expires_at = published_at + INTERVAL '360 hours'))");
    }
};
