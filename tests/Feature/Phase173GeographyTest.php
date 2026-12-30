<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Location;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class Phase173GeographyTest extends TestCase
{
    use LazilyRefreshDatabase;

    private string $sourceDirectory;

    private string $countriesSource;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sourceDirectory = storage_path('framework/testing/geography-'.uniqid());
        File::ensureDirectoryExists($this->sourceDirectory);
        $this->countriesSource = $this->sourceDirectory.'/countryInfo.txt';
        $this->writeSources();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sourceDirectory);
        parent::tearDown();
    }

    public function test_pinned_source_imports_worldwide_countries_and_the_complete_syrian_admin_hierarchy(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $legacyGovernorateId = Location::where('code', 'sy-damascus-governorate')->value('id');

        $command = $this->artisan('geography:import-reference', [
            '--countries-source' => $this->countriesSource,
            '--syria-source' => $this->sourceDirectory,
            '--apply' => true,
        ]);
        $this->assertSame(0, $command->run());

        $this->assertGreaterThanOrEqual(200, Country::count());
        $this->assertSame($legacyGovernorateId, Location::where('code', 'sy-damascus-governorate')->value('id'));
        $this->assertSame(14, Location::where('location_type', 'governorate')->count());
        $this->assertSame(62, Location::where('location_type', 'district')->where('code', 'like', 'sy-district-%')->count());
        $this->assertSame(272, Location::where('location_type', 'subdistrict')->count());
        $this->assertSame(3, Location::whereIn('location_type', ['city', 'village'])->count());
        $this->assertSame('city', Location::where('code', 'sy-demo-city')->firstOrFail()->location_type->value);

        $country = Location::where('code', 'sy')->firstOrFail();
        $this->getJson("/api/v1/locations?country_id={$country->country_id}&type=subdistrict&per_page=100")
            ->assertOk()->assertJsonPath('meta.total', 272)
            ->assertJsonPath('data.0.location_type', 'subdistrict');
    }

    public function test_geography_import_is_a_non_mutating_dry_run_by_default(): void
    {
        $command = $this->artisan('geography:import-reference', [
            '--countries-source' => $this->countriesSource,
            '--syria-source' => $this->sourceDirectory,
        ]);
        $this->assertSame(0, $command->run());

        $this->assertDatabaseCount('countries', 0);
        $this->assertDatabaseCount('locations', 0);
    }

    public function test_invalid_syria_source_count_is_rejected_before_writes(): void
    {
        File::put($this->sourceDirectory.'/governorates.json', json_encode(['items' => []], JSON_THROW_ON_ERROR));

        $this->artisan('geography:import-reference', [
            '--countries-source' => $this->countriesSource,
            '--syria-source' => $this->sourceDirectory,
            '--apply' => true,
        ])->assertFailed();

        $this->assertDatabaseCount('countries', 0);
        $this->assertDatabaseCount('locations', 0);
    }

    private function writeSources(): void
    {
        $countryLines = ['#ISO\tISO3\tISO-Numeric\tfips\tCountry', "SY\tSYR\t760\tSY\tSyria"];
        $index = 0;
        for ($first = 65; $first <= 90 && $index < 200; $first++) {
            for ($second = 65; $second <= 90 && $index < 200; $second++) {
                $code = chr($first).chr($second);
                if ($code === 'SY') {
                    continue;
                }
                $index++;
                $countryLines[] = "{$code}\tXXX\t{$index}\tXX\tTest country {$index}";
            }
        }
        File::put($this->countriesSource, implode("\n", $countryLines));

        $governorateIds = [
            'sy-damascus', 'sy-rif-dimashq', 'sy-aleppo', 'sy-homs', 'sy-hama', 'sy-latakia', 'sy-tartus',
            'sy-idlib', 'sy-daraa', 'sy-as-suwayda', 'sy-quneitra', 'sy-raqqa', 'sy-al-hasakah', 'sy-deir-ez-zor',
        ];
        $governorates = [];
        foreach ($governorateIds as $index => $id) {
            $governorates[] = $this->record($id, "Governorate {$index}", "محافظة {$index}", 33 + $index / 100, 36 + $index / 100);
        }

        $districts = [];
        for ($index = 1; $index <= 62; $index++) {
            $governorate = $governorateIds[($index - 1) % count($governorateIds)];
            $districts[] = $this->record("sy-district-{$index}", "District {$index}", "منطقة {$index}", 33, 36)
                + ['governorateId' => $governorate];
        }

        $subdistricts = [];
        for ($index = 1; $index <= 272; $index++) {
            $district = 'sy-district-'.(($index - 1) % 62 + 1);
            $subdistricts[] = $this->record("sy-subdistrict-{$index}", "Subdistrict {$index}", "ناحية {$index}", 33, 36)
                + ['districtId' => $district];
        }

        $localities = [
            $this->record('sy-demo-city', 'Demo City', 'مدينة تجريبية', 33.5, 36.2)
                + ['subdistrictId' => 'sy-subdistrict-1', 'kind' => 'city'],
            $this->record('sy-demo-village', 'Demo Village', 'قرية تجريبية', 33.6, 36.3)
                + ['subdistrictId' => 'sy-subdistrict-1', 'kind' => 'village'],
        ];

        foreach (compact('governorates', 'districts', 'subdistricts', 'localities') as $name => $items) {
            File::put($this->sourceDirectory."/{$name}.json", json_encode(['items' => $items], JSON_THROW_ON_ERROR));
        }
    }

    private function record(string $id, string $english, string $arabic, float $latitude, float $longitude): array
    {
        return [
            'id' => $id,
            'name' => ['en' => $english, 'ar' => $arabic],
            'centroid' => ['latitude' => $latitude, 'longitude' => $longitude],
        ];
    }
}
