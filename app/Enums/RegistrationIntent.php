<?php

namespace App\Enums;

enum RegistrationIntent: string
{
    case Seeker = 'seeker';
    case Owner = 'owner';
    case Company = 'company';

    public function initialRole(): ?AuthorizationRole
    {
        return match ($this) {
            self::Seeker => AuthorizationRole::PropertySeeker,
            self::Owner => AuthorizationRole::PropertyOwner,
            self::Company => null,
        };
    }
}
