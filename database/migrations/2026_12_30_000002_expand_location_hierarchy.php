<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TYPES = [
        'country', 'governorate', 'district', 'subdistrict', 'city',
        'town', 'village', 'neighborhood', 'locality',
    ];

    public function up(): void
    {
        // SQLite rebuilds the table for change(), removing the old inline enum check.
        // Drop the legacy partial index before the rebuild so it cannot be copied as a full unique index.
        DB::statement('DROP INDEX IF EXISTS locations_country_root');
        if (DB::getDriverName() === 'pgsql') {
            // PostgreSQL cannot change a column while its inline enum check is still attached.
            // The hierarchy constraint is recreated below after the type has been widened.
            DB::statement('ALTER TABLE locations DROP CONSTRAINT IF EXISTS locations_location_type_check');
        }
        Schema::table('locations', function (Blueprint $table): void {
            // Laravel's PostgreSQL grammar cannot emit a valid CHECK clause while
            // changing an enum column. Use varchar on PostgreSQL and recreate the
            // complete hierarchy constraint below.
            if (DB::getDriverName() === 'pgsql') {
                $table->string('location_type', 32)->nullable()->change();
            } else {
                $table->enum('location_type', self::TYPES)->nullable()->change();
            }
            $table->string('parent_location_type', 32)->nullable()->change();
        });

        // SQLite's rebuild also drops composite indexes that are required by the self-FK.
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS locations_parent_identity ON locations (id, country_id, location_type)');
        DB::statement('CREATE INDEX IF NOT EXISTS locations_parent_order ON locations (parent_id, is_active, sort_order, code)');
        DB::statement('CREATE INDEX IF NOT EXISTS locations_public_order ON locations (is_active, sort_order, code)');

        // SQLite's table rebuild can lose the predicate on the original partial index.
        DB::statement('DROP INDEX IF EXISTS locations_country_root');
        DB::statement("CREATE UNIQUE INDEX locations_country_root ON locations (country_id) WHERE location_type = 'country'");

        if (DB::getDriverName() === 'pgsql') {
            // PostgreSQL implements Laravel enums as an inline check constraint.
            DB::statement('ALTER TABLE locations DROP CONSTRAINT IF EXISTS locations_location_type_check');
            DB::statement('ALTER TABLE locations ALTER COLUMN location_type TYPE varchar(32) USING location_type::text');
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS locations_hierarchy_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS locations_hierarchy_update');
            $check = $this->hierarchyCheck('NEW.');
            DB::unprepared("CREATE TRIGGER locations_hierarchy_insert BEFORE INSERT ON locations
                WHEN NOT ({$check}) BEGIN SELECT RAISE(ABORT, 'locations_hierarchy'); END");
            DB::unprepared("CREATE TRIGGER locations_hierarchy_update BEFORE UPDATE ON locations
                WHEN NOT ({$check}) BEGIN SELECT RAISE(ABORT, 'locations_hierarchy'); END");

            return;
        }

        DB::statement('ALTER TABLE locations DROP CONSTRAINT IF EXISTS locations_hierarchy');
        DB::statement("ALTER TABLE locations ADD CONSTRAINT locations_hierarchy CHECK ({$this->hierarchyCheck()})");
    }

    private function hierarchyCheck(string $prefix = ''): string
    {
        return sprintf(
            "(
                %1\$slocation_type IS NULL AND %1\$scode IS NULL AND %1\$sname_ar IS NULL AND %1\$sname_en IS NULL
                AND %1\$scountry_id IS NULL AND %1\$sparent_id IS NULL AND %1\$sparent_location_type IS NULL
                AND %1\$sgovernorate IS NOT NULL AND %1\$scity IS NOT NULL AND %1\$sdistrict IS NOT NULL
            ) OR (
                %1\$slocation_type IS NOT NULL AND %1\$scode IS NOT NULL AND %1\$sname_ar IS NOT NULL AND %1\$sname_en IS NOT NULL
                AND %1\$scountry_id IS NOT NULL AND (
                    (%1\$slocation_type = 'country' AND %1\$sparent_id IS NULL AND %1\$sparent_location_type IS NULL)
                    OR (
                        %1\$sparent_id IS NOT NULL AND %1\$sparent_location_type IS NOT NULL AND (
                            (%1\$slocation_type = 'governorate' AND %1\$sparent_location_type = 'country')
                            OR (%1\$slocation_type = 'district' AND %1\$sparent_location_type = 'governorate')
                            OR (%1\$slocation_type = 'district' AND %1\$sparent_location_type = 'city')
                            OR (%1\$slocation_type = 'subdistrict' AND %1\$sparent_location_type = 'district')
                            OR (%1\$slocation_type = 'city' AND %1\$sparent_location_type IN ('governorate', 'subdistrict'))
                            OR (%1\$slocation_type IN ('town', 'village', 'neighborhood', 'locality') AND %1\$sparent_location_type IN ('subdistrict', 'city', 'town', 'village'))
                        )
                    )
                )
            )",
            $prefix,
        );
    }

    public function down(): void
    {
        throw new LogicException('Use a forward migration to preserve imported geographic records.');
    }
};
