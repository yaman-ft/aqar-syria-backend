<?php

namespace App\Http\Controllers;

use App\Actions\UpdatePersonalProfile;
use App\Http\Requests\UpdateMeRequest;
use App\Http\Resources\UserResource;

class UpdateMeController
{
    public function __invoke(UpdateMeRequest $request, UpdatePersonalProfile $action): UserResource
    {
        return new UserResource($action->execute($request->user(), $request->validated()));
    }
}
