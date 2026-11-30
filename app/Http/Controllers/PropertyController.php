<?php

namespace App\Http\Controllers;

use App\Models\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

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
        ksort($filters);
        $key = 'api:v1:properties:'.hash('sha256', json_encode($filters));
        $payload = Cache::remember($key, 30, function () use ($filters) {
            $query = Property::query()->whereIn('status', ['published', 'featured']);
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
            $page = $query->select(['id', 'title', 'price', 'area', 'rooms', 'type', 'status', 'location_id', 'updated_at'])
                ->orderByDesc('id')->simplePaginate($filters['per_page'] ?? 12, ['*'], 'page', $filters['page'] ?? 1);

            return ['data' => $page->getCollection()->toArray(), 'meta' => ['page' => $page->currentPage(), 'has_more' => $page->hasMorePages()]];
        });

        return $this->respond($request, $payload);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $property = Property::query()->whereIn('status', ['published', 'featured'])->findOrFail($id);
        $payload = Cache::remember('api:v1:property:'.$id.':'.$property->updated_at->format('U.u'), 30,
            fn () => ['data' => array_intersect_key($property->toArray(), array_flip(['id', 'title', 'description', 'price', 'area', 'rooms', 'age', 'type', 'status', 'location', 'location_id', 'ai_estimated_price', 'updated_at']))]);

        return $this->respond($request, $payload);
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
