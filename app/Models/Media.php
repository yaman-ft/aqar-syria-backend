<?php

namespace App\Models;

use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['url', 'type', 'duration'])]
class Media extends Model
{
    protected $hidden = ['storage_disk', 'storage_path', 'thumbnail_path', 'original_filename'];

    /** @use HasFactory<MediaFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'duration' => 'float',
            'is_cover' => 'boolean',
            'removed_at' => 'datetime',
            'files_deleted_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function managedImages(Builder $query): void
    {
        $query->where('media.type', 'image')->whereNotNull('media.storage_path')->whereNull('media.removed_at');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
