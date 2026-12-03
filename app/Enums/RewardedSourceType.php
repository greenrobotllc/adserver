<?php

namespace App\Enums;

/**
 * Where a rewarded zone's ad can come from. Stored in rewarded_sources.type.
 */
enum RewardedSourceType: string
{
    /** The Liberty ad network, asked server to server. */
    case Liberty = 'liberty';

    /** A house / cross-promotion creative issued by this adserver. */
    case House = 'house';

    /** A third-party SDK the app runs itself (iOS/Android); the SDK is told which. */
    case Client = 'client';

    public function label(): string
    {
        return match ($this) {
            self::Liberty => 'Liberty Ad Network',
            self::House => 'House / cross-promo ad',
            self::Client => 'Client SDK network (iOS/Android)',
        };
    }
}
