<x-filament-panels::page>
    <x-filament::section :heading="__('Operational counts')">
        <dl class="space-y-3">
            @foreach ($this->metrics() as $label => $count)
                <div class="flex items-center justify-between gap-4">
                    <dt>{{ $label }}</dt>
                    <dd>{{ $count }}</dd>
                </div>
            @endforeach
        </dl>
    </x-filament::section>

    <x-filament::section :heading="__('Configured schedule')">
        <p>{{ __('Expiration, reminders and notification dispatch are scheduled every minute. Orphaned media cleanup is scheduled daily.') }}</p>
        <p>{{ __('Runtime worker and scheduler status is unavailable in this panel.') }}</p>
    </x-filament::section>
</x-filament-panels::page>
