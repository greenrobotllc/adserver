<?php

namespace App\Services;

use App\Models\AdZoneMapping;
use App\Models\DailyView;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Counts a served impression: total views on the ad row and the per-day
 * counter in daily_views. Failures are logged and never break serving.
 */
class ImpressionRecorder
{
    public function record(AdZoneMapping $mapping): void
    {
        try {
            $mapping->ad?->increment('views');

            DailyView::query()->firstOrCreate([
                'ad_id' => $mapping->add_id,
                'type' => $mapping->type,
                'adzone' => $mapping->adzone,
                'date' => now()->toDateString(),
            ])->increment('views');
        } catch (Throwable $e) {
            Log::error('Unable to record ad impression', [
                'mapping' => $mapping->id,
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
