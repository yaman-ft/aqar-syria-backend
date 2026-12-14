<?php

namespace App\Console\Commands;

use App\Actions\ManageListing;
use App\Enums\ListingStatus;
use App\Models\Listing;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class ExpireListings extends Command
{
    protected $signature = 'listings:expire';

    protected $description = 'Expire published listings whose publication window has ended';

    public function handle(ManageListing $action): int
    {
        $now = Carbon::now('UTC');
        Listing::query()->where('publication_status', ListingStatus::Published->value)
            ->where('expires_at', '<=', $now->format('Y-m-d H:i:s.u'))
            ->select('id')->chunkById(100, function ($listings) use ($action, $now): void {
                foreach ($listings as $listing) {
                    $action->expire($listing->id, $now);
                }
            });

        return self::SUCCESS;
    }
}
