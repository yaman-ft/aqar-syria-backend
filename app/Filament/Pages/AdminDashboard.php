<?php

namespace App\Filament\Pages;

use App\Filament\DashboardMetrics;
use App\Filament\Resources\ListingResource;
use App\Filament\Widgets\MarketplaceChart;
use App\Filament\Widgets\MarketplaceStats;
use App\Filament\Widgets\PendingVerifications;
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

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')->label(__('Date range'))->options(DashboardMetrics::periods())
                ->default('30')->selectablePlaceholder(false),
        ]);
    }

    public function getWidgets(): array
    {
        $widgets = [MarketplaceStats::class, PendingVerifications::class];
        foreach (['registrations', 'publications', 'listing-status', 'governorates', 'verification', 'contacts'] as $metric) {
            if (MarketplaceChart::allowed($metric)) {
                $widgets[] = MarketplaceChart::make(['metric' => $metric]);
            }
        }

        return $widgets;
    }
}
