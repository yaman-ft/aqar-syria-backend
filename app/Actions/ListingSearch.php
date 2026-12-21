<?php

namespace App\Actions;

use App\Models\Listing;
use App\Models\Location;
use App\Models\PropertyType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

class ListingSearch
{
    public function __construct(private PreferenceCriteria $criteria) {}

    public function query(array $filters): Builder
    {
        $query = Listing::query()->fromSub(Listing::query()->publiclyVisible(), 'listings')->select('listings.*')->join('properties as p', 'p.id', '=', 'listings.property_id');
        foreach (['purpose', 'currency_id', 'rental_period'] as $field) {
            if (isset($filters[$field])) {
                $query->where('listings.'.$field, $filters[$field]);
            }
        }
        if (isset($filters['keyword'])) {
            $literal = strtr($filters['keyword'], ['!' => '!!', '%' => '!%', '_' => '!_']);
            $query->whereRaw("LOWER(listings.title) LIKE LOWER(?) ESCAPE '!'", ['%'.$literal.'%']);
        }
        if (isset($filters['property_type_id'])) {
            $query->where('p.property_type_id', $filters['property_type_id']);
        }
        foreach (['min_price' => ['listings.price', '>='], 'max_price' => ['listings.price', '<='], 'min_area' => ['p.total_area', '>='], 'max_area' => ['p.total_area', '<=']] as $key => [$column,$op]) {
            if (isset($filters[$key])) {
                $query->where($column, $op, $filters[$key]);
            }
        }
        $ids = $filters['location_ids'] ?? [];
        if (isset($filters['location_id'])) {
            $ids[] = $filters['location_id'];
        }
        if ($ids || isset($filters['country_id'])) {
            $locations = Location::publicReference()->select('locations.id');
            if (isset($filters['country_id'])) {
                $locations->where('country_id', $filters['country_id']);
            }
            if ($ids) {
                $ids = array_map('strtolower', $ids);
                $locations->where(function ($q) use ($ids) {
                    $q->whereIn('locations.id', $ids)->orWhereIn('locations.parent_id', $ids);
                    foreach (['parent', 'parent.parent'] as $ancestor) {
                        $q->orWhereHas($ancestor, fn ($parent) => $parent->whereIn('parent_id', $ids));
                    }
                });
            }
            $query->whereIn('p.location_id', $locations);
        }
        foreach ($filters['amenity_ids'] ?? [] as $id) {
            $query->whereExists($this->amenity($id));
        }
        if (! empty($filters['attributes'])) {
            $type = PropertyType::active()->findOrFail($filters['property_type_id']);
            foreach ($this->criteria->prepare($type, $filters['attributes'], public: true) as [$fields,$options]) {
                $query->whereExists($this->attribute($fields, $options));
            }
        }

        return $query;
    }

    public function amenity(int $id): Query
    {
        return DB::table('property_amenities')->selectRaw('1')->whereColumn('property_id', 'listings.property_id')->where('amenity_id', $id);
    }

    public function fact(int $id): Query
    {
        return DB::table('property_attributes as fact')->selectRaw('1')->whereColumn('fact.property_id', 'listings.property_id')->where('fact.attribute_id', $id);
    }

    public function attribute(array $fields, array $options): Query
    {
        $query = $this->fact($fields['attribute_id']);
        $type = $fields['operand_type'];
        if ($type === 'single_select') {
            return $query->whereIn('fact.attribute_option_id', $options);
        }
        if ($type === 'multi_select') {
            return $query->whereExists(DB::table('property_attribute_options as selected')->selectRaw('1')
                ->whereColumn('selected.property_attribute_id', 'fact.id')->whereIn('selected.attribute_option_id', $options));
        }
        $column = 'value_'.$type;
        if ($fields['operator'] === 'between') {
            return $query->whereBetween('fact.'.$column, [$fields[$column], $fields['upper_'.$type]]);
        }
        $op = match ($fields['operator']) {
            'eq' => '=','gte' => '>=','lte' => '<='
        };

        return $query->where('fact.'.$column, $op, $fields[$column]);
    }

    public function order(Builder $query, string $sort): Builder
    {
        if (str_starts_with($sort, 'area_')) {
            $query->orderByRaw('CASE WHEN p.total_area IS NULL THEN 1 ELSE 0 END')->orderBy('p.total_area', $sort === 'area_asc' ? 'asc' : 'desc');
        } elseif (str_starts_with($sort, 'price_')) {
            $query->orderBy('listings.price', $sort === 'price_asc' ? 'asc' : 'desc');
        }
        $direction = $sort === 'oldest' ? 'asc' : 'desc';

        return $query->orderBy('listings.published_at', $direction)->orderBy('listings.id', $direction);
    }
}
