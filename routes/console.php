<?php

use App\Models\RewardedImpression;
use Illuminate\Support\Facades\Schedule;

// Requires the scheduler cron entry: * * * * * php artisan schedule:run
Schedule::command('adserver:refresh-reports')->hourly()->withoutOverlapping();
Schedule::command('adserver:sync-rewarded')->hourlyAt(20)->withoutOverlapping();
// House-ad impressions older than a month are only needed as aggregated stats.
Schedule::command('model:prune', ['--model' => [RewardedImpression::class]])->daily();
