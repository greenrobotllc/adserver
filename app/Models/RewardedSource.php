<?php

namespace App\Models;

use App\Enums\RewardedSourceType;
use Database\Factories\RewardedSourceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry of a rewarded zone's waterfall.
 *
 * @property int $id
 * @property int $rewarded_zone_id
 * @property RewardedSourceType $type
 * @property string $name
 * @property int $priority
 * @property int $weight
 * @property bool $enabled
 * @property int $floor_ecpm_micros
 * @property string|null $network_unit_key
 * @property string|null $client_network
 * @property string|null $client_unit_id
 * @property string|null $client_platforms
 * @property string|null $format
 * @property string|null $media_url
 * @property string|null $media_type
 * @property int|null $duration_seconds
 * @property int|null $min_view_seconds
 * @property string|null $headline
 * @property string|null $body
 * @property string|null $cta
 * @property string|null $icon_url
 * @property string|null $advertiser
 * @property string|null $landing_url
 */
class RewardedSource extends Model
{
    /** @use HasFactory<RewardedSourceFactory> */
    use HasFactory;

    protected $fillable = [
        'type', 'name', 'priority', 'weight', 'enabled', 'floor_ecpm_micros',
        'network_unit_key', 'allow_exchange',
        'client_network', 'client_unit_id', 'client_platforms',
        'format', 'media_url', 'media_type', 'duration_seconds', 'min_view_seconds',
        'headline', 'body', 'cta', 'icon_url', 'advertiser', 'landing_url',
    ];

    protected function casts(): array
    {
        return [
            'type' => RewardedSourceType::class,
            'priority' => 'integer',
            'weight' => 'integer',
            'enabled' => 'boolean',
            'allow_exchange' => 'boolean',
            'floor_ecpm_micros' => 'integer',
            'duration_seconds' => 'integer',
            'min_view_seconds' => 'integer',
        ];
    }

    /** @return BelongsTo<RewardedZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(RewardedZone::class, 'rewarded_zone_id');
    }

    /** @return list<string> */
    public function clientPlatforms(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->client_platforms))));
    }
}
