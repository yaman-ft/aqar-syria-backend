<?php

namespace App\Actions;

use App\Models\Listing;
use App\Models\Media;
use Illuminate\Support\Facades\DB;

class SnapshotListingImages
{
    // Called with the property and listing locked during submission.
    public function execute(Listing $listing): void
    {
        $rows = Media::query()->managedImages()->where('property_id', $listing->property_id)->get()
            ->map(fn (Media $image) => [
                'listing_id' => $listing->id, 'property_id' => $listing->property_id, 'media_id' => $image->id,
                'alt_text' => $image->alt_text, 'is_cover' => $image->is_cover, 'sort_order' => $image->sort_order,
            ])->all();

        DB::table('listing_media')->where('listing_id', $listing->id)->delete();
        if ($rows !== []) {
            DB::table('listing_media')->insert($rows);
        }
    }
}
