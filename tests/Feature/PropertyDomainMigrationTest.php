<?php

namespace Tests\Feature;

use App\Models\Property;
use Database\Seeders\RealEstateSeeder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;
use Tests\IsolatesLegacyMigrations;
use Tests\TestCase;

class PropertyDomainMigrationTest extends TestCase
{
    use IsolatesLegacyMigrations;

    public function test_upgrade_preserves_property_uuid_location_payload_and_dependent_rows(): void
    {
        $paths = collect(glob(database_path('migrations/*.php')))
            ->filter(fn (string $path): bool => basename($path) < '2026_12_08_000001')
            ->map(fn (string $path): string => 'database/migrations/'.basename($path))
            ->values()->all();
        $this->artisan('migrate', ['--path' => $paths])->assertSuccessful();
        $this->seed(RealEstateSeeder::class);

        $property = Property::withoutGlobalScope(SoftDeletingScope::class)->sole();
        $owner = $property->owner;
        $payload = $property->getRawOriginal('location');
        $locationId = $property->location_id;
        $companyId = $property->company_id;
        $personal = Property::factory()->for($owner, 'owner')->for($property->address, 'address')
            ->create(['company_id' => null, 'status' => 'reserved']);

        $this->artisan('migrate')->assertSuccessful();

        $this->assertDatabaseHas('properties', [
            'id' => $personal->id, 'owner_user_id' => $owner->id, 'created_by' => null,
            'organization_id' => null, 'property_type_id' => null, 'location_id' => $locationId,
            'total_area' => $personal->area, 'net_area' => null, 'private_latitude' => null, 'public_latitude' => null,
            'location_visibility' => 'private', 'availability_status' => 'reserved',
        ]);
        $this->assertDatabaseHas('properties', [
            'id' => $property->id, 'company_id' => $companyId, 'legacy_company_unmapped' => true,
            'owner_user_id' => null, 'organization_id' => null, 'availability_status' => null,
        ]);
        $this->assertSame($payload, $property->refresh()->getRawOriginal('location'));
        $this->assertDatabaseHas('favorites', ['property_id' => $property->id]);
        $this->assertDatabaseHas('reviews', ['property_id' => $property->id]);
        $this->assertDatabaseHas('media', ['property_id' => $property->id]);
        $this->assertDatabaseCount('property_attributes', 0);
        $this->assertDatabaseCount('property_amenities', 0);
        if (DB::getDriverName() === 'sqlite') {
            $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        }
    }
}
