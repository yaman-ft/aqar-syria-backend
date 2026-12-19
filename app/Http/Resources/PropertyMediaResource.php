<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PropertyMediaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $params = ['property' => $this->property_id, 'media' => $this->id];

        return [
            ...$this->resource->only(['id', 'property_id', 'alt_text', 'is_cover', 'sort_order', 'mime_type', 'file_size', 'width', 'height', 'uploaded_by', 'created_at', 'updated_at']),
            'media_type' => $this->type, 'original_filename' => $this->original_filename,
            'url' => route('properties.media.file', $params + ['variant' => 'display'], false),
            'thumbnail_url' => route('properties.media.file', $params + ['variant' => 'thumbnail'], false),
        ];
    }
}
