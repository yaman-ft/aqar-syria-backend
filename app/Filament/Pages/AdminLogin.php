<?php

namespace App\Filament\Pages;

use App\Http\Middleware\RequirePanelSession;
use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;

class AdminLogin extends Login
{
    #[Unexposed]
    public function mount(): void
    {
        $user = auth('web')->user();
        if ($user instanceof User && $user->canAccessPanel(Filament::getPanel('admin'))
            && RequirePanelSession::authorizedSession(request(), $user)) {
            redirect()->intended(Filament::getUrl());
        }

        $this->form->fill();
    }

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        $response = parent::authenticate();
        if ($response !== null) {
            session()->put([
                'admin.panel_user' => auth('web')->id(),
                'admin.panel_session' => session()->getId(),
            ]);
        }

        return $response;
    }
}
