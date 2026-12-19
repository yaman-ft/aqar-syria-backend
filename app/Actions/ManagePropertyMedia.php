<?php

namespace App\Actions;

use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToWriteFile;
use Throwable;

class ManagePropertyMedia
{
    public function __construct(private ProcessPropertyImage $processor) {}

    public function upload(User $actor, Property $property, array $files, ?string $alt): Collection
    {
        Gate::forUser($actor)->authorize('manageMedia', $property);
        $disk = config('property-media.disk');
        $paths = [];

        try {
            return $this->mutate($actor, $property, function (HasMany $images) use ($actor, $files, $alt, $disk, &$paths): Collection {
                $count = $images->getParent()->media()->where('type', 'image')->whereNull('removed_at')->count();
                abort_if($count + count($files) > config('property-media.max_images'), 409, 'The property image limit would be exceeded.');
                $sort = (clone $images)->max('sort_order') ?? -1;
                $records = collect();

                foreach ($files as $index => $file) {
                    $processed = $this->processor->execute($file);
                    $id = (string) Str::uuid();
                    $path = "images/{$id}.webp";
                    $thumbnail = "images/{$id}-thumb.webp";
                    $storage = Storage::disk($disk);

                    foreach ([$path => 'display', $thumbnail => 'thumbnail'] as $name => $variant) {
                        $paths[] = $name;
                        if (! $storage->put($name, $processed[$variant])) {
                            throw UnableToWriteFile::atLocation($name);
                        }
                    }

                    $image = new Media;
                    $image->forceFill([
                        'id' => $id,
                        'type' => 'image', 'url' => "urn:uuid:{$id}",
                        'storage_disk' => $disk, 'storage_path' => $path, 'thumbnail_path' => $thumbnail,
                        'original_filename' => Str::limit(preg_replace('/[\x00-\x1f\x7f]/', '', mb_scrub($file->getClientOriginalName(), 'UTF-8')), 255, ''),
                        'mime_type' => 'image/webp', 'file_size' => strlen($processed['display']),
                        'width' => $processed['width'], 'height' => $processed['height'],
                        'alt_text' => $alt, 'is_cover' => $index === 0 && $sort === -1,
                        'sort_order' => ++$sort, 'uploaded_by' => $actor->id,
                    ]);
                    $images->save($image);
                    $records->push($image);
                }

                return $records;
            });
        } catch (Throwable $exception) {
            foreach ($paths as $path) {
                try {
                    if (! Media::query()->where('storage_disk', $disk)->where(fn ($query) => $query
                        ->where('storage_path', $path)->orWhere('thumbnail_path', $path))->exists()) {
                        $this->deleteFiles($disk, [$path]);
                    }
                } catch (Throwable $cleanupFailure) {
                    report($cleanupFailure);
                }
            }
            if ($exception instanceof FilesystemException) {
                abort(503, 'Image storage is unavailable.');
            }

            throw $exception;
        }
    }

    public function update(User $actor, Property $property, string $id, ?string $alt): Media
    {
        return $this->mutate($actor, $property, function (HasMany $images) use ($id, $alt): Media {
            $image = $images->findOrFail($id);
            $image->forceFill(['alt_text' => $alt])->save();

            return $image;
        });
    }

    public function cover(User $actor, Property $property, string $id): Media
    {
        return $this->mutate($actor, $property, function (HasMany $images) use ($id): Media {
            $image = (clone $images)->findOrFail($id);
            if ($image->is_cover) {
                return $image;
            }
            $images->where('is_cover', true)->update(['is_cover' => false]);
            $image->forceFill(['is_cover' => true])->save();

            return $image;
        });
    }

    public function reorder(User $actor, Property $property, array $ids): Collection
    {
        return $this->mutate($actor, $property, function (HasMany $images) use ($ids): Collection {
            $current = $images->get()->keyBy('id');
            $ids = array_map(strtolower(...), $ids);
            if ($current->count() !== count($ids) || array_diff($ids, $current->keys()->all()) !== [] || count(array_unique($ids)) !== count($ids)) {
                throw ValidationException::withMessages(['media_ids' => 'Supply each current property image exactly once.']);
            }

            return collect($ids)->map(function (string $id, int $position) use ($current): Media {
                $image = $current->get($id);
                $image->forceFill(['sort_order' => $position])->save();

                return $image;
            });
        });
    }

    public function remove(User $actor, Property $property, string $id): void
    {
        $this->mutate($actor, $property, function (HasMany $images) use ($id): void {
            $image = $images->findOrFail($id);
            $image->forceFill(['removed_at' => now(), 'is_cover' => false])->save();
            DB::afterCommit(function () use ($image): void {
                try {
                    $this->purge($image);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        });
    }

    public function purge(Media $image): void
    {
        if ($this->deleteFiles($image->storage_disk, [$image->storage_path, $image->thumbnail_path])) {
            $image->forceFill(['files_deleted_at' => now()])->save();
        }
    }

    public function deleteFiles(string $disk, array $paths): bool
    {
        $allDeleted = true;
        foreach ($paths as $path) {
            try {
                $allDeleted = Storage::disk($disk)->delete($path) && $allDeleted;
            } catch (Throwable $exception) {
                report($exception);
                $allDeleted = false;
            }
        }

        return $allDeleted;
    }

    private function mutate(User $actor, Property $property, Closure $work): mixed
    {
        return DB::transaction(function () use ($actor, $property, $work): mixed {
            $locked = $property->lockForMutation();
            Gate::forUser($actor->fresh())->authorize('manageMedia', $locked);

            return $work($locked->media()->managedImages());
        });
    }
}
