<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingImageResource extends JsonResource
{
    public function __construct($resource, private ?string $slug = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $admin = $request->routeIs('listings.admin.media');
        $route = $admin ? 'listings.admin.media.file' : 'listings.media.file';
        $params = [
            $admin ? 'listing' : 'slug' => $admin ? $this->pivot->listing_id : $this->slug,
            'media' => $this->id,
        ];

        return [
            'id' => $this->id, 'alt_text' => $this->pivot->alt_text,
            'is_cover' => (bool) $this->pivot->is_cover, 'sort_order' => $this->pivot->sort_order,
            'width' => $this->width, 'height' => $this->height,
            'url' => route($route, $params + ['variant' => 'display'], false),
            'thumbnail_url' => route($route, $params + ['variant' => 'thumbnail'], false),
        ];
    }
}
