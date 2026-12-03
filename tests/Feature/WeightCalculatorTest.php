<?php

namespace Tests\Feature;

use App\Models\Adsense;
use App\Models\AdsenseZone;
use App\Models\AdZone;
use App\Models\AdZoneMapping;
use App\Models\CustomAd;
use App\Models\Liberty;
use App\Models\LibertyZone;
use App\Models\LibertyZoneReport;
use App\Models\Lsm;
use App\Models\NetworkRpm;
use App\Models\ZoneReport;
use App\Services\WeightCalculator;
use Database\Seeders\NetworkRpmSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WeightCalculatorTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function weights_are_proportional_to_each_providers_rpm(): void
    {
        $this->seed(NetworkRpmSeeder::class);
        NetworkRpm::record(NetworkRpm::LSM, 2.0);

        $zone = AdZone::factory()->create();

        $unit = AdsenseZone::create(['name' => 'Unit', 'adsense_id' => 'ca-pub-1:2']);
        ZoneReport::create(['adunit_id' => 'ca-pub-1:2', 'adunit_name' => 'Unit', 'revenue' => 1, 'rpm' => 0.5, 'date' => '2026-01-01']);
        ZoneReport::create(['adunit_id' => 'ca-pub-1:2', 'adunit_name' => 'Unit', 'revenue' => 1, 'rpm' => 4.0, 'date' => '2026-01-02']); // latest wins
        $adsense = Adsense::factory()->inZone($zone)->create(['adsense_zone' => $unit->id]);

        $widget = LibertyZone::create(['name' => 'W', 'unit_id' => '9', 'app' => 's', 'platform' => 'web']);
        LibertyZoneReport::create(['adunit_id' => '9', 'adunit_name' => 'W', 'app' => 's', 'platform' => 'web', 'revenue' => 1, 'rpm' => 1.0, 'date' => '2026-01-02']);
        $liberty = Liberty::factory()->inZone($zone)->create(['liberty_zone' => (string) $widget->id]);

        $lsm = Lsm::factory()->inZone($zone)->create();
        $custom = CustomAd::factory()->inZone($zone)->create(['rpm' => 1.0]);

        app(WeightCalculator::class)->recalculate();

        $weight = fn ($ad) => AdZoneMapping::where('add_id', $ad->id)->where('type', $ad::providerType()->value)->value('weight');
        $total = 4.0 + 1.0 + 2.0 + 1.0 + 4 * 0.001;

        $this->assertEqualsWithDelta(4.001 / $total, $weight($adsense), 0.001);
        $this->assertEqualsWithDelta(1.001 / $total, $weight($liberty), 0.001);
        $this->assertEqualsWithDelta(2.001 / $total, $weight($lsm), 0.001);
        $this->assertEqualsWithDelta(1.001 / $total, $weight($custom), 0.001);
    }

    #[Test]
    public function ads_without_rpm_share_the_zone_equally(): void
    {
        $zone = AdZone::factory()->create();
        CustomAd::factory()->inZone($zone)->create(['rpm' => 0]);
        CustomAd::factory()->inZone($zone)->create(['rpm' => 0]);

        app(WeightCalculator::class)->recalculate();

        $this->assertSame([0.5, 0.5], AdZoneMapping::orderBy('id')->pluck('weight')->all());
    }

    #[Test]
    public function recalculate_weights_command_runs(): void
    {
        $this->artisan('adserver:recalculate-weights')->assertSuccessful();
    }
}
