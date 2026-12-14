<?php

namespace App\Http\Controllers;

use App\Enums\LocationType;
use App\Enums\PropertyAvailability;
use App\Http\Resources\PublicPropertyResource;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PropertyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:30'],
            'type' => ['sometimes', 'in:sale,rent'],
            'location_id' => ['sometimes', 'uuid'],
            'min_price' => ['sometimes', 'numeric', 'min:0'],
            'max_price' => ['sometimes', 'numeric', 'min:0'],
        ]);
        $query = $this->publicProperties();
        foreach (['type', 'location_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['min_price'])) {
            $query->where('price', '>=', $filters['min_price']);
        }
        if (isset($filters['max_price'])) {
            $query->where('price', '<=', $filters['max_price']);
        }

        $page = $query->orderByRaw('created_at DESC NULLS LAST')->orderByDesc('id')->simplePaginate($filters['per_page'] ?? 12, [
            'id', 'title', 'price', 'area', 'total_area', 'rooms', 'type', 'status', 'location_id', 'updated_at',
            'location_visibility', 'private_latitude', 'private_longitude',
        ], 'page', $filters['page'] ?? 1);

        return $this->respond($request, [
            'data' => PublicPropertyResource::collection($page->getCollection())->resolve($request),
            'meta' => ['page' => $page->currentPage(), 'has_more' => $page->hasMorePages()],
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $property = $this->publicProperties()->findOrFail($id);

        return $this->respond($request, ['data' => PublicPropertyResource::make($property)->resolve($request)]);
    }

    private function publicProperties(): Builder
    {
        return Property::query()->with(['address' => fn ($location) => $location->publicReference()
            ->whereIn('location_type', [LocationType::District->value, LocationType::City->value])
            ->where('requires_client_confirmation', false)
            ->whereBetween('public_center_latitude', [-90, 90])
            ->whereBetween('public_center_longitude', [-180, 180])])
            ->whereNotNull('title')->whereIn('status', ['published', 'featured'])
            ->where(fn (Builder $query) => $query->whereNull('availability_status')
                ->orWhere('availability_status', PropertyAvailability::Available->value));
    }

    private function respond(Request $request, array $payload): JsonResponse
    {
        $response = response()->json($payload);
        $response->setEtag(hash('sha256', $response->getContent()));
        $response->headers->set('Cache-Control', 'public, max-age=0, must-revalidate');
        $response->isNotModified($request);

        return $response;
    }
}
