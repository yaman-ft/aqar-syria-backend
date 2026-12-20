<?php

namespace App\Actions;

use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdatePersonalProfile
{
    public function execute(User $actor, array $input): User
    {
        return DB::transaction(function () use ($actor, $input) {
            $user = User::lockForUpdate()->findOrFail($actor->id);
            abort_unless($user->isActive(), 403);
            $user->fill(Arr::only($input, ['first_name', 'last_name']));
            if ($user->isDirty(['first_name', 'last_name'])) {
                $user->name = trim($user->first_name.' '.$user->last_name);
                $user->save();
            }
            $profile = $user->profile()->firstOrNew();
            $profile->fill(Arr::except($input, ['first_name', 'last_name']));
            if ($profile->residence_location_id !== null && $profile->isDirty(['country_id', 'residence_location_id'])) {
                $locations = Location::publicReference()->whereKey($profile->residence_location_id);
                if ($profile->country_id !== null) {
                    $locations->where('country_id', $profile->country_id);
                }
                if (! $locations->exists()) {
                    throw ValidationException::withMessages(['residence_location_id' => 'Choose an available location in your country of residence.']);
                }
            }
            $profile->save();

            return $user->load('roles', 'profile');
        });
    }
}
