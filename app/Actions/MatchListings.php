<?php

namespace App\Actions;

use App\Models\Amenity;
use App\Models\Currency;
use App\Models\Listing;
use App\Models\Location;
use App\Models\PropertyPreference;
use App\Models\PropertyType;
use Illuminate\Validation\ValidationException;

class MatchListings
{
    public function __construct(private ListingSearch $search, private PreferenceCriteria $criteria) {}

    public function results(PropertyPreference $profile, array $params): array
    {
        $profile->loadCount(['attributes', 'amenities', 'locations']);
        if ($profile->attributes_count + $profile->amenities_count > 64 || $profile->locations_count > 128) {
            throw ValidationException::withMessages(['preference_id' => 'Matching supports up to 64 criteria and 128 locations.']);
        }
        $profile->load(PropertyPreference::CRITERIA_RELATIONS);
        $criteria = $profile->criteria();
        $locations = $criteria['location_ids'];
        $type = PropertyType::active()->find($profile->property_type_id);
        if (! $type || ! $locations || Location::publicReference()->where('requires_client_confirmation', false)->whereKey($locations)->count() !== count($locations)
            || Amenity::active()->whereKey(array_column($criteria['amenities'], 'amenity_id'))->count() !== count($criteria['amenities'])) {
            throw ValidationException::withMessages(['preference_id' => 'Update unavailable catalog selections.']);
        }

        $filters = $profile->only(['purpose', 'property_type_id', 'min_area', 'max_area', 'min_price', 'max_price']) + ['location_ids' => $locations];
        $budget = $profile->min_price !== null || $profile->max_price !== null;
        if ($budget) {
            if (! Currency::active()->whereKey($profile->currency_id)->exists()) {
                throw ValidationException::withMessages(['preference_id' => 'Update the budget currency.']);
            }
            $filters['currency_id'] = $profile->currency_id;
        }
        if (isset($params['rental_period']) && $profile->purpose !== 'rent') {
            throw ValidationException::withMessages(['rental_period' => 'Rental period applies to rent only.']);
        }
        if ($profile->purpose === 'rent' && $budget && empty($params['rental_period'])) {
            throw ValidationException::withMessages(['rental_period' => 'Specify the period of the rent budget.']);
        }
        $query = $this->search->query($filters + ['rental_period' => $params['rental_period'] ?? null]);
        $checks = [];
        foreach ($this->criteria->prepare($type, $criteria['attributes'], public: true) as [$fields,$options]) {
            $id = $fields['attribute_id'];
            $checks[] = ['attribute.'.$id, $fields['importance'], $this->search->attribute($fields, $options), $this->search->fact($id), 'attribute'];
        }
        foreach ($criteria['amenities'] as $amenity) {
            $id = $amenity['amenity_id'];
            $checks[] = ['amenity.'.$id, $amenity['importance'], $this->search->amenity($id), null, 'amenity'];
        }

        $labels = [];
        $terms = [];
        $denominator = 0;
        foreach ($checks as $index => [$key,$importance,$match,$known,$kind]) {
            $alias = 'criterion_'.$index;
            $labels[$alias] = [$key, $importance];
            if ($importance === 'required') {
                $query->whereExists($match)->selectRaw("1 AS $alias");

                continue;
            }
            $fallback = $known ? 'CASE WHEN EXISTS ('.$known->toSql().') THEN 0 ELSE -1 END' : '0';
            $query->selectRaw('CASE WHEN EXISTS ('.$match->toSql().") THEN 1 ELSE $fallback END AS $alias",
                [...$match->getBindings(), ...($known?->getBindings() ?? [])]);
            if ($importance === 'preferred') {
                $weight = max(1, min(100, (int) config('preferences.'.$kind.'_weight', 1)));
                $terms[] = "CASE WHEN $alias = 1 THEN $weight ELSE 0 END";
                $denominator += $weight;
            }
        }
        $ranked = Listing::query()->fromSub($query, 'listings')->select('listings.*')
            ->selectRaw(($terms ? implode(' + ', $terms) : '0').' AS matched_weight')
            ->orderByDesc('matched_weight')->orderByDesc('published_at')->orderByDesc('id')
            ->with(['property.trustedPublicCenter', 'property.publicCenterDistrict.trustedCityCenter', 'reviewedImages']);

        return [$ranked->simplePaginate((int) ($params['per_page'] ?? 20), page: (int) ($params['page'] ?? 1))->withQueryString(), $labels, $denominator];
    }
}
