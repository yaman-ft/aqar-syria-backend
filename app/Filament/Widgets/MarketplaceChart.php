<?php

namespace App\Filament\Widgets;

use App\Filament\DashboardMetrics;
use App\Filament\Resources\ListingResource;
use App\Filament\Resources\PropertyResource;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\VerificationRequestResource;
use App\Models\ContactRequest;
use App\Models\Listing;
use App\Models\User;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

class MarketplaceChart extends ChartWidget
{
    use InteractsWithPageFilters;

    #[Locked]
    public string $metric;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '260px';

    public static function allowed(string $metric): bool
    {
        return match ($metric) {
            'registrations' => UserResource::canViewAny(),
            'publications', 'listing-status', 'contacts' => ListingResource::canViewAny(),
            'governorates' => PropertyResource::canViewAny(),
            'verification' => VerificationRequestResource::canViewAny(),
            default => false,
        };
    }

    public function getHeading(): string
    {
        return match ($this->metric) {
            'registrations' => __('User registrations'),
            'publications' => __('Listing publication activity'),
            'listing-status' => __('Listing statuses'),
            'governorates' => __('Physical properties by governorate'),
            'verification' => __('Verification requests'),
            'contacts' => __('Contact requests'),
        };
    }

    public function getDescription(): string|HtmlString
    {
        $description = match ($this->metric) {
            'publications' => __('Latest publication per listing during the selected period'),
            'listing-status', 'governorates', 'verification' => __('Current totals'),
            default => __('Selected period (UTC)'),
        };
        $selection = DashboardMetrics::selection($this->pageFilters['period'] ?? null);
        $destination = match ($this->metric) {
            'registrations' => UserResource::filteredUrl('registration', $selection),
            'publications', 'listing-status' => ListingResource::getUrl(),
            'governorates' => PropertyResource::getUrl(),
            'verification' => VerificationRequestResource::getUrl(),
            default => null,
        };

        return $destination && static::allowed($this->metric)
            ? new HtmlString(e($description).' · <a class="fi-link" href="'.e($destination).'">'.e(__('admin.dashboard.details')).'</a>')
            : $description;
    }

    protected function getType(): string
    {
        return match ($this->metric) {
            'listing-status', 'verification' => 'doughnut',
            'governorates', 'publications' => 'bar',
            default => 'line',
        };
    }

    protected function getData(): array
    {
        abort_unless(static::allowed($this->metric), 403);
        $period = DashboardMetrics::selection($this->pageFilters['period'] ?? null);
        $counts = match ($this->metric) {
            'registrations' => DashboardMetrics::series(User::query(), 'created_at', $period),
            'publications' => DashboardMetrics::series(Listing::query(), 'published_at', $period),
            'contacts' => DashboardMetrics::series(ContactRequest::query(), 'created_at', $period),
            'listing-status' => DashboardMetrics::listingStatuses()->mapWithKeys(fn ($count, $status) => [__(str($status)->headline()->toString()) => $count])->all(),
            'verification' => $this->verificationCounts(),
            'governorates' => DashboardMetrics::propertiesByGovernorate()->map(fn ($row) => [
                'label' => app()->isLocale('ar') ? ($row->name_ar ?: $row->name_en) : ($row->name_en ?: $row->name_ar), 'total' => $row->total,
            ])->all(),
        };
        $governorates = $this->metric === 'governorates';
        $labels = $governorates ? array_column($counts, 'label') : array_keys($counts);
        if (in_array($this->metric, ['registrations', 'publications', 'contacts'], true)) {
            $labels = array_map(fn (string $bucket) => Carbon::parse($bucket, 'UTC')
                ->locale(app()->getLocale())->isoFormat($period === '12m' ? 'MMM YYYY' : 'D MMM'), $labels);
        }

        return [
            'labels' => $labels,
            'datasets' => [[
                'label' => $this->getHeading(),
                'data' => array_map('intval', $governorates ? array_column($counts, 'total') : array_values($counts)),
                'backgroundColor' => $this->getType() === 'doughnut' ? ['#0F766E', '#14B8A6', '#F59E0B', '#DC2626', '#64748B', '#4F46E5', '#9333EA', '#0284C7'] : '#14B8A6',
                'borderColor' => $this->getType() === 'doughnut' ? '#FFFFFF' : '#0F766E',
            ]],
        ];
    }

    protected function getOptions(): array
    {
        return [
            'locale' => app()->getLocale(),
            'plugins' => ['legend' => [
                'display' => $this->getType() === 'doughnut',
                'position' => 'bottom',
                'rtl' => app()->isLocale('ar'),
            ]],
        ];
    }

    private function verificationCounts(): array
    {
        $counts = VerificationRequestResource::getEloquentQuery()
            ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $result = [];
        foreach (VerificationRequestResource::statusOptions() as $status => $label) {
            $result[$label] = $counts[$status] ?? 0;
        }

        return $result;
    }
}
