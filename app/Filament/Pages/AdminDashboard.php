<?php

namespace App\Filament\Pages;

use App\Filament\DashboardMetrics;
use App\Filament\Resources\ListingResource;
use App\Filament\Widgets\MarketplaceChart;
use App\Filament\Widgets\MarketplaceStats;
use App\Filament\Widgets\ModerationQueue;
use App\Filament\Widgets\PendingVerifications;
use App\Filament\Widgets\RecentTrustActivity;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;

class AdminDashboard extends Dashboard
{
    use HasFiltersForm;

    public static function getNavigationGroup(): ?string
    {
        return __('Overview');
    }

    public static function canAccess(): bool
    {
        return ListingResource::canViewAny();
    }

    public function getHeading(): string
    {
        return __('admin.dashboard.greeting', ['name' => auth('web')->user()->name]);
    }

    public function getSubheading(): string
    {
        return __('admin.dashboard.refreshed', ['time' => now('UTC')->locale(app()->getLocale())->isoFormat('LLL').' UTC']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refreshDashboard')->label(__('admin.dashboard.refresh'))->icon('heroicon-o-arrow-path')
                ->url(static::getUrl()),
            Action::make('systemHealth')->label(__('admin.dashboard.system_health'))->icon('heroicon-o-heart')
                ->visible(fn () => SystemHealth::canAccess())->url(SystemHealth::getUrl()),
        ];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')->label(__('Date range'))->options(DashboardMetrics::periods())
                ->default('30')->selectablePlaceholder(false),
        ]);
    }

    public function getWidgets(): array
    {
        $widgets = [MarketplaceStats::class, MarketplaceStats::make(['secondary' => true]), PendingVerifications::class, RecentTrustActivity::class];
        foreach (ModerationQueue::QUEUES as $queue => [$resource]) {
            if ($resource::canViewAny()) {
                $widgets[] = ModerationQueue::make(['queue' => $queue]);
            }
        }
        foreach (['registrations', 'publications', 'listing-status', 'governorates', 'verification', 'contacts'] as $metric) {
            if (MarketplaceChart::allowed($metric)) {
                $widgets[] = MarketplaceChart::make(['metric' => $metric]);
            }
        }

        return $widgets;
    }
}
