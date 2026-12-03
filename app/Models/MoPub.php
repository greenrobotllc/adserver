<?php

namespace App\Models;

use App\Enums\ProviderType;
use App\Models\Concerns\BelongsToZone;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Legacy MoPub ad. MoPub shut down in 2022: these rows are never served and
 * there is no admin UI for them; the table is kept untouched.
 */
#[Table('mopubs')]
class MoPub extends Model
{
    use BelongsToZone;

    public static function providerType(): ProviderType
    {
        return ProviderType::MoPub;
    }
}
