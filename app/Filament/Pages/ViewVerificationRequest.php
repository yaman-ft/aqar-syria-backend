<?php

namespace App\Filament\Pages;

use App\Filament\Resources\VerificationRequestResource;
use Filament\Resources\Pages\ViewRecord;

class ViewVerificationRequest extends ViewRecord
{
    protected static string $resource = VerificationRequestResource::class;

    protected function getHeaderActions(): array
    {
        return array_map(fn ($action) => $action->record($this->getRecord()), VerificationRequestResource::decisions());
    }

    public function getTitle(): string
    {
        return __('Verification request #:id', ['id' => $this->getRecord()->getKey()]);
    }
}
