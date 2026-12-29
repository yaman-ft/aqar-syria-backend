<?php

namespace Tests\Feature;

use App\Enums\AuthorizationRole;
use App\Models\Currency;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyAttribute;
use App\Models\PropertyType;
use App\Models\User;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class Phase172PublicLocationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_reviewed_reference_recovers_a_real_approved_listing_without_exposing_private_coordinates(): void
    {
        $this->seed([AuthorizationSeeder::class, ReferenceDataSeeder::class]);
        $owner = User::factory()->create();
        $owner->assignRole(AuthorizationRole::PropertyOwner);
        $reviewer = User::factory()->create();
        $reviewer->assignRole(AuthorizationRole::WebsiteAdmin);
        $district = Location::where('code', 'sy-damascus-mezzeh')->sole();
        $district->update(['requires_client_confirmation' => false]);
        $district->parent->update(['requires_client_confirmation' => false]);

        $zoning = PropertyAttribute::where('code', 'zoning')->sole();
        $this->withHeader('Origin', 'http://localhost')->actingAs($owner, 'web');
        $payload = [
            'property_type_id' => PropertyType::where('code', 'land')->sole()->id,
            'location_id' => $district->id,
            'total_area' => 120,
            'attributes' => [['attribute_id' => $zoning->id, 'value' => $zoning->options()->firstOrFail()->id]],
            'availability_status' => 'available',
            'location_visibility' => 'approximate',
            'private_latitude' => 33.510123,
            'private_longitude' => 36.280123,
        ];
        $this->postJson('/api/v1/advertiser/properties', [
            ...$payload, 'private_latitude' => 35.1, 'private_longitude' => 36.7,
        ])->assertUnprocessable()->assertJsonValidationErrors('private_latitude');
        $property = $this->postJson('/api/v1/advertiser/properties', $payload)
            ->assertCreated()->assertJsonPath('data.private_latitude', '33.510123')
            ->assertJsonPath('data.public_location_status', 'missing_trusted_center')->json('data.id');
        $record = Property::findOrFail($property);
        $this->assertSame($district->id, $record->address->id);
        $this->assertSame($district->parent_id, $record->publicCenterDistrict->parent_id);
        $this->assertNull($record->trustedPublicCenter);
        $this->assertNull($record->publicCenterDistrict->trustedCityCenter);
        $listing = $this->postJson('/api/v1/advertiser/listings', [
            'property_id' => $property, 'purpose' => 'sale', 'title' => 'Reviewed land listing',
            'description' => 'Description for moderation', 'advertiser_relationship' => 'owner',
            'price' => '120.00', 'currency_id' => Currency::active()->firstOrFail()->id,
            'contact_phone' => '+963000000000',
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/advertiser/listings/{$listing['id']}/submit")->assertOk();
        $this->actingAsPanel($reviewer)->postJson("/api/v1/admin/listings/{$listing['id']}/approve", ['reason' => 'Reviewed.'])->assertOk();

        $detail = "/api/v1/listings/{$listing['slug']}";
        $map = '/api/v1/listings/map?north=34&south=33&west=36&east=37';
        $this->getJson($detail)->assertOk()->assertJsonMissingPath('data.public_latitude');
        $this->getJson($map)->assertOk()->assertJsonCount(0, 'data');
        $this->artisan('geography:audit-public-locations')
            ->expectsOutput('Affected properties: 1')
            ->expectsOutput('Affected eligible listings: 1')->assertSuccessful();

        $this->artisan('geography:import-public-centers')->assertSuccessful();
        $this->assertNull($district->parent->fresh()->public_center_latitude);
        $this->artisan('geography:import-public-centers', ['--apply' => true])->assertSuccessful();
        $this->assertSame('33.51', $district->parent->fresh()->public_center_latitude);

        $this->flushSession();
        $this->actingAs($owner, 'web')->getJson("/api/v1/advertiser/properties/{$property}")->assertOk()
            ->assertJsonPath('data.public_location_status', 'resolved')
            ->assertJsonPath('data.public_latitude', '33.51')->assertJsonPath('data.public_longitude', '36.29');
        $this->getJson("/api/v1/advertiser/listings/{$listing['id']}")->assertOk()
            ->assertJsonPath('data.public_latitude', '33.51')->assertJsonPath('data.public_longitude', '36.29');
        $this->getJson("/api/v1/advertiser/personal/listings/{$listing['id']}")->assertOk()
            ->assertJsonPath('data.public_latitude', '33.51')->assertJsonPath('data.public_longitude', '36.29');
        $seeker = User::factory()->create();
        $seeker->assignRole(AuthorizationRole::PropertySeeker);
        $this->actingAs($seeker, 'web')->getJson($detail)->assertOk()
            ->assertJsonPath('data.public_latitude', '33.51')->assertJsonPath('data.public_longitude', '36.29')
            ->assertJsonMissingPath('data.private_address')->assertJsonMissingPath('data.private_latitude')
            ->assertJsonMissingPath('data.private_longitude');
        $this->getJson($map)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.public_latitude', '33.51')->assertJsonPath('data.0.public_longitude', '36.29')
            ->assertJsonMissingPath('data.0.private_latitude');
        $this->getJson('/api/v1/listings/map?north=33.52&south=33.50&west=36.279&east=36.285')
            ->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($owner, 'web')->patchJson("/api/v1/advertiser/properties/{$property}", [
            'location_visibility' => 'private',
        ])->assertOk()->assertJsonPath('data.public_location_status', 'private');
        $this->getJson($detail)->assertOk()->assertJsonMissingPath('data.public_latitude');
        $this->getJson($map)->assertOk()->assertJsonCount(0, 'data');
    }
}
