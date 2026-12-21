<?php

use App\Actions\QueueMarketplaceNotifications;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('listings:expire')->everyMinute()->withoutOverlapping(10);
Schedule::call(fn () => app(QueueMarketplaceNotifications::class)->reminders())
    ->name('listing-expiration-reminders')->everyMinute()->withoutOverlapping(10);
Schedule::call(fn () => app(QueueMarketplaceNotifications::class)->enqueue())
    ->name('marketplace-notification-outbox')->everyMinute()->withoutOverlapping(10);
Schedule::command('property-media:clean --orphaned')->daily()->withoutOverlapping(60);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
