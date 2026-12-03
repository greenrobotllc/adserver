<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Served-impression counter per ad, provider type, zone and day.
 *
 * @property int $ad_id
 * @property string $type ProviderType value
 * @property int $adzone
 * @property string $date Y-m-d in the admin's configured timezone
 * @property int $views
 */
#[Table('daily_views')]
#[Fillable(['ad_id', 'type', 'adzone', 'date'])]
class DailyView extends Model
{
    protected $attributes = [
        'views' => 0,
    ];

    /**
     * @return BelongsTo<AdZone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(AdZone::class, 'adzone');
    }
}
