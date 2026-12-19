<?php

namespace App\Http\Controllers;

use App\Actions\ManagePropertyMedia;
use App\Http\Requests\UpdatePropertyMediaRequest;
use App\Http\Requests\UploadPropertyMediaRequest;
use App\Http\Resources\ListingImageResource;
use App\Http\Resources\PropertyMediaResource;
use App\Models\Listing;
use App\Models\Media;
use App\Models\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PropertyMediaController extends Controller
{
    public function index(Property $property): JsonResponse
    {
        Gate::authorize('manageMedia', $property);

        return PropertyMediaResource::collection($property->media()->managedImages()->orderBy('sort_order')->orderBy('id')->get())
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function store(UploadPropertyMediaRequest $request, Property $property, ManagePropertyMedia $action): JsonResponse
    {
        $files = $request->validated('images') ?? [$request->validated('image')];

        return PropertyMediaResource::collection($action->upload($request->user(), $property, $files, $request->validated('alt_text')))
            ->response()->setStatusCode(201)->header('Cache-Control', 'private, no-store');
    }

    public function update(UpdatePropertyMediaRequest $request, Property $property, string $media, ManagePropertyMedia $action): JsonResponse
    {
        return PropertyMediaResource::make($action->update($request->user(), $property, $media, $request->validated('alt_text')))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function cover(Request $request, Property $property, string $media, ManagePropertyMedia $action): JsonResponse
    {
        return PropertyMediaResource::make($action->cover($request->user(), $property, $media))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function reorder(UpdatePropertyMediaRequest $request, Property $property, ManagePropertyMedia $action): JsonResponse
    {
        return PropertyMediaResource::collection($action->reorder($request->user(), $property, $request->validated('media_ids')))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request, Property $property, string $media, ManagePropertyMedia $action): Response
    {
        $action->remove($request->user(), $property, $media);

        return response()->noContent();
    }

    public function privateFile(Property $property, string $media, string $variant): StreamedResponse
    {
        Gate::authorize('manageMedia', $property);

        return $this->stream($property->media()->managedImages()->findOrFail($media), $variant);
    }

    public function publicFile(string $slug, string $media, string $variant): StreamedResponse
    {
        $image = Media::query()->managedImages()->join('listing_media', 'listing_media.media_id', '=', 'media.id')
            ->whereColumn('media.property_id', 'listing_media.property_id')
            ->where('media.id', $media)
            ->whereIn('listing_media.listing_id', Listing::query()->publiclyVisible()->where('slug', $slug)->select('listings.id'))
            ->firstOrFail(['media.*']);

        return $this->stream($image, $variant);
    }

    public function reviewImages(string $listing): JsonResponse
    {
        Gate::authorize('access-platform-admin');

        return ListingImageResource::collection(Listing::findOrFail($listing)->reviewedImages()->get())
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function reviewFile(string $listing, string $media, string $variant): StreamedResponse
    {
        Gate::authorize('access-platform-admin');

        return $this->stream(Listing::findOrFail($listing)->reviewedImages()->where('media.id', $media)->firstOrFail(), $variant);
    }

    private function stream(Media $image, string $variant): StreamedResponse
    {
        try {
            $stream = Storage::disk($image->storage_disk)->readStream(
                $variant === 'thumbnail' ? $image->thumbnail_path : $image->storage_path
            );
        } catch (FilesystemException) {
            abort(404);
        }
        abort_unless(is_resource($stream), 404);

        return response()->stream(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
