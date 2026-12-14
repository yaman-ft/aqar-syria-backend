<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->decimal('public_center_latitude', 5, 2)->nullable();
            $table->decimal('public_center_longitude', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        throw new LogicException('Use a forward migration to preserve curated reference centers.');
    }
};
