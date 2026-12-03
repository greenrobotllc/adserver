<?php

namespace App\Models;

use App\Enums\Platform;
use App\Enums\ProviderType;
use Database\Factories\AdZoneFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An ad zone (placement). Public serving: /getad/{id} (web) and
 * /getadmobile/{id} (native apps).
 *
 * @property int $id
 * @property string $name
 * @property Platform $platform
 * @property int $width
 * @property int $height
 */
#[Table('ad_zones')]
#[Fillable(['name', 'platform', 'width', 'height'])]
class AdZone extends Model
{
    /** @use HasFactory<AdZoneFactory> */
    use HasFactory;

    protected $attributes = [
        'platform' => 0,
        'width' => 728,
        'height' => 90,
    ];

    protected function casts(): array
    {
        return [
            'platform' => Platform::class,
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    /**
     * @return HasMany<AdZoneMapping, $this>
     */
    public function mappings(): HasMany
    {
        return $this->hasMany(AdZoneMapping::class, 'adzone');
    }

    /**
     * Mappings that may be served (retired providers such as MoPub excluded).
     *
     * @return HasMany<AdZoneMapping, $this>
     */
    public function servableMappings(): HasMany
    {
        return $this->mappings()->whereIn('type', ProviderType::servableValues());
    }
}
