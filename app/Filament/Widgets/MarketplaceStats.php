<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ListingRenewalResource;
use App\Filament\Resources\ListingReportResource;
use App\Filament\Resources\ListingResource;
use App\Filament\Resources\OrganizationApplicationResource;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\VerificationRequestResource;
use App\Models\Listing;
use App\Models\ListingRenewal;
use App\Models\ListingReport;
use App\Models\Organization;
use App\Models\User;
use App\Models\VerificationRequest;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class MarketplaceStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return ListingResource::canViewAny();
    }

    protected function getStats(): array
    {
        abort_unless(static::canView(), 403);
        $stats = [
            Stat::make(__('Public listings'), Listing::publiclyVisible()->count())->url(ListingResource::getUrl()),
            Stat::make(__('Pending listing reviews'), Listing::query()->where('publication_status', 'pending_review')->count())->url(ListingResource::getUrl()),
            Stat::make(__('Pending renewals'), ListingRenewal::query()->where('status', 'pending')->count())->url(ListingRenewalResource::getUrl()),
            Stat::make(__('Active organizations'), Organization::query()->where('status', 'active')->count()),
            Stat::make(__('Pending applications'), Organization::query()->whereNotNull('application_submitted_at')->where('status', 'pending')->count())
                ->url(OrganizationApplicationResource::getUrl()),
        ];
        if (UserResource::canViewAny()) {
            $stats[] = Stat::make(__('Users'), User::query()->count())->url(UserResource::getUrl());
            $stats[] = Stat::make(__('Active users'), User::query()->where('status', 'active')->count())->url(UserResource::getUrl());
        }
        if (VerificationRequestResource::canViewAny()) {
            $stats[] = Stat::make(__('Pending verifications'), VerificationRequest::query()->where('status', 'pending_review')->count())
                ->url(VerificationRequestResource::getUrl());
        }
        if (ListingReportResource::canViewAny()) {
            $stats[] = Stat::make(__('Open reports'), ListingReport::query()->whereIn('status', ['open', 'under_review'])->count())
                ->url(ListingReportResource::getUrl());
        }

        return $stats;
    }
}
