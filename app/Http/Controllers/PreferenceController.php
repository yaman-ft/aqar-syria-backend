<?php

namespace App\Http\Controllers;

use App\Actions\ManagePreferences;
use App\Http\Requests\SavePreferenceRequest;
use App\Http\Resources\PropertyPreferenceResource as Resource;
use App\Models\PropertyPreference;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PreferenceController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('manage', PropertyPreference::class);

        return Resource::collection($request->user()->preferences()->with(PropertyPreference::CRITERIA_RELATIONS)->orderBy('id')->get());
    }

    public function show(Request $request, string $preference): Resource
    {
        Gate::authorize('manage', PropertyPreference::class);

        return new Resource($request->user()->preferences()->with(PropertyPreference::CRITERIA_RELATIONS)->findOrFail($preference));
    }

    public function store(SavePreferenceRequest $request, ManagePreferences $action)
    {
        return (new Resource($action->execute($request->user(), 'save', input: $request->validated())))->response()->setStatusCode(201);
    }

    public function update(SavePreferenceRequest $request, string $preference, ManagePreferences $action): Resource
    {
        return new Resource($action->execute($request->user(), 'save', $preference, $request->validated()));
    }

    public function destroy(Request $request, string $preference, ManagePreferences $action)
    {
        $action->execute($request->user(), 'delete', $preference);

        return response()->noContent();
    }

    public function setDefault(Request $request, string $preference, ManagePreferences $action): Resource
    {
        return new Resource($action->execute($request->user(), 'default', $preference));
    }
}
