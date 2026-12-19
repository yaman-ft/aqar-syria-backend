<?php

namespace App\Console\Commands;

use App\Actions\ManagePropertyMedia;
use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanPropertyMedia extends Command
{
    protected $signature = 'property-media:clean {--orphaned : Remove unreferenced generated files older than 24 hours}';

    protected $description = 'Retry committed property image removals and optionally sweep orphaned files';

    public function handle(ManagePropertyMedia $action): int
    {
        Media::query()->whereNotNull('storage_path')->whereNotNull('removed_at')->whereNull('files_deleted_at')
            ->eachById($action->purge(...));

        if ($this->option('orphaned')) {
            $disk = config('property-media.disk');
            $cutoff = now()->subDay()->getTimestamp();
            foreach (Storage::disk($disk)->getDriver()->listContents('images', false) as $entry) {
                $path = $entry->path();
                if ($entry->isFile() && preg_match('/\Aimages\/[0-9a-f-]{36}(?:-thumb)?\.webp\z/', $path)
                    && $entry->lastModified() !== null && $entry->lastModified() < $cutoff
                    && ! Media::query()->where('storage_disk', $disk)->where(fn ($query) => $query
                        ->where('storage_path', $path)->orWhere('thumbnail_path', $path))->exists()) {
                    $action->deleteFiles($disk, [$path]);
                }
            }
        }

        return self::SUCCESS;
    }
}
