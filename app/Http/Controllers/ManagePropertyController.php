<?php

namespace App\Http\Controllers;

use App\Actions\SaveProperty;
use App\Http\Requests\SavePropertyRequest;
use App\Http\Resources\ManagedPropertyResource;
use App\Models\Organization;
use App\Models\Property;
use App\Policies\PropertyPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ManagePropertyController extends Controller
{
    public function index(Request $request, PropertyPolicy $policy): JsonResponse
    {
        $filters = $request->validate([
            'organization_id' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'between:1,10000'],
            'per_page' => ['sometimes', 'integer', 'between:1,30'],
        ]);
        $organization = isset($filters['organization_id']) ? Organization::findOrFail($filters['organization_id']) : null;
        $properties = $policy->visibleProperties($request->user(), $organization)
            ->with(SaveProperty::RELATIONS)->orderByRaw('created_at DESC NULLS LAST')->orderByDesc('id')
            ->simplePaginate($filters['per_page'] ?? 15)->withQueryString();

        return ManagedPropertyResource::collection($properties)->response()->header('Cache-Control', 'private, no-store');
    }

    public function store(SavePropertyRequest $request, SaveProperty $save): JsonResponse
    {
        $property = $save->execute($request->user(), $request->validated());

        return $this->resource($property)->setStatusCode(201);
    }

    public function show(Property $property): JsonResponse
    {
        Gate::authorize('view', $property);

        return $this->resource($property->load(SaveProperty::RELATIONS));
    }

    public function update(SavePropertyRequest $request, Property $property, SaveProperty $save): JsonResponse
    {
        return $this->resource($save->execute($request->user(), $request->validated(), $property));
    }

    public function destroy(Property $property): Response
    {
        DB::transaction(function () use ($property): void {
            $locked = $property->lockForMutation();
            Gate::authorize('delete', $locked);
            $locked->delete();
        }, attempts: 3);

        return response()->noContent();
    }

    private function resource(Property $property): JsonResponse
    {
        return ManagedPropertyResource::make($property)->response()->header('Cache-Control', 'private, no-store');
    }
}
