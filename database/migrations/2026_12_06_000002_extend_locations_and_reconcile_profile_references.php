<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->string('governorate')->nullable()->change();
            $table->string('city')->nullable()->change();
            $table->string('district')->nullable()->change();
            $table->foreignId('country_id')->nullable()->constrained()->restrictOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->string('parent_location_type', 16)->nullable();
            $table->enum('location_type', ['country', 'governorate', 'city', 'district'])->nullable();
            $table->string('code', 96)->nullable()->unique();
            $table->string('name_ar')->nullable();
            $table->string('name_en')->nullable();
            $table->boolean('requires_client_confirmation')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->unique(['id', 'country_id', 'location_type'], 'locations_parent_identity');
            $table->index(['country_id', 'is_active', 'sort_order', 'code'], 'locations_country_order');
            $table->index(['parent_id', 'is_active', 'sort_order', 'code'], 'locations_parent_order');
            $table->index(['is_active', 'sort_order', 'code'], 'locations_public_order');
        });

        Schema::table('locations', function (Blueprint $table): void {
            $table->foreign(['parent_id', 'country_id', 'parent_location_type'], 'locations_parent_fk')
                ->references(['id', 'country_id', 'location_type'])->on('locations')->restrictOnDelete();
        });

        DB::statement("CREATE UNIQUE INDEX locations_country_root ON locations (country_id) WHERE location_type = 'country'");
        $this->constrainHierarchy();

        Schema::table('user_profiles', function (Blueprint $table): void {
            $table->renameColumn('country_id', 'legacy_country_id');
            $table->renameColumn('residence_location_id', 'legacy_residence_location_id');
            $table->renameColumn('preferred_currency_id', 'legacy_preferred_currency_id');
        });

        Schema::table('user_profiles', function (Blueprint $table): void {
            $table->foreignId('country_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignUuid('residence_location_id')->nullable()->index()->constrained('locations')->restrictOnDelete();
            $table->foreignId('preferred_currency_id')->nullable()->index()->constrained('currencies')->restrictOnDelete();
        });
    }

    private function constrainHierarchy(): void
    {
        $check = <<<'SQL'
            (
                location_type IS NULL AND code IS NULL AND name_ar IS NULL AND name_en IS NULL
                AND country_id IS NULL AND parent_id IS NULL AND parent_location_type IS NULL
                AND governorate IS NOT NULL AND city IS NOT NULL AND district IS NOT NULL
            ) OR (
                location_type IS NOT NULL AND code IS NOT NULL AND name_ar IS NOT NULL AND name_en IS NOT NULL
                AND country_id IS NOT NULL AND (
                    (location_type = 'country' AND parent_id IS NULL AND parent_location_type IS NULL)
                    OR (
                        parent_id IS NOT NULL AND parent_location_type IS NOT NULL AND (
                            (location_type = 'governorate' AND parent_location_type = 'country')
                            OR (location_type = 'city' AND parent_location_type = 'governorate')
                            OR (location_type = 'district' AND parent_location_type = 'city')
                        )
                    )
                )
            )
            SQL;

        if (DB::getDriverName() === 'sqlite') {
            $check = preg_replace('/\b(location_type|code|name_ar|name_en|country_id|parent_id|parent_location_type|governorate|city|district)(?!\x27)\b/', 'NEW.$1', $check);

            foreach (['insert', 'update'] as $operation) {
                DB::unprepared("CREATE TRIGGER locations_hierarchy_{$operation} BEFORE {$operation} ON locations
                    WHEN NOT ({$check}) BEGIN SELECT RAISE(ABORT, 'locations_hierarchy'); END");
            }

            return;
        }

        DB::statement("ALTER TABLE locations ADD CONSTRAINT locations_hierarchy CHECK ({$check})");
    }

    public function down(): void
    {
        throw new LogicException('Use a forward migration to preserve location hierarchy and profile reference data.');
    }
};
