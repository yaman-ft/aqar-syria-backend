<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // Native additions preserve the existing partial unique index and recipient triggers.
            DB::statement("ALTER TABLE contact_requests ADD COLUMN decision varchar CHECK (decision IN ('pending', 'approved', 'rejected', 'revoked'))");
            DB::statement('ALTER TABLE contact_requests ADD COLUMN approved_whatsapp text');
            DB::statement('ALTER TABLE contact_requests ADD COLUMN decided_by integer REFERENCES users(id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE contact_requests ADD COLUMN decided_at datetime');
            DB::statement('ALTER TABLE contact_requests ADD COLUMN revoked_at datetime');

            return;
        }

        Schema::table('contact_requests', function (Blueprint $table): void {
            $table->enum('decision', ['pending', 'approved', 'rejected', 'revoked'])->nullable();
            $table->text('approved_whatsapp')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
        });
    }
};
