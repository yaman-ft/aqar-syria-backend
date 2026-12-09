<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE properties ALTER COLUMN owner_id DROP NOT NULL, ALTER COLUMN title DROP NOT NULL,
                ALTER COLUMN description DROP NOT NULL, ALTER COLUMN price DROP NOT NULL, ALTER COLUMN area DROP NOT NULL,
                ALTER COLUMN type DROP NOT NULL, ALTER COLUMN location DROP NOT NULL');
        } else {
            Schema::table('properties', function (Blueprint $table): void {
                $table->uuid('owner_id')->nullable()->change();
                $table->string('title')->nullable()->change();
                $table->text('description')->nullable()->change();
                $table->decimal('price', 16, 2)->nullable()->change();
                $table->decimal('area', 12, 2)->nullable()->change();
                $table->enum('type', ['sale', 'rent'])->nullable()->change();
                $table->json('location')->nullable()->change();
            });
        }

        Schema::table('properties', function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('property_type_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('legacy_company_unmapped')->default(false);
            $table->decimal('total_area', 12, 2)->nullable();
            $table->decimal('net_area', 12, 2)->nullable();
            $table->string('private_address', 500)->nullable();
            $table->decimal('private_latitude', 9, 6)->nullable();
            $table->decimal('private_longitude', 9, 6)->nullable();
            $table->string('public_address', 500)->nullable();
            $table->decimal('public_latitude', 9, 6)->nullable();
            $table->decimal('public_longitude', 9, 6)->nullable();
            $table->enum('location_visibility', ['private', 'approximate'])->default('private');
            $table->enum('availability_status', ['available', 'reserved', 'sold', 'rented', 'unavailable'])->nullable();
            $table->softDeletes();
            $table->unique(['id', 'property_type_id']);
            $table->unique(['id', 'organization_id']);
            $table->index(['owner_user_id', 'deleted_at', 'id']);
            $table->index(['organization_id', 'deleted_at', 'id']);
            $table->index(['property_type_id', 'availability_status']);
        });

        DB::table('properties')->whereNotNull('company_id')->update(['legacy_company_unmapped' => true]);
        DB::table('properties')->whereNull('company_id')->whereNotNull('owner_id')
            ->update(['owner_user_id' => DB::table('users')->select('id')->whereColumn('users.uuid', 'properties.owner_id')]);
        DB::table('properties')->where('area', '>', 0)->update(['total_area' => DB::raw('area')]);
        foreach (['reserved', 'sold'] as $status) {
            DB::table('properties')->where('status', $status)->update(['availability_status' => $status]);
        }

        Schema::table('attributes', function (Blueprint $table): void {
            $table->unique(['id', 'data_type']);
        });
        Schema::table('attribute_options', function (Blueprint $table): void {
            $table->unique(['id', 'attribute_id']);
        });
        Schema::table('organization_members', function (Blueprint $table): void {
            $table->unique(['id', 'organization_id']);
        });

        Schema::create('property_attributes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('property_id');
            $table->unsignedBigInteger('property_type_id');
            $table->unsignedBigInteger('attribute_id');
            $table->string('data_type');
            $table->bigInteger('value_integer')->nullable();
            $table->decimal('value_decimal', 15, 3)->nullable();
            $table->boolean('value_boolean')->nullable();
            $table->text('value_text')->nullable();
            $table->date('value_date')->nullable();
            $table->unsignedBigInteger('attribute_option_id')->nullable();

            $table->unique(['property_id', 'attribute_id']);
            $table->unique(['id', 'attribute_id', 'data_type'], 'property_attribute_option_parent');
            $table->foreign(['property_id', 'property_type_id'])->references(['id', 'property_type_id'])->on('properties')->cascadeOnDelete();
            $table->foreign(['property_type_id', 'attribute_id'])->references(['property_type_id', 'attribute_id'])->on('property_type_attributes')->restrictOnDelete();
            $table->foreign(['attribute_id', 'data_type'])->references(['id', 'data_type'])->on('attributes')->restrictOnDelete();
            $table->foreign(['attribute_option_id', 'attribute_id'])->references(['id', 'attribute_id'])->on('attribute_options')->restrictOnDelete();
        });

        Schema::create('property_attribute_options', function (Blueprint $table): void {
            $table->unsignedBigInteger('property_attribute_id');
            $table->unsignedBigInteger('attribute_id');
            $table->unsignedBigInteger('attribute_option_id');
            $table->enum('data_type', ['multi_select'])->default('multi_select');

            $table->primary(['property_attribute_id', 'attribute_option_id']);
            $table->foreign(['property_attribute_id', 'attribute_id', 'data_type'], 'property_option_value_fk')
                ->references(['id', 'attribute_id', 'data_type'])->on('property_attributes')->cascadeOnDelete();
            $table->foreign(['attribute_option_id', 'attribute_id'], 'property_option_catalog_fk')
                ->references(['id', 'attribute_id'])->on('attribute_options')->restrictOnDelete();
        });

        Schema::create('property_amenities', function (Blueprint $table): void {
            $table->foreignUuid('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('amenity_id')->constrained()->restrictOnDelete();
            $table->primary(['property_id', 'amenity_id']);
            $table->index('amenity_id');
        });

        Schema::create('property_assignments', function (Blueprint $table): void {
            $table->uuid('property_id');
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('organization_member_id');
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->primary(['property_id', 'organization_member_id']);
            $table->index(['organization_member_id', 'organization_id']);
            $table->foreign(['property_id', 'organization_id'])->references(['id', 'organization_id'])->on('properties')->cascadeOnDelete();
            $table->foreign(['organization_member_id', 'organization_id'], 'property_assignment_membership_fk')
                ->references(['id', 'organization_id'])->on('organization_members')->cascadeOnDelete();
        });

        $this->check('properties', 'property_domain_fields', <<<'SQL'
            (NEW.owner_user_id IS NULL OR NEW.organization_id IS NULL)
            AND NEW.location_visibility IN ('private', 'approximate')
            AND (NEW.availability_status IS NULL OR NEW.availability_status IN ('available', 'reserved', 'sold', 'rented', 'unavailable'))
            AND NEW.status IN ('draft', 'pending_review', 'rejected', 'published', 'featured', 'reserved', 'sold', 'expired', 'archived')
            AND (NEW.type IS NULL OR NEW.type IN ('sale', 'rent'))
            AND (NEW.created_by IS NULL OR (
                (NEW.owner_user_id IS NOT NULL OR NEW.organization_id IS NOT NULL)
                AND NEW.property_type_id IS NOT NULL AND NEW.total_area IS NOT NULL AND NEW.availability_status IS NOT NULL
            ))
            AND (NEW.total_area IS NULL OR NEW.total_area > 0)
            AND (NEW.net_area IS NULL OR (NEW.net_area > 0 AND NEW.total_area IS NOT NULL AND NEW.net_area <= NEW.total_area))
            AND ((NEW.private_latitude IS NULL AND NEW.private_longitude IS NULL)
                OR (NEW.private_latitude IS NOT NULL AND NEW.private_longitude IS NOT NULL
                    AND NEW.private_latitude BETWEEN -90 AND 90 AND NEW.private_longitude BETWEEN -180 AND 180))
            AND ((NEW.public_latitude IS NULL AND NEW.public_longitude IS NULL)
                OR (NEW.public_latitude IS NOT NULL AND NEW.public_longitude IS NOT NULL
                    AND NEW.public_latitude BETWEEN -90 AND 90 AND NEW.public_longitude BETWEEN -180 AND 180
                    AND NEW.public_latitude = ROUND(NEW.public_latitude, 2)
                    AND NEW.public_longitude = ROUND(NEW.public_longitude, 2)
                    AND (NEW.private_latitude IS NULL OR NEW.public_latitude <> NEW.private_latitude
                        OR NEW.public_longitude <> NEW.private_longitude)))
            SQL);

        $columns = [
            'integer' => 'value_integer', 'decimal' => 'value_decimal', 'boolean' => 'value_boolean',
            'text' => 'value_text', 'date' => 'value_date', 'single_select' => 'attribute_option_id',
            'multi_select' => null,
        ];
        $variants = [];
        foreach ($columns as $type => $column) {
            $conditions = ["NEW.data_type = '{$type}'"];
            foreach (array_filter($columns) as $candidate) {
                $conditions[] = 'NEW.'.$candidate.($candidate === $column ? ' IS NOT NULL' : ' IS NULL');
            }
            $variants[] = '('.implode(' AND ', $conditions).')';
        }
        $this->check('property_attributes', 'property_attribute_typed_value', implode(' OR ', $variants));
    }

    private function check(string $table, string $name, string $expression): void
    {
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::unprepared("CREATE TRIGGER {$name}_{$event} BEFORE {$event} ON {$table}
                    WHEN NOT ({$expression}) BEGIN SELECT RAISE(ABORT, '{$name}'); END");
            }

            return;
        }

        $expression = str_replace('NEW.', '', $expression);
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
    }

    public function down(): void
    {
        throw new RuntimeException('This migration preserves live property data. Restore a verified backup or apply a forward migration.');
    }
};
