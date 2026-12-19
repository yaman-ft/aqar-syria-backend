<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->string('storage_disk', 50)->nullable();
            $table->string('storage_path')->nullable()->unique();
            $table->string('thumbnail_path')->nullable()->unique();
            $table->string('original_filename')->nullable();
            $table->string('mime_type', 80)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('alt_text', 300)->nullable();
            $table->boolean('is_cover')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('removed_at')->nullable();
            $table->timestampTz('files_deleted_at')->nullable();
            $table->index(['property_id', 'removed_at', 'sort_order', 'id']);
            $table->index(['removed_at', 'files_deleted_at']);
            $table->unique(['id', 'property_id']);
        });
        $check = "(storage_path IS NULL AND thumbnail_path IS NULL AND storage_disk IS NULL AND NOT is_cover)
            OR (storage_path IS NOT NULL AND thumbnail_path IS NOT NULL AND storage_disk IS NOT NULL
                AND type = 'image' AND property_id IS NOT NULL AND project_id IS NULL
                AND mime_type IS NOT NULL AND mime_type = 'image/webp'
                AND file_size IS NOT NULL AND file_size > 0
                AND width IS NOT NULL AND width > 0 AND height IS NOT NULL AND height > 0
                AND sort_order >= 0)";
        if (DB::getDriverName() === 'sqlite') {
            $expression = preg_replace('/\b(storage_path|thumbnail_path|storage_disk|is_cover|type|property_id|project_id|mime_type|file_size|width|height|sort_order)\b/', 'NEW.$1', $check);
            foreach (['insert', 'update'] as $event) {
                DB::unprepared("CREATE TRIGGER managed_media_{$event} BEFORE {$event} ON media
                    WHEN NOT ({$expression}) BEGIN SELECT RAISE(ABORT, 'managed_media_fields'); END");
            }
        } else {
            DB::statement("ALTER TABLE media ADD CONSTRAINT managed_media_fields CHECK ({$check})");
        }
        DB::statement('CREATE UNIQUE INDEX media_one_property_cover ON media (property_id) WHERE is_cover AND removed_at IS NULL AND storage_path IS NOT NULL');

        Schema::table('listings', function (Blueprint $table): void {
            $table->unique(['id', 'property_id']);
        });
        Schema::create('listing_media', function (Blueprint $table): void {
            $table->unsignedBigInteger('listing_id');
            $table->uuid('media_id');
            $table->uuid('property_id');
            $table->string('alt_text', 300)->nullable();
            $table->boolean('is_cover');
            $table->unsignedInteger('sort_order');
            $table->primary(['listing_id', 'media_id']);
            $table->foreign(['listing_id', 'property_id'])->references(['id', 'property_id'])->on('listings')->cascadeOnDelete();
            $table->foreign(['media_id', 'property_id'])->references(['id', 'property_id'])->on('media')->cascadeOnDelete();
            $table->index(['media_id', 'property_id']);
        });
    }

    public function down(): void
    {
        throw new LogicException('Use a forward migration to preserve media and listing review snapshots.');
    }
};
