<?php

namespace App\Enums;

enum ContactRequestStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Closed = 'closed';

    public function allows(self $target): bool
    {
        return match ($this) {
            self::New => in_array($target, [self::Contacted, self::Closed], true),
            self::Contacted => $target === self::Closed,
            self::Closed => false,
        };
    }
}
