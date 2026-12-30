<?php

namespace Tests\Feature;

use App\Models\Amenity;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Location;
use App\Models\PropertyAttribute;
use App\Models\PropertyType;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReferenceDataControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_public_catalogs_exclude_inactive_rows_and_keep_display_order_after_reseeding(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $apartment = PropertyType::where('code', 'apartment')->sole();
        $apartment->update(['name_en' => 'Client label', 'sort_order' => 999]);
        $aleppo = Location::where('code', 'sy-aleppo-governorate')->sole();
        $aleppo->update(['name_en' => 'Client governorate label']);
        $this->seed(ReferenceDataSeeder::class);

        $this->assertDatabaseHas('locations', ['id' => $aleppo->id, 'name_en' => 'Client governorate label']);
        $this->assertDatabaseCount('countries', 1);
        $this->assertDatabaseCount('locations', 17);
        $this->assertDatabaseCount('property_types', 12);
        $this->assertDatabaseCount('attributes', 26);
        $this->assertDatabaseHas('property_types', ['id' => $apartment->id, 'name_en' => 'Client label']);
        Currency::where('code', 'SYP')->update(['is_active' => false]);
        Amenity::where('code', 'garden')->update(['is_active' => false]);

        $this->getJson('/api/v1/countries')->assertOk()->assertJsonPath('data.0.code', 'SY');
        $this->getJson('/api/v1/currencies')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', 'USD')->assertJsonPath('data.0.decimal_places', 2);
        $this->getJson('/api/v1/property-types')->assertOk()->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.code', 'house')->assertJsonPath('data.11.code', 'apartment');
        $this->getJson('/api/v1/amenities')->assertOk()->assertJsonCount(6, 'data')
            ->assertJsonPath('data.0.category', 'building');
        $this->postJson('/api/v1/amenities', [])->assertMethodNotAllowed();
    }

    public function test_location_filters_paginate_and_hide_unclassified_or_inactive_branches(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        Location::factory()->create();
        $country = Country::where('code', 'SY')->sole();
        $city = Location::where('code', 'sy-damascus-city')->sole();
        $governorate = Location::where('code', 'sy-damascus-governorate')->sole();

        $this->getJson('/api/v1/locations?per_page=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 17)->assertJsonPath('meta.per_page', 2);
        $this->getJson("/api/v1/locations?country_id={$country->id}&type=governorate")
            ->assertOk()->assertJsonCount(14, 'data')
            ->assertJsonPath('data.0.code', 'sy-damascus-governorate')
            ->assertJsonPath('data.13.code', 'sy-deir-ez-zor-governorate');
        $parentId = strtoupper($city->id);
        $this->getJson("/api/v1/locations?country_id={$country->id}&parent_id={$parentId}&type=district")
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'sy-damascus-mezzeh')
            ->assertJsonPath('data.0.parent_id', $city->id)
            ->assertJsonPath('data.0.requires_client_confirmation', true)
            ->assertJsonMissingPath('data.0.district');

        $governorate->update(['is_active' => false]);
        $this->getJson('/api/v1/locations')->assertOk()->assertJsonCount(14, 'data')
            ->assertJsonPath('data.0.location_type', 'country');

        $country->update(['is_active' => false]);
        $this->getJson('/api/v1/locations')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/countries')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_invalid_location_filters_return_422(): void
    {
        $this->getJson('/api/v1/locations?country_id=0&parent_id=not-a-uuid&type=unknown&page=0&per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['country_id', 'parent_id', 'type', 'page', 'per_page']);
    }

    public function test_type_attributes_return_applicable_rules_and_active_options(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $apartment = PropertyType::where('code', 'apartment')->sole();
        $land = PropertyType::where('code', 'land')->sole();
        $ownership = PropertyAttribute::where('code', 'ownership_type')->sole();
        $ownership->options()->where('code', 'court_judgment')->update(['is_active' => false]);
        PropertyAttribute::where('code', 'furniture_status')->update(['is_active' => false]);
        $cladding = PropertyAttribute::where('code', 'cladding')->sole();
        $apartment->attributes()->updateExistingPivot($cladding->id, ['is_visible' => false]);

        $response = $this->getJson("/api/v1/property-types/{$apartment->id}/attributes")->assertOk();
        $attributes = collect($response->json('data'))->keyBy('code');

        $this->assertArrayNotHasKey('furniture_status', $attributes);
        $this->assertArrayNotHasKey('cladding', $attributes);
        $this->assertArrayNotHasKey('zoning', $attributes);
        $this->assertSame('integer', $attributes['rooms']['data_type']);
        $this->assertTrue($attributes['rooms']['is_required']);
        $this->assertTrue($attributes['rooms']['is_filterable']);
        $this->assertFalse($attributes['kitchens']['is_filterable']);
        $this->assertSame('1.000', $attributes['rooms']['min_value']);
        $this->assertSame('200.000', $attributes['rooms']['max_value']);
        $this->assertSame('decimal', $attributes['ceiling_height']['data_type']);
        $this->assertSame('boolean', $attributes['electricity']['data_type']);
        $this->assertSame([], $attributes['electricity']['options']);
        $this->assertSame('multi_select', $attributes['direction']['data_type']);
        $this->assertSame('single_select', $attributes['ownership_type']['data_type']);
        $this->assertSame(['title_deed', 'power_of_attorney'], array_column($attributes['ownership_type']['options'], 'code'));
        $this->assertSame([true, true], array_column($attributes['ownership_type']['options'], 'requires_client_confirmation'));

        $landAttributes = $this->getJson("/api/v1/property-types/{$land->id}/attributes")->assertOk()->json('data');
        $this->assertNotContains('rooms', array_column($landAttributes, 'code'));
        $this->assertContains('zoning', array_column($landAttributes, 'code'));
    }

    public function test_text_and_date_definitions_can_be_assigned_to_a_type(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $type = PropertyType::where('code', 'house')->sole();
        foreach (['text', 'date'] as $dataType) {
            $attribute = PropertyAttribute::create([
                'code' => "test_{$dataType}", 'name_ar' => 'اختبار', 'name_en' => 'Test', 'data_type' => $dataType,
            ]);
            $type->attributes()->attach($attribute->id);
        }

        $response = $this->getJson("/api/v1/property-types/{$type->id}/attributes")->assertOk();
        $attributes = collect($response->json('data'))->keyBy('code');
        $this->assertSame('text', $attributes['test_text']['data_type']);
        $this->assertSame('date', $attributes['test_date']['data_type']);
        $this->assertSame([], $attributes['test_text']['options']);
    }

    public function test_missing_inactive_and_out_of_range_property_type_ids_return_404(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $type = PropertyType::where('code', 'house')->sole();
        $type->update(['is_active' => false]);

        foreach ([$type->id, '999', '999999999999999999999', 'invalid'] as $id) {
            $this->getJson("/api/v1/property-types/{$id}/attributes")->assertNotFound();
        }
    }

    public function test_location_parent_must_be_in_the_same_country(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $root = Location::where('code', 'sy')->sole();
        $country = Country::create(['code' => 'ZZ', 'name_ar' => 'اختبار', 'name_en' => 'Test']);

        $this->expectException(QueryException::class);
        Location::create([
            'code' => 'zz-governorate',
            'name_ar' => 'اختبار',
            'name_en' => 'Test',
            'country_id' => $country->id,
            'parent_id' => $root->id,
            'parent_location_type' => 'country',
            'location_type' => 'governorate',
        ]);
    }

    public function test_location_cannot_skip_a_hierarchy_level(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $root = Location::where('code', 'sy')->sole();

        $this->expectException(QueryException::class);
        Location::where('code', 'sy-damascus-mezzeh')->update([
            'parent_id' => $root->id,
            'parent_location_type' => 'country',
        ]);
    }

    public function test_type_attribute_limits_cannot_be_inverted(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $type = PropertyType::where('code', 'apartment')->sole();
        $rooms = PropertyAttribute::where('code', 'rooms')->sole();

        $this->expectException(QueryException::class);
        $type->attributes()->updateExistingPivot($rooms->id, ['min_value' => 201]);
    }

    public function test_profile_cannot_reference_an_unknown_location(): void
    {
        $profile = User::factory()->create()->profile()->create();

        $this->expectException(QueryException::class);
        DB::table('user_profiles')->where('id', $profile->id)
            ->update(['residence_location_id' => '81f93d53-30c3-4201-818f-359b83be0787']);
    }
}
