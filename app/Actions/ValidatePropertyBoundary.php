<?php

namespace App\Actions;

use App\Enums\LocationType;
use App\Models\Location;

class ValidatePropertyBoundary
{
    private const SHAPE_CODES = [
        'damascus' => 'SYR-DI', 'rif-dimashq' => 'SYR-RD', 'aleppo' => 'SYR-HL',
        'homs' => 'SYR-HI', 'hama' => 'SYR-HM', 'latakia' => 'SYR-LA',
        'idlib' => 'SYR-ID', 'hasakah' => 'SYR-HA', 'deir-ez-zor' => 'SYR-DY',
        'tartus' => 'SYR-TA', 'raqqa' => 'SYR-RA', 'daraa' => 'SYR-DR',
        'suwayda' => 'SYR-SU', 'quneitra' => 'SYR-QU',
    ];

    public function contains(Location $location, float $longitude, float $latitude): ?bool
    {
        $geometry = $this->geometry($location);
        if ($geometry === null) {
            return null;
        }
        $polygons = $geometry['type'] === 'Polygon' ? [$geometry['coordinates']] : $geometry['coordinates'];
        foreach ($polygons as $polygon) {
            if ($this->inPolygon($polygon, $longitude, $latitude)) {
                return true;
            }
        }

        return false;
    }

    public function geometry(Location $location): ?array
    {
        $governorate = $location;
        for ($depth = 0; $governorate !== null && $depth < 5; $depth++, $governorate = $governorate->parent) {
            if ($governorate->location_type === LocationType::Governorate) {
                break;
            }
        }

        if ($governorate?->location_type !== LocationType::Governorate) {
            return null;
        }
        $code = self::SHAPE_CODES[str_replace(['sy-', '-governorate'], '', $governorate->code)] ?? null;
        if ($code === null) {
            return null;
        }

        $collection = json_decode(file_get_contents(resource_path('geography/syria-adm1.geojson')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($collection['features'] as $feature) {
            if ($feature['properties']['shapeISO'] === $code) {
                return $feature['geometry'];
            }
        }

        return null;
    }

    private function inPolygon(array $polygon, float $x, float $y): bool
    {
        if (! $this->inRing($polygon[0], $x, $y)) {
            return false;
        }
        foreach (array_slice($polygon, 1) as $hole) {
            if ($this->inRing($hole, $x, $y)) {
                return false;
            }
        }

        return true;
    }

    private function inRing(array $ring, float $x, float $y): bool
    {
        $inside = false;
        foreach ($ring as $index => [$ax, $ay]) {
            if ($index === 0) {
                continue;
            }
            [$bx, $by] = $ring[$index - 1];
            if (abs(($x - $ax) * ($by - $ay) - ($y - $ay) * ($bx - $ax)) < 1e-12
                && $x >= min($ax, $bx) && $x <= max($ax, $bx) && $y >= min($ay, $by) && $y <= max($ay, $by)) {
                return true;
            }
            if (($ay > $y) !== ($by > $y) && $x < ($bx - $ax) * ($y - $ay) / ($by - $ay) + $ax) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}
