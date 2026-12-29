<?php

namespace App\Console\Commands;

use App\Enums\LocationType;
use App\Enums\PropertyLocationVisibility;
use App\Models\Location;
use App\Models\Property;
use Illuminate\Console\Command;

class AuditPublicLocations extends Command
{
    protected $signature = 'geography:audit-public-locations';

    protected $description = 'Report reference coverage and approximate properties without a safe public point';

    public function handle(): int
    {
        $affected = [];
        $properties = Property::where('location_visibility', PropertyLocationVisibility::Approximate->value)
            ->with([...Property::PUBLIC_CENTER_RELATIONS, ...Property::PUBLIC_DIAGNOSTIC_RELATIONS])
            ->withCount(['listings as eligible_listings_count' => fn ($query) => $query->publiclyVisible()]);

        foreach ($properties->lazyById(250) as $property) {
            if ($property->publicCoordinates() !== []) {
                continue;
            }

            $reason = $property->publicLocationFailure();
            $code = $property->address?->code ?? '(missing or unclassified)';
            $affected[$reason][$code] ??= ['properties' => 0, 'eligible_listings' => 0];
            $affected[$reason][$code]['properties']++;
            $affected[$reason][$code]['eligible_listings'] += $property->eligible_listings_count;
        }

        $rows = [];
        foreach ($affected as $reason => $locations) {
            foreach ($locations as $code => $counts) {
                $rows[] = [$reason, $code, ...array_values($counts)];
            }
        }
        $this->table(['Reason', 'Reference code', 'Properties', 'Eligible listings'], $rows);
        $this->line('Affected properties: '.array_sum(array_column($rows, 2)));
        $this->line('Affected eligible listings: '.array_sum(array_column($rows, 3)));

        $governorates = Location::where('location_type', LocationType::Governorate->value)
            ->whereHas('country', fn ($query) => $query->where('code', 'SY'))->orderBy('code')->get();
        $trusted = Location::trustedCenter()->pluck('id')->flip();
        $rows = [];
        foreach ($governorates as $governorate) {
            $cities = Location::whereBelongsTo($governorate, 'parent')->get();
            $districts = Location::whereIn('parent_id', $cities->modelKeys())->get();
            $eligibleDistricts = $districts->filter(fn (Location $district) => $trusted->has($district->id)
                || ($district->is_active && ! $district->requires_client_confirmation && $trusted->has($district->parent_id)));
            $rows[] = [$governorate->code, $cities->count(), $cities->filter(fn (Location $city) => $trusted->has($city->id))->count(),
                $districts->count(), $eligibleDistricts->count()];
        }

        $this->table(['Governorate', 'Cities', 'Trusted cities', 'Districts', 'Districts with a usable center'], $rows);

        return self::SUCCESS;
    }
}
