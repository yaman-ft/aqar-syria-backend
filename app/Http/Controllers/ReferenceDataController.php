<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexLocationsRequest;
use App\Http\Resources\AmenityResource;
use App\Http\Resources\CurrencyResource;
use App\Http\Resources\LocationResource;
use App\Http\Resources\PropertyAttributeResource;
use App\Http\Resources\ReferenceEntryResource;
use App\Models\Amenity;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Location;
use App\Models\PropertyType;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReferenceDataController extends Controller
{
    public function countries(): AnonymousResourceCollection
    {
        return ReferenceEntryResource::collection(Country::active()->displayOrder()->get());
    }

    public function locations(IndexLocationsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = Location::publicReference()->displayOrder();

        foreach (['country_id' => 'country_id', 'parent_id' => 'parent_id', 'type' => 'location_type'] as $filter => $column) {
            if (isset($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }

        return LocationResource::collection($query
            ->paginate($filters['per_page'] ?? 50, ['*'], 'page', $filters['page'] ?? 1)
            ->appends($request->safe()->except('page')));
    }

    public function currencies(): AnonymousResourceCollection
    {
        return CurrencyResource::collection(Currency::active()->displayOrder()->get());
    }

    public function propertyTypes(): AnonymousResourceCollection
    {
        return ReferenceEntryResource::collection(PropertyType::active()->displayOrder()->get());
    }

    public function propertyTypeAttributes(string $id): AnonymousResourceCollection
    {
        abort_if(filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false, 404);

        $type = PropertyType::active()->findOrFail((int) $id);
        $attributes = $type->attributes()
            ->active()
            ->wherePivot('is_visible', true)
            ->with(['options' => fn (HasMany $options) => $options->active()->displayOrder()])
            ->orderByPivot('sort_order')
            ->orderBy('attributes.code')
            ->get();

        return PropertyAttributeResource::collection($attributes);
    }

    public function amenities(): AnonymousResourceCollection
    {
        return AmenityResource::collection(Amenity::active()->displayOrder()->get());
    }
}
