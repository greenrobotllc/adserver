<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $date
 * @property int $rewarded_zone_id
 * @property int $rewarded_source_id
 * @property int $requests
 * @property int $fills
 * @property int $starts
 * @property int $completions
 * @property int $clicks
 * @property int $revenue_micros
 */
class RewardedDailyStat extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'requests' => 'integer', 'fills' => 'integer', 'starts' => 'integer',
            'completions' => 'integer', 'clicks' => 'integer', 'revenue_micros' => 'integer',
        ];
    }
}
