<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite table rebuilds can omit indexes copied from the previous table. The
        // composite unique index is required by locations_parent_fk to avoid a
        // foreign-key mismatch before the first imported child is inserted.
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS locations_parent_identity ON locations (id, country_id, location_type)');
        DB::statement('CREATE INDEX IF NOT EXISTS locations_parent_order ON locations (parent_id, is_active, sort_order, code)');
        DB::statement('CREATE INDEX IF NOT EXISTS locations_public_order ON locations (is_active, sort_order, code)');
        DB::statement('DROP INDEX IF EXISTS locations_country_root');
        DB::statement("CREATE UNIQUE INDEX locations_country_root ON locations (country_id) WHERE location_type = 'country'");
    }

    public function down(): void
    {
        throw new LogicException('Use a forward migration to preserve geographic reference integrity.');
    }
};
