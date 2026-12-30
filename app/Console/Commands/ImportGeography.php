<?php

namespace App\Console\Commands;

use App\Enums\LocationType;
use App\Models\Country;
use App\Models\Location;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ImportGeography extends Command
{
    protected $signature = 'geography:import-reference
        {--countries-source= : GeoNames countryInfo.txt path or URL}
        {--syria-source= : OpenSyria release directory or base URL}
        {--without-localities : Import only governorates, districts and subdistricts}
        {--apply : Persist the reviewed import; otherwise only validate and report}';

    protected $description = 'Validate and import the pinned worldwide country catalog and Syrian geographic hierarchy';

    private const COUNTRIES_URL = 'https://download.geonames.org/export/dump/countryInfo.txt';

    private const SYRIA_BASE_URL = 'https://github.com/Open-Syria/data-geography/releases/download/v0.1.5';

    private const SYRIA_SHA256 = [
        'governorates' => 'e58913949fbf8d67b108a1e72effbc4627f79b5ae18e280462cb4da7aa58af39',
        'districts' => '531b70de8928929ad808d5e5cef2c1b9846b4e1f9d06c0a898c33fd193ccbdc6',
        'subdistricts' => '447c459b8a22e04d793de7b4768701b6bffd40e21ccde7c71c09cea13f422dd8',
        'localities' => 'abc61439106226b3a50914e2e6674725d24869d4a5df3c15f25fa2ee135cc172',
    ];

    private const LEGACY_GOVERNORATE_CODES = [
        'sy-al-hasakah' => 'sy-hasakah-governorate',
        'sy-aleppo' => 'sy-aleppo-governorate',
        'sy-as-suwayda' => 'sy-suwayda-governorate',
        'sy-damascus' => 'sy-damascus-governorate',
        'sy-daraa' => 'sy-daraa-governorate',
        'sy-deir-ez-zor' => 'sy-deir-ez-zor-governorate',
        'sy-hama' => 'sy-hama-governorate',
        'sy-homs' => 'sy-homs-governorate',
        'sy-idlib' => 'sy-idlib-governorate',
        'sy-latakia' => 'sy-latakia-governorate',
        'sy-quneitra' => 'sy-quneitra-governorate',
        'sy-raqqa' => 'sy-raqqa-governorate',
        'sy-rif-dimashq' => 'sy-rif-dimashq-governorate',
        'sy-tartus' => 'sy-tartus-governorate',
    ];

    public function handle(): int
    {
        try {
            $countries = $this->countries($this->option('countries-source') ?: self::COUNTRIES_URL);
            $syria = $this->syria($this->option('syria-source') ?: self::SYRIA_BASE_URL);
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $counts = [
            'countries' => count($countries),
            'governorates' => count($syria['governorates']),
            'districts' => count($syria['districts']),
            'subdistricts' => count($syria['subdistricts']),
            'localities' => count($syria['localities']),
        ];

        if (! $this->option('without-localities')) {
            $counts['localities'] = count($syria['localities']);
        } else {
            $syria['localities'] = [];
            $counts['localities'] = 0;
        }

        if ($this->option('apply')) {
            DB::transaction(function () use ($countries, $syria): void {
                $this->persistCountries($countries);
                $this->persistSyria($syria);
            });
            $this->info('Geography import applied transactionally.');
        } else {
            $this->info('Dry run only. No database rows were changed.');
        }

        $this->table(['Catalog', 'Records'], collect($counts)->map(fn (int $count, string $catalog): array => [$catalog, $count])->values()->all());

        return self::SUCCESS;
    }

    /** @return list<array{code: string, name_en: string, name_ar: string, sort_order: int}> */
    private function countries(string $source): array
    {
        $text = $this->readText($source);
        $rows = [];
        $order = 0;

        foreach (preg_split('/\R/', $text, -1, PREG_SPLIT_NO_EMPTY) as $line) {
            if (str_starts_with($line, '#')) {
                continue;
            }
            $parts = explode("\t", $line);
            if (count($parts) < 5) {
                continue;
            }
            $code = strtoupper(trim($parts[0]));
            $name = trim($parts[4]);
            if (! preg_match('/^[A-Z]{2}$/D', $code) || $name === '') {
                continue;
            }

            $arabic = class_exists('Locale') ? (\Locale::getDisplayRegion("und_{$code}", 'ar') ?: $name) : $name;
            $rows[] = [
                'code' => $code,
                'name_en' => $name,
                'name_ar' => $arabic,
                'sort_order' => $order += 10,
            ];
        }

        if (count($rows) < 200) {
            throw new \RuntimeException('The country source did not contain the expected worldwide ISO catalog.');
        }

        return $rows;
    }

    /** @return array{governorates: list<array>, districts: list<array>, subdistricts: list<array>, localities: list<array>} */
    private function syria(string $source): array
    {
        $records = [];
        foreach (['governorates', 'districts', 'subdistricts', 'localities'] as $name) {
            $payload = $this->readJsonArtifact($source, $name);
            $items = $payload['items'] ?? $payload;
            if (! is_array($items) || array_is_list($items) === false) {
                throw new \RuntimeException("The Syria {$name} artifact must contain a list of records.");
            }
            $records[$name] = $items;
        }

        foreach ($records as $name => $items) {
            foreach ($items as $item) {
                if (! is_array($item) || ! is_string($item['id'] ?? null) || ! is_array($item['name'] ?? null)) {
                    throw new \RuntimeException("The Syria {$name} artifact contains an invalid record.");
                }
            }
        }

        if (count($records['governorates']) !== 14 || count($records['districts']) !== 62 || count($records['subdistricts']) !== 272) {
            throw new \RuntimeException('The Syria source must contain 14 governorates, 62 districts and 272 subdistricts.');
        }

        return $records;
    }

    private function persistCountries(array $countries): void
    {
        foreach ($countries as $country) {
            $record = Country::firstOrNew(['code' => $country['code']]);
            if (! $record->exists) {
                $record->fill($country);
            }
            $record->is_active = true;
            $record->save();
        }
    }

    private function persistSyria(array $syria): void
    {
        $country = Country::firstOrCreate(['code' => 'SY'], [
            'name_ar' => 'سوريا', 'name_en' => 'Syria', 'sort_order' => 10, 'is_active' => true,
        ]);
        $root = Location::firstOrNew(['code' => 'sy']);
        $root->fill([
            'country_id' => $country->id, 'parent_id' => null, 'parent_location_type' => null,
            'location_type' => LocationType::Country, 'name_ar' => 'سوريا', 'name_en' => 'Syria',
            'is_active' => true, 'requires_client_confirmation' => false,
        ]);
        $root->save();

        $codeBySourceId = ['sy' => 'sy'];
        $this->persistLevel($syria['governorates'], LocationType::Governorate, $codeBySourceId, $country);
        $this->persistLevel($syria['districts'], LocationType::District, $codeBySourceId, $country);
        $this->persistLevel($syria['subdistricts'], LocationType::Subdistrict, $codeBySourceId, $country);
        $this->persistLevel($syria['localities'], null, $codeBySourceId, $country);
    }

    private function persistLevel(array $records, ?LocationType $fixedType, array &$codeBySourceId, Country $country): void
    {
        foreach ($records as $index => $record) {
            $sourceId = $record['id'];
            $type = $fixedType ?? (LocationType::tryFrom((string) ($record['kind'] ?? 'locality')) ?? LocationType::Locality);
            $code = $type === LocationType::Governorate
                ? (self::LEGACY_GOVERNORATE_CODES[$sourceId] ?? $sourceId)
                : $sourceId;
            $parentSourceId = match ($type) {
                LocationType::Governorate => 'sy',
                LocationType::District => $record['governorateId'] ?? null,
                LocationType::Subdistrict => $record['districtId'] ?? null,
                default => $record['subdistrictId'] ?? null,
            };
            $parentCode = $codeBySourceId[$parentSourceId] ?? null;
            if ($parentCode === null) {
                throw new \RuntimeException("Missing parent {$parentSourceId} for {$sourceId}.");
            }
            $parent = Location::where('code', $parentCode)->first();
            if (! $parent) {
                throw new \RuntimeException("Parent {$parentCode} was not persisted before {$code}.");
            }

            $recordModel = Location::firstOrNew(['code' => $code]);
            if (! $recordModel->exists) {
                $recordModel->fill([
                    'name_ar' => $record['name']['ar'] ?? $record['name']['en'],
                    'name_en' => $record['name']['en'] ?? $record['name']['ar'],
                    'sort_order' => ($index + 1) * 10,
                ]);
            }
            $recordModel->forceFill([
                'country_id' => $country->id,
                'parent_id' => $parent->id,
                'parent_location_type' => $parent->location_type->value,
                'location_type' => $type,
                'is_active' => true,
                'requires_client_confirmation' => false,
                'public_center_latitude' => isset($record['centroid']['latitude']) ? round((float) $record['centroid']['latitude'], 2) : null,
                'public_center_longitude' => isset($record['centroid']['longitude']) ? round((float) $record['centroid']['longitude'], 2) : null,
            ])->save();
            $codeBySourceId[$sourceId] = $code;
        }
    }

    private function readText(string $source): string
    {
        if (filter_var($source, FILTER_VALIDATE_URL)) {
            return Http::timeout(60)->get($source)->throw()->body();
        }
        if (! is_readable($source)) {
            throw new \RuntimeException("Geography source is not readable: {$source}");
        }

        return file_get_contents($source);
    }

    private function readJsonArtifact(string $source, string $name): array
    {
        $path = filter_var($source, FILTER_VALIDATE_URL)
            ? rtrim($source, '/')."/{$name}.json"
            : (is_dir($source) ? rtrim($source, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR."{$name}.json" : $source);
        try {
            $contents = $this->readText($path);
            if (filter_var($source, FILTER_VALIDATE_URL) && str_starts_with(rtrim($source, '/'), self::SYRIA_BASE_URL)) {
                $actual = hash('sha256', $contents);
                if (! hash_equals(self::SYRIA_SHA256[$name], $actual)) {
                    throw new \RuntimeException("The pinned Syria {$name} artifact failed its SHA-256 check.");
                }
            }
            $payload = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException("The Syria {$name} artifact is not valid JSON.", previous: $exception);
        }

        if (! is_array($payload)) {
            throw new \RuntimeException("The Syria {$name} artifact must decode to an object or list.");
        }

        return $payload;
    }
}
