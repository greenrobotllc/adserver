<?php

namespace App\Console\Commands;

use App\Services\WeightCalculator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('adserver:recalculate-weights')]
#[Description('Recalculate ad zone mapping weights from the latest RPMs')]
class RecalculateWeights extends Command
{
    public function handle(WeightCalculator $weights): int
    {
        $this->info('Recalculated weights for '.$weights->recalculate().' zone(s).');

        return self::SUCCESS;
    }
}
