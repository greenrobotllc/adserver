<?php

namespace Tests\Unit;

use App\Models\AdZoneMapping;
use App\Services\ZoneSelector;
use PHPUnit\Framework\Attributes\Test;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

class ZoneSelectorTest extends TestCase
{
    /**
     * @param  array<int, float>  $weights  id => weight
     * @return list<AdZoneMapping>
     */
    private function mappings(array $weights): array
    {
        $mappings = [];
        foreach ($weights as $id => $weight) {
            $mapping = new AdZoneMapping(['type' => 'other', 'add_id' => $id, 'adzone' => 1, 'weight' => $weight]);
            $mapping->id = $id;
            $mappings[] = $mapping;
        }

        return $mappings;
    }

    /**
     * @return array<int, int> id => times picked
     */
    private function distribution(ZoneSelector $selector, array $mappings, int $iterations): array
    {
        $counts = [];
        for ($i = 0; $i < $iterations; $i++) {
            $id = $selector->pick($mappings)->id;
            $counts[$id] = ($counts[$id] ?? 0) + 1;
        }
        ksort($counts);

        return $counts;
    }

    #[Test]
    public function picks_proportionally_to_weight(): void
    {
        $selector = new ZoneSelector(new Randomizer(new Mt19937(1234)));
        $iterations = 20000;

        $counts = $this->distribution($selector, $this->mappings([1 => 0.5, 2 => 0.3, 3 => 0.2]), $iterations);

        $this->assertEqualsWithDelta(0.5, $counts[1] / $iterations, 0.015);
        $this->assertEqualsWithDelta(0.3, $counts[2] / $iterations, 0.015);
        $this->assertEqualsWithDelta(0.2, $counts[3] / $iterations, 0.015);
    }

    #[Test]
    public function weights_do_not_need_to_sum_to_one(): void
    {
        $selector = new ZoneSelector(new Randomizer(new Mt19937(99)));
        $iterations = 20000;

        $counts = $this->distribution($selector, $this->mappings([1 => 3, 2 => 1]), $iterations);

        $this->assertEqualsWithDelta(0.75, $counts[1] / $iterations, 0.015);
    }

    #[Test]
    public function zero_weight_ads_are_never_picked_when_others_have_weight(): void
    {
        $selector = new ZoneSelector(new Randomizer(new Mt19937(7)));

        $counts = $this->distribution($selector, $this->mappings([1 => 0, 2 => 1, 3 => 0]), 2000);

        $this->assertSame([2 => 2000], $counts);
    }

    #[Test]
    public function all_zero_weights_fall_back_to_uniform(): void
    {
        $selector = new ZoneSelector(new Randomizer(new Mt19937(5)));
        $iterations = 9000;

        $counts = $this->distribution($selector, $this->mappings([1 => 0, 2 => 0, 3 => 0]), $iterations);

        foreach ([1, 2, 3] as $id) {
            $this->assertEqualsWithDelta(1 / 3, $counts[$id] / $iterations, 0.03);
        }
    }

    #[Test]
    public function seeded_selection_is_deterministic(): void
    {
        $mappings = $this->mappings([1 => 0.2, 2 => 0.8]);

        $a = new ZoneSelector(new Randomizer(new Mt19937(42)));
        $b = new ZoneSelector(new Randomizer(new Mt19937(42)));

        for ($i = 0; $i < 50; $i++) {
            $this->assertSame($a->pick($mappings)->id, $b->pick($mappings)->id);
        }
    }

    #[Test]
    public function empty_zone_returns_null(): void
    {
        $this->assertNull((new ZoneSelector)->pick([]));
    }
}
