<?php

namespace App\Models;

use App\Enums\ProviderType;
use App\Models\Concerns\BelongsToZone;
use Database\Factories\LsmFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * LifeStreet Media ad (head snippet + tag).
 *
 * @property int $id
 * @property string $name
 * @property string $adhead
 * @property string $adcode
 * @property int $views
 */
#[Table('l_s_ms')]
#[Fillable(['name', 'adhead', 'adcode'])]
class Lsm extends Model
{
    /** @use HasFactory<LsmFactory> */
    use BelongsToZone, HasFactory;

    protected $attributes = [
        'views' => 0,
    ];

    public static function providerType(): ProviderType
    {
        return ProviderType::Lsm;
    }
}
