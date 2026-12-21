<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE INDEX listings_public_newest ON listings (published_at DESC, id DESC) WHERE publication_status = 'published' AND deleted_at IS NULL");
        DB::statement("CREATE INDEX listings_public_budget ON listings (purpose, currency_id, price) WHERE publication_status = 'published' AND deleted_at IS NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX listings_public_budget');
        DB::statement('DROP INDEX listings_public_newest');
    }
};
