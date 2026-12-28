<?php

namespace App\Http\Controllers;

use App\Http\Resources\PublicPropertyResource;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PropertyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:30'],
            'type' => ['sometimes', 'in:sale,rent'],
            'location_id' => ['sometimes', 'uuid'],
            'currency_id' => ['required_with:min_price,max_price', 'integer', 'min:1', 'max:999999999999999999'],
            'min_price' => ['bail', 'sometimes', 'numeric', 'decimal:0,2', 'between:0,999999999999.99'],
            'max_price' => ['bail', 'sometimes', 'numeric', 'decimal:0,2', 'between:0,999999999999.99'],
        ]);
        if (isset($filters['min_price'], $filters['max_price']) && $filters['min_price'] > $filters['max_price']) {
            throw ValidationException::withMessages(['max_price' => 'The maximum price must be at least the minimum price.']);
        }

        $query = $this->publicProperties($filters);
        if (isset($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        $page = $query->orderByRaw('created_at DESC NULLS LAST')->orderByDesc('id')
            ->simplePaginate($filters['per_page'] ?? 12, ['*'], 'page', $filters['page'] ?? 1);
        $items = $page->getCollection()->filter(fn (Property $property) => $property->listings->isNotEmpty())->values();

        return response()->json([
            'data' => PublicPropertyResource::collection($items)->resolve($request),
            'meta' => ['page' => $page->currentPage(), 'has_more' => $page->hasMorePages()],
        ])->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $property = $this->publicProperties()->findOrFail($id);
        abort_if($property->listings->isEmpty(), 404);

        return response()->json(['data' => PublicPropertyResource::make($property)->resolve($request)])
            ->header('Cache-Control', 'no-store');
    }

    private function publicProperties(array $filters = []): Builder
    {
        $visible = function ($query) use ($filters): void {
            $query->publiclyVisible();
            foreach (['type' => ['purpose', '='], 'currency_id' => ['currency_id', '='], 'min_price' => ['price', '>='], 'max_price' => ['price', '<=']] as $filter => [$column, $operator]) {
                if (isset($filters[$filter])) {
                    $query->where($column, $operator, $filters[$filter]);
                }
            }
        };

        return Property::query()->whereHas('listings', $visible)->with([
            ...Property::PUBLIC_CENTER_RELATIONS,
            'listings' => function ($listings) use ($visible): void {
                $visible($listings);
                $listings->latest('published_at')->latest('id')->limit(1);
            },
        ]);
    }
}
