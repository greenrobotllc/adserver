<?php

namespace App\Models;

use Database\Factories\RewardedZoneFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A rewarded ad placement a game asks for by its public key (rz_…).
 *
 * @property int $id
 * @property string $name
 * @property string $public_key
 * @property string $secret
 * @property string $reward_type
 * @property int $reward_amount
 * @property int $rewards_per_device_per_day
 * @property string|null $callback_url
 * @property bool $auto_order
 * @property bool $enabled
 */
class RewardedZone extends Model
{
    /** @use HasFactory<RewardedZoneFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'reward_type', 'reward_amount', 'rewards_per_device_per_day',
        'callback_url', 'auto_order', 'enabled',
    ];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'reward_amount' => 'integer',
            'rewards_per_device_per_day' => 'integer',
            'auto_order' => 'boolean',
            'enabled' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $zone) {
            $zone->public_key ??= 'rz_'.Str::lower(Str::random(20));
            $zone->secret ??= Str::random(48);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    /** @return HasMany<RewardedSource, $this> */
    public function sources(): HasMany
    {
        return $this->hasMany(RewardedSource::class)->orderBy('priority')->orderBy('id');
    }

    public function rotateSecret(): string
    {
        $this->secret = Str::random(48);
        $this->save();

        return $this->secret;
    }
}
