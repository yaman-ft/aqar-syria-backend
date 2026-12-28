<?php

namespace App\Filament;

use App\Enums\LocationType;
use App\Models\Listing;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardMetrics
{
    public static function periods(): array
    {
        return [
            'today' => __('admin.dashboard.today'),
            '7' => __('Last 7 days'),
            '30' => __('Last 30 days'),
            '90' => __('Last 90 days'),
            '12m' => __('Last 12 months'),
        ];
    }

    public static function start(Carbon $now, mixed $period): Carbon
    {
        return match ($period) {
            'today' => $now->copy()->startOfDay(),
            '7' => $now->copy()->startOfDay()->subDays(6),
            '90' => $now->copy()->startOfDay()->subDays(89),
            '12m' => $now->copy()->startOfMonth()->subMonths(11),
            default => $now->copy()->startOfDay()->subDays(29),
        };
    }

    public static function selection(mixed $period): string
    {
        return (is_string($period) || is_int($period)) && array_key_exists($period, static::periods())
            ? (string) $period
            : '30';
    }

    public static function series(Builder $query, string $column, mixed $period): array
    {
        $now = now('UTC');
        $start = static::start($now, $period);
        $monthly = $period === '12m';
        $expression = $monthly ? "SUBSTR(CAST($column AS text), 1, 7)" : "DATE($column)";
        $counts = $query->whereBetween($column, [$start, $now])
            ->selectRaw("$expression AS bucket, COUNT(*) AS total")->groupBy('bucket')->pluck('total', 'bucket');
        $buckets = [];
        for ($date = $start; $date <= $now; $monthly ? $date->addMonth() : $date->addDay()) {
            $key = $date->format($monthly ? 'Y-m' : 'Y-m-d');
            $buckets[$key] = (int) ($counts[$key] ?? 0);
        }

        return $buckets;
    }

    public static function listingStatuses(): Collection
    {
        $classified = Listing::query()->selectRaw(
            "CASE WHEN publication_status = 'published' AND expires_at <= ? THEN 'expired' ELSE publication_status END AS effective_status",
            [now('UTC')->format('Y-m-d H:i:s.u')],
        );

        return DB::query()->fromSub($classified, 'classified')->selectRaw('effective_status, COUNT(*) AS total')
            ->groupBy('effective_status')->pluck('total', 'effective_status');
    }

    public static function propertiesByGovernorate(): Collection
    {
        return Property::query()
            ->join('locations as leaf', 'leaf.id', '=', 'properties.location_id')
            ->leftJoin('locations as parent', 'parent.id', '=', 'leaf.parent_id')
            ->leftJoin('locations as ancestor', 'ancestor.id', '=', 'parent.parent_id')
            ->join('locations as governorate', function ($join): void {
                $join->on('governorate.id', '=', DB::raw("CASE leaf.location_type WHEN 'governorate' THEN leaf.id WHEN 'city' THEN parent.id WHEN 'district' THEN ancestor.id END"))
                    ->where('governorate.location_type', LocationType::Governorate->value);
            })
            ->join('countries', 'countries.id', '=', 'governorate.country_id')
            ->where('countries.code', 'SY')
            ->selectRaw('governorate.id, governorate.name_ar, governorate.name_en, COUNT(*) AS total')
            ->groupBy('governorate.id', 'governorate.name_ar', 'governorate.name_en', 'governorate.sort_order')
            ->orderBy('governorate.sort_order')->orderBy('governorate.id')->toBase()->get();
    }
}
