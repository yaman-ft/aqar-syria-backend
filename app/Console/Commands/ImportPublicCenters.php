<?php

namespace App\Console\Commands;

use App\Actions\ValidatePropertyBoundary;
use App\Enums\LocationType;
use App\Models\Location;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ImportPublicCenters extends Command
{
    protected $signature = 'geography:import-public-centers {manifest?} {--apply : Write the reviewed reference centers}';

    protected $description = 'Validate and optionally apply reviewed Syrian city or district reference centers';

    public function handle(ValidatePropertyBoundary $boundary): int
    {
        $path = $this->argument('manifest') ?? resource_path('geography/public-centers.json');
        if (! is_readable($path)) {
            $this->error('The manifest is not readable.');

            return self::FAILURE;
        }
        try {
            $rows = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->error('The manifest must contain valid JSON.');

            return self::FAILURE;
        }

        $validated = Validator::make(['rows' => $rows], [
            'rows' => ['required', 'array', 'list', 'max:10000'],
            'rows.*.code' => ['required', 'string', 'distinct'],
            'rows.*.parent_code' => ['required', 'string'],
            'rows.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'rows.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'rows.*.source' => ['required', 'url:https'],
        ]);
        if ($validated->fails()) {
            $this->error($validated->errors()->first());

            return self::FAILURE;
        }

        $apply = $this->option('apply');
        $plan = DB::transaction(function () use ($validated, $boundary, $apply): ?array {
            $changes = [];
            foreach ($validated->validated()['rows'] as $row) {
                $query = Location::publicReference()->where('code', $row['code'])
                    ->whereHas('country', fn ($query) => $query->where('code', 'SY'))
                    ->with('parent.parent');
                $location = ($apply ? $query->lockForUpdate() : $query)->first();
                $latitude = round((float) $row['latitude'], 2);
                $longitude = round((float) $row['longitude'], 2);

                if (! $location || ! in_array($location->location_type, [LocationType::District, LocationType::City], true)
                    || $location->parent?->code !== $row['parent_code']
                    || $boundary->contains($location, $longitude, $latitude) !== true) {
                    $this->error('Invalid reference mapping or outside the supported governorate: '.$row['code']);

                    return null;
                }
                $location->forceFill([
                    'public_center_latitude' => $latitude,
                    'public_center_longitude' => $longitude,
                    'requires_client_confirmation' => false,
                ]);
                $changes[] = [$location, $row['source']];
            }

            return array_map(function (array $change) use ($apply): array {
                [$location, $source] = $change;
                $changed = $location->isDirty();
                if ($changed && $apply) {
                    $location->save();
                }

                return [$location->code, $source, $changed ? ($apply ? 'updated' : 'would update') : 'unchanged'];
            }, $changes);
        });

        if ($plan === null) {
            return self::FAILURE;
        }

        $this->table(['Reference code', 'Source', 'Result'], $plan);

        return self::SUCCESS;
    }
}
