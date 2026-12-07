<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table): void {
            $this->catalog($table, 2);
        });

        Schema::create('currencies', function (Blueprint $table): void {
            $this->catalog($table, 3);
            $table->string('symbol', 16);
            $table->unsignedSmallInteger('decimal_places')->default(2);
        });

        Schema::create('property_types', function (Blueprint $table): void {
            $this->catalog($table);
        });

        Schema::create('attributes', function (Blueprint $table): void {
            $this->catalog($table);
            $table->enum('data_type', ['integer', 'decimal', 'boolean', 'text', 'date', 'single_select', 'multi_select']);
            $table->string('unit', 32)->nullable();
        });

        Schema::create('attribute_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attribute_id')->constrained()->restrictOnDelete();
            $table->string('code', 64);
            $table->string('name_ar');
            $table->string('name_en');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('requires_client_confirmation')->default(false);
            $table->timestamps();

            $table->unique(['attribute_id', 'code']);
            $table->index(['attribute_id', 'is_active', 'sort_order', 'code'], 'attribute_options_public_order');
        });

        Schema::create('property_type_attributes', function (Blueprint $table): void {
            $table->foreignId('property_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('attribute_id')->constrained()->restrictOnDelete();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_filterable')->default(false);
            $table->decimal('min_value', 12, 3)->nullable();
            $table->decimal('max_value', 12, 3)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->primary(['property_type_id', 'attribute_id']);
            $table->index('attribute_id');
            $table->index(['property_type_id', 'sort_order', 'attribute_id'], 'property_type_attributes_order');
        });

        Schema::create('amenities', function (Blueprint $table): void {
            $this->catalog($table);
            $table->string('category', 64);
        });

        $this->constrain('currencies', 'currency_scale', 'decimal_places BETWEEN 0 AND 6');
        $this->constrain('property_type_attributes', 'attribute_limits',
            'min_value IS NULL OR max_value IS NULL OR min_value <= max_value');
    }

    private function catalog(Blueprint $table, int $codeLength = 64): void
    {
        $table->id();
        $table->string('code', $codeLength)->unique();
        $table->string('name_ar');
        $table->string('name_en');
        $table->unsignedSmallInteger('sort_order')->default(0);
        $table->boolean('is_active')->default(true);
        $table->timestamps();

        $table->index(['is_active', 'sort_order', 'code']);
    }

    private function constrain(string $table, string $name, string $check): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $check = preg_replace('/\b(decimal_places|min_value|max_value)\b/', 'NEW.$1', $check);

            foreach (['insert', 'update'] as $operation) {
                DB::unprepared("CREATE TRIGGER {$name}_{$operation} BEFORE {$operation} ON {$table}
                    WHEN NOT ({$check}) BEGIN SELECT RAISE(ABORT, '{$name}'); END");
            }

            return;
        }

        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$check})");
    }

    public function down(): void
    {
        Schema::dropIfExists('amenities');
        Schema::dropIfExists('property_type_attributes');
        Schema::dropIfExists('attribute_options');
        Schema::dropIfExists('attributes');
        Schema::dropIfExists('property_types');
        Schema::dropIfExists('currencies');
        Schema::dropIfExists('countries');
    }
};
