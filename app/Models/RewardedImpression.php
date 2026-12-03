<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A house ad shown (or about to be shown) to one device. Liberty network
 * impressions are tracked by the network itself.
 *
 * @property int $id
 * @property string $public_id
 * @property string $token_hash
 * @property int $rewarded_zone_id
 * @property int $rewarded_source_id
 * @property string $device_id
 * @property string $platform
 * @property string|null $ip_address
 * @property string|null $user_id
 * @property string|null $custom_data
 * @property int $min_view_seconds
 * @property Carbon $expires_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $clicked_at
 * @property string|null $transaction_id
 */
class RewardedImpression extends Model
{
    use MassPrunable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'clicked_at' => 'datetime',
            'min_view_seconds' => 'integer',
        ];
    }

    /** @return BelongsTo<RewardedZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(RewardedZone::class, 'rewarded_zone_id');
    }

    /** @return BelongsTo<RewardedSource, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(RewardedSource::class, 'rewarded_source_id');
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(35));
    }

    public static function findByToken(string $token): ?self
    {
        if (! preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return null;
        }

        return static::query()->where('token_hash', hash('sha256', $token))->first();
    }
}
