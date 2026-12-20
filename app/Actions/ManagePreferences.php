<?php

namespace App\Actions;

use App\Models\Amenity;
use App\Models\Currency;
use App\Models\Location;
use App\Models\PropertyPreference;
use App\Models\PropertyType;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManagePreferences
{
    public function __construct(private PreferenceCriteria $criteria) {}

    public function execute(User $actor, string $operation, ?string $id = null, array $input = []): ?PropertyPreference
    {
        return DB::transaction(function () use ($actor, $operation, $id, $input) {
            $user = User::lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($user)->authorize('manage', PropertyPreference::class);
            $profiles = $user->preferences();
            $record = $id === null ? $profiles->make() : $profiles->findOrFail($id);
            if ($operation === 'delete') {
                $record->delete();
            } elseif ($operation === 'default') {
                if (! $record->is_active) {
                    throw ValidationException::withMessages(['is_active' => 'Activate the profile first.']);
                }
                $user->preferences()->where('is_default', true)->update(['is_default' => false]);

                $user->preferences()->whereKey($id)->update(['is_default' => true]);
            } else {
                $creating = ! $record->exists;
                if ($creating && $profiles->count() >= config('preferences.max_profiles_per_user')) {
                    throw ValidationException::withMessages(['preferences' => 'Profile limit reached.']);
                }
                $this->save($record, $input, $creating);
                if ($creating) {
                    $profile = $user->profile()->firstOrCreate();
                    if ($profile->onboarding_completed_at === null) {
                        $profile->update(['onboarding_completed_at' => now()]);
                    }
                }
            }
            if (! $user->preferences()->where('is_default', true)->exists()) {
                $replacement = $user->preferences()->where('is_active', true)->orderBy('id')->first();
                $replacement?->forceFill(['is_default' => true])->save();
            }

            return $operation === 'delete' ? null : $record->refresh()->load(PropertyPreference::CRITERIA_RELATIONS);
        }, 3);
    }

    private function save(PropertyPreference $record, array $input, bool $creating): void
    {
        $record->fill(Arr::except($input, ['attributes', 'amenities', 'location_ids']));
        $type = PropertyType::active()->find($record->property_type_id);
        if (! $type) {
            throw ValidationException::withMessages(['property_type_id' => 'Choose an active property type.']);
        }
        $record->name ??= $type->name_ar.' '.($record->purpose === 'rent' ? 'للإيجار' : 'للبيع');
        $record->is_active ??= true;
        if (! $record->is_active) {
            $record->is_default = false;
        }
        if (($record->min_price !== null || $record->max_price !== null || $record->currency_id !== null)
            && ! Currency::active()->whereKey($record->currency_id)->exists()) {
            throw ValidationException::withMessages(['currency_id' => 'Choose an active currency for the price.']);
        }
        foreach (['price', 'area'] as $field) {
            $min = $record->getAttribute('min_'.$field);
            $max = $record->getAttribute('max_'.$field);
            if ($min !== null && $max !== null && $min > $max) {
                throw ValidationException::withMessages(['max_'.$field => 'Maximum is below minimum.']);
            }
        }
        $old = $creating ? [] : $record->load(PropertyPreference::CRITERIA_RELATIONS)->criteria();
        $locations = array_map('strtolower', $input['location_ids'] ?? $old['location_ids']);
        if (Location::publicReference()->where('requires_client_confirmation', false)->whereKey($locations)->count() !== count($locations)) {
            throw ValidationException::withMessages(['location_ids' => 'Choose available confirmed locations.']);
        }
        $amenities = $input['amenities'] ?? $old['amenities'] ?? [];
        if (Amenity::active()->whereKey(array_column($amenities, 'amenity_id'))->count() !== count($amenities)) {
            throw ValidationException::withMessages(['amenities' => 'Choose active amenities.']);
        }
        $rows = $this->criteria->prepare($type, $input['attributes'] ?? $old['attributes'] ?? []);
        $record->save();
        if (isset($input['location_ids'])) {
            $record->locations()->sync($locations);
        }
        if (isset($input['amenities'])) {
            $record->amenities()->sync(collect($amenities)->mapWithKeys(fn ($a) => [$a['amenity_id'] => ['importance' => $a['importance'] ?? 'preferred']])->all());
        }
        if (isset($input['attributes'])) {
            $record->attributes()->delete();
            foreach ($rows as [$fields,$options]) {
                $criterion = $record->attributes()->create($fields);
                $criterion->options()->syncWithPivotValues($options, ['attribute_id' => $fields['attribute_id']]);
            }
        }
    }
}
