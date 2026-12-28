<?php

namespace App\Filament\Pages;

use App\Filament\Resources\VerificationRequestResource;

class ViewVerificationRequest extends ViewAdminRecord
{
    protected static string $resource = VerificationRequestResource::class;

    public function getTitle(): string
    {
        return __('Verification request #:id', ['id' => $this->getRecord()->getKey()]);
    }
}
