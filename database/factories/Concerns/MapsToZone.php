<?php

namespace Database\Factories\Concerns;

use App\Models\AdZone;
use Illuminate\Database\Eloquent\Model;

trait MapsToZone
{
    /**
     * Map the created ad into a zone with the given weight.
     */
    public function inZone(AdZone $zone, float $weight = 1.0): static
    {
        return $this->afterCreating(function (Model $ad) use ($zone, $weight) {
            $ad->mapping()->create(['adzone' => $zone->id, 'weight' => $weight]);
        });
    }
}
