<?php

namespace App\Models;

use App\Enums\ProviderType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Links one provider ad to one zone with a selection weight.
 *
 * Columns (legacy names kept): adzone -> ad_zones.id, add_id -> provider ad
 * id, type -> ProviderType value, weight -> decimal(5,3).
 *
 * @property int $id
 * @property int $adzone
 * @property int $add_id
 * @property string $type
 * @property float $weight
 */
#[Table('ad_zone_mappings')]
#[Fillable(['adzone', 'add_id', 'type', 'weight'])]
class AdZoneMapping extends Model
{
    protected $attributes = [
        'weight' => 1,
    ];

    protected function casts(): array
    {
        return [
            'adzone' => 'integer',
            'add_id' => 'integer',
            'weight' => 'float',
        ];
    }

    /**
     * @return BelongsTo<AdZone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(AdZone::class, 'adzone');
    }

    /**
     * The provider ad (Adsense, Lsm, Liberty, CustomAd, MoPub).
     */
    public function ad(): MorphTo
    {
        return $this->morphTo('ad', 'type', 'add_id');
    }

    public function providerType(): ?ProviderType
    {
        return ProviderType::tryFrom((string) $this->type);
    }
}
