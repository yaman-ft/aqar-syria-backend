<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $id = DB::getDriverName() === 'sqlite' ? 'INTEGER PRIMARY KEY' : 'BIGSERIAL PRIMARY KEY';
        DB::statement("CREATE TABLE property_preferences (
            id $id, user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            name VARCHAR(150) NOT NULL, purpose VARCHAR(4) NOT NULL CHECK (purpose IN ('sale','rent')),
            property_type_id BIGINT NOT NULL REFERENCES property_types(id),
            currency_id BIGINT REFERENCES currencies(id), min_price DECIMAL(14,2), max_price DECIMAL(14,2),
            min_area DECIMAL(12,2), max_area DECIMAL(12,2), move_in_date DATE, notes TEXT,
            is_active BOOLEAN NOT NULL DEFAULT TRUE, is_default BOOLEAN NOT NULL DEFAULT FALSE,
            created_at TIMESTAMP, updated_at TIMESTAMP,
            CHECK (NOT is_default OR is_active), CHECK (min_price >= 0 AND max_price >= 0 AND min_price <= max_price),
            CHECK (min_area >= 0 AND max_area >= 0 AND min_area <= max_area),
            CHECK (currency_id IS NOT NULL OR (min_price IS NULL AND max_price IS NULL)))");
        DB::statement('CREATE UNIQUE INDEX preferences_active_default ON property_preferences(user_id) WHERE is_default AND is_active');
        DB::statement('CREATE INDEX preferences_owner_order ON property_preferences(user_id,is_active,id)');
        DB::statement('CREATE TABLE preference_locations (
            property_preference_id BIGINT NOT NULL REFERENCES property_preferences(id) ON DELETE CASCADE,
            location_id UUID NOT NULL REFERENCES locations(id), PRIMARY KEY(property_preference_id, location_id))');
        $importance = "VARCHAR(10) NOT NULL CHECK (importance IN ('required','preferred','optional'))";
        DB::statement("CREATE TABLE preference_amenities (
            property_preference_id BIGINT NOT NULL REFERENCES property_preferences(id) ON DELETE CASCADE,
            amenity_id BIGINT NOT NULL REFERENCES amenities(id), importance $importance,
            PRIMARY KEY(property_preference_id, amenity_id))");
        $shapes = ["(operand_type IN ('single_select','multi_select') AND operator IN ('eq','in') AND (operand_type <> 'multi_select' OR operator = 'in'))"];
        $columns = ['value_integer', 'upper_integer', 'value_decimal', 'upper_decimal', 'value_date', 'upper_date', 'value_boolean', 'value_text'];
        foreach (['integer', 'decimal', 'date', 'boolean', 'text'] as $kind) {
            $operators = in_array($kind, ['text', 'boolean'], true) ? "'eq'" : "'eq','gte','lte','between'";
            $shapes[] = "(operand_type = '$kind' AND operator IN ($operators) AND value_$kind IS NOT NULL)";
        }
        $checks = ['('.implode(' OR ', $shapes).')'];
        foreach ($columns as $column) {
            [$side,$kind] = explode('_', $column);
            $checks[] = $side === 'upper' ? "(($column IS NOT NULL) = (operand_type = '$kind' AND operator = 'between'))"
                : "($column IS NULL OR operand_type = '$kind')";
        }
        $shape = implode(' AND ', $checks);
        DB::statement("CREATE TABLE preference_attributes (
            id $id, property_preference_id BIGINT NOT NULL REFERENCES property_preferences(id) ON DELETE CASCADE,
            attribute_id BIGINT NOT NULL REFERENCES attributes(id), importance $importance,
            operator VARCHAR(8) NOT NULL CHECK (operator IN ('eq','gte','lte','between','in')),
            operand_type VARCHAR(16) NOT NULL,
            value_integer BIGINT, upper_integer BIGINT, value_decimal DECIMAL(15,3), upper_decimal DECIMAL(15,3),
            value_date DATE, upper_date DATE, value_text TEXT, value_boolean BOOLEAN,
            FOREIGN KEY(attribute_id,operand_type) REFERENCES attributes(id,data_type),
            CHECK ($shape), CHECK (value_integer <= upper_integer AND value_decimal <= upper_decimal AND value_date <= upper_date),
            UNIQUE(property_preference_id, attribute_id), UNIQUE(id,attribute_id))");
        DB::statement('CREATE TABLE preference_attribute_options (
            preference_attribute_id BIGINT NOT NULL, attribute_id BIGINT NOT NULL, attribute_option_id BIGINT NOT NULL,
            FOREIGN KEY(preference_attribute_id,attribute_id) REFERENCES preference_attributes(id,attribute_id) ON DELETE CASCADE,
            FOREIGN KEY(attribute_option_id,attribute_id) REFERENCES attribute_options(id,attribute_id),
            PRIMARY KEY(preference_attribute_id,attribute_option_id))');
    }

    public function down(): void
    {
        foreach (['preference_attribute_options', 'preference_attributes', 'preference_amenities', 'preference_locations', 'property_preferences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
