<?php

namespace App\Filament\Pages;

use App\Http\Middleware\RequirePanelSession;
use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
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
        if (session()->pull('admin.session_expired')) {
            Notification::make()->title(__('admin.session.expired'))->warning()->send();
        }
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->components([$this->getEmailFormComponent(), $this->getPasswordFormComponent()]);
    }

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        unset($this->data['remember']);
        $response = parent::authenticate();
        if ($response !== null) {
            $now = now()->getTimestamp();
            session()->put([
                'admin.panel_user' => auth('web')->id(),
                'admin.panel_session' => session()->getId(),
                'admin.authenticated_at' => $now,
                'admin.last_activity_at' => $now,
            ]);
        }

        return $response;
    }
}
