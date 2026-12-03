<?php

namespace App\Enums;

/**
 * Value of ad_zones.platform.
 */
enum Platform: int
{
    case Web = 0;
    case Ios = 1;
    case Android = 2;

    public function label(): string
    {
        return match ($this) {
            self::Web => 'Web',
            self::Ios => 'iOS',
            self::Android => 'Android',
        };
    }

    public function isMobileApp(): bool
    {
        return $this !== self::Web;
    }
}
