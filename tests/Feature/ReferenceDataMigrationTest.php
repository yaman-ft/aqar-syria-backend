<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Currency;
use App\Models\Property;
use App\Models\UserProfile;
use Database\Seeders\RealEstateSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;
use Tests\IsolatesLegacyMigrations;
use Tests\TestCase;

class ReferenceDataMigrationTest extends TestCase
{
    use IsolatesLegacyMigrations;

    public function test_upgrade_preserves_existing_property_uuids_and_unmapped_profile_values(): void
    {
        $legacyMigrations = collect(glob(database_path('migrations/*.php')))
            ->filter(fn (string $path): bool => basename($path) < '2026_12_06_000001')
            ->map(fn (string $path): string => 'database/migrations/'.basename($path))
            ->values()->all();

        $this->artisan('migrate', ['--path' => $legacyMigrations])->assertSuccessful();
        $this->seed(RealEstateSeeder::class);

        $property = Property::withoutGlobalScope(SoftDeletingScope::class)->sole();
        $locationId = $property->location_id;
        $profileId = DB::table('user_profiles')->insertGetId([
            'user_id' => $property->owner->id,
            'country_id' => 14,
            'residence_location_id' => 35,
            'preferred_currency_id' => 1,
        ]);

        $this->artisan('migrate')->assertSuccessful();
        $this->seed(ReferenceDataSeeder::class);
        $this->seed(ReferenceDataSeeder::class);

        $this->assertSame($locationId, $property->refresh()->location_id);
        $this->assertSame($locationId, $property->address->id);
        $this->assertSame('Mezzeh', $property->address->district);
        $this->assertSame('sy-damascus-mezzeh', $property->address->code);
        $this->assertDatabaseCount('locations', 17);
        $this->assertDatabaseHas('user_profiles', [
            'id' => $profileId, 'legacy_country_id' => 14, 'legacy_residence_location_id' => 35,
            'legacy_preferred_currency_id' => 1, 'country_id' => null,
            'residence_location_id' => null, 'preferred_currency_id' => null,
        ]);

        $profile = UserProfile::findOrFail($profileId);
        $country = Country::where('code', 'SY')->sole();
        $currency = Currency::where('code', 'SYP')->sole();
        $profile->update([
            'country_id' => $country->id,
            'residence_location_id' => $locationId,
            'preferred_currency_id' => $currency->id,
        ]);

        $this->assertTrue($profile->country->is($country));
        $this->assertTrue($profile->residenceLocation->is($property->address));
        $this->assertTrue($profile->preferredCurrency->is($currency));
        $this->getJson("/api/v1/properties?location_id={$locationId}")->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
