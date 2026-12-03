<?php

namespace Tests\Feature;

use App\Enums\Platform;
use App\Models\Adsense;
use App\Models\AdsenseZone;
use App\Models\AdZone;
use App\Models\CustomAd;
use App\Models\DailyView;
use App\Models\Liberty;
use App\Models\Lsm;
use App\Models\MoPub;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ServeAdTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Decode the document.write(...) argument of a /getad response.
     */
    private function writtenHtml(TestResponse $response): string
    {
        $body = $response->getContent();
        $this->assertMatchesRegularExpression('/^document\.write\((".*")\);\n$/s', $body);
        preg_match('/^document\.write\((".*")\);\n$/s', $body, $m);

        return json_decode($m[1], flags: JSON_THROW_ON_ERROR);
    }

    private function assertSafeJavascript(TestResponse $response): void
    {
        $response->assertOk();
        $this->assertStringStartsWith('application/javascript', $response->headers->get('Content-Type'));
        $this->assertSame('*', $response->headers->get('Access-Control-Allow-Origin'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertEmpty($response->headers->getCookies(), 'Ad serving must not set cookies.');

        $body = $response->getContent();
        $this->assertStringNotContainsString('<', $body, 'Raw "<" must be <-escaped in JS.');
        $this->assertStringNotContainsString("'", $body);
    }

    #[Test]
    public function serves_custom_ads_as_safe_javascript(): void
    {
        $zone = AdZone::factory()->create();
        CustomAd::factory()->inZone($zone)->create([
            'adcode' => "<div>House ad</div>\n<script>var x = 'a' + \"b\";</script>\u{2028}</script><script>alert(1)</script>",
        ]);

        $response = $this->get("/getad/{$zone->id}");

        $this->assertSafeJavascript($response);
        $this->assertStringNotContainsString("\u{2028}", $response->getContent());
        $this->assertSame(
            "<div>House ad</div>\n<script>var x = 'a' + \"b\";</script>\u{2028}</script><script>alert(1)</script>",
            $this->writtenHtml($response),
        );
    }

    #[Test]
    public function serves_adsense_ads(): void
    {
        $zone = AdZone::factory()->create();
        Adsense::factory()->inZone($zone)->create(['adcode' => '<ins class="adsbygoogle" data-ad-slot="1"></ins>']);

        $response = $this->get("/getad/{$zone->id}");
        $this->assertSafeJavascript($response);
        $this->assertSame('<ins class="adsbygoogle" data-ad-slot="1"></ins>', $this->writtenHtml($response));
    }

    #[Test]
    public function serves_lsm_ads_with_head_and_tag(): void
    {
        $zone = AdZone::factory()->create();
        Lsm::factory()->inZone($zone)->create(['adhead' => '<script src="https://lsm.test/h.js"></script>', 'adcode' => '<script>LSM_Slot({});</script>']);

        $response = $this->get("/getad/{$zone->id}");
        $this->assertSafeJavascript($response);
        $this->assertSame('<script src="https://lsm.test/h.js"></script><script>LSM_Slot({});</script>', $this->writtenHtml($response));
    }

    #[Test]
    public function serves_liberty_ads_as_iframe_from_adnetwork_url_sized_to_the_zone(): void
    {
        config(['adserver.adnetwork_url' => 'https://liberty.example.org']);
        $zone = AdZone::factory()->create(['width' => 300, 'height' => 250]);
        Liberty::factory()->inZone($zone)->create(['ad_unit_id' => '77']);

        $response = $this->get("/getad/{$zone->id}");
        $this->assertSafeJavascript($response);
        $this->assertSame(
            '<iframe width="300" height="250" scrolling="no" frameborder="0" style="border:0" src="https://liberty.example.org/ads/randomad?wid=77"></iframe>',
            $this->writtenHtml($response),
        );
    }

    #[Test]
    public function liberty_ads_are_skipped_when_adnetwork_url_is_missing(): void
    {
        config(['adserver.adnetwork_url' => null]);
        $zone = AdZone::factory()->create();
        Liberty::factory()->inZone($zone)->create();

        $this->get("/getad/{$zone->id}")->assertOk()->assertSee('no ad available');
        $this->assertSame(0, DailyView::count());
    }

    #[Test]
    public function mopub_mappings_are_never_served(): void
    {
        $zone = AdZone::factory()->create();
        DB::table('mopubs')->insert(['id' => 5, 'name' => 'Old', 'ad_unit_id' => 'x', 'views' => 0, 'mopub_zone' => '1']);
        MoPub::findOrFail(5)->mapping()->create(['adzone' => $zone->id, 'weight' => 1]);

        $this->get("/getad/{$zone->id}")->assertOk()->assertSee('no ad available');
        $this->getJson("/getadmobile/{$zone->id}")->assertOk()->assertExactJson([]);
    }

    #[Test]
    public function serving_records_impressions(): void
    {
        $zone = AdZone::factory()->create();
        $ad = CustomAd::factory()->inZone($zone)->create();

        $this->get("/getad/{$zone->id}")->assertOk();
        $this->get("/getad/{$zone->id}")->assertOk();

        $this->assertSame(2, $ad->fresh()->views);
        $daily = DailyView::firstOrFail();
        $this->assertSame([2, 'other', $zone->id, $ad->id], [(int) $daily->views, $daily->type, (int) $daily->adzone, (int) $daily->ad_id]);
    }

    #[Test]
    public function unknown_and_empty_zones_return_harmless_javascript(): void
    {
        $this->get('/getad/999')->assertNotFound()->assertHeader('Content-Type', 'application/javascript; charset=UTF-8');

        $zone = AdZone::factory()->create();
        $this->get("/getad/{$zone->id}")->assertOk()->assertSee('no ad available');
    }

    #[Test]
    public function errors_are_logged_not_echoed(): void
    {
        $zone = AdZone::factory()->create();
        CustomAd::factory()->inZone($zone)->create();
        DB::statement('DROP TABLE daily_views'); // impression recording fails
        DB::statement('DROP TABLE custom_adds'); // ad lookup fails

        $response = $this->get("/getad/{$zone->id}");
        $response->assertOk();
        $this->assertStringNotContainsStringIgnoringCase('sql', $response->getContent());
        $this->assertStringNotContainsStringIgnoringCase('exception', $response->getContent());
    }

    #[Test]
    public function a_broken_timezone_setting_does_not_break_serving(): void
    {
        app(Settings::class)->put(Settings::TIMEZONE, 'Not/AZone');
        $zone = AdZone::factory()->create();
        CustomAd::factory()->inZone($zone)->create();

        $this->get("/getad/{$zone->id}")->assertOk()->assertSee('document.write', false);
    }

    #[Test]
    public function the_configured_timezone_is_used_for_daily_counters(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 1, 1)->setTime(23, 30));
        app(Settings::class)->put(Settings::TIMEZONE, 'Asia/Tokyo'); // already Jan 2nd there
        $zone = AdZone::factory()->create();
        CustomAd::factory()->inZone($zone)->create();

        $this->get("/getad/{$zone->id}")->assertOk();

        $this->assertSame('2026-01-02', (string) DailyView::firstOrFail()->date);
    }

    #[Test]
    public function mobile_endpoint_returns_json_list_with_cors(): void
    {
        $zone = AdZone::factory()->mobile(Platform::Android)->create();
        $unit = AdsenseZone::create(['name' => 'App banner', 'adsense_id' => 'ca-app-pub-1:2']);
        $adsense = Adsense::factory()->inZone($zone, 0.6)->create(['adcode' => '', 'adsense_zone' => $unit->id]);
        $liberty = Liberty::factory()->inZone($zone, 0.4)->create(['ad_unit_id' => '9']);

        $response = $this->get("/getadmobile/{$zone->id}");

        $response->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertExactJson([
                ['id' => $adsense->id, 'type' => 'adsense', 'weight' => 0.6, 'ad_unit_id' => 'ca-app-pub-1:2'],
                ['id' => $liberty->id, 'type' => 'liberty', 'weight' => 0.4, 'ad_unit_id' => '9'],
            ]);
        $this->assertStringStartsWith('application/json', $response->headers->get('Content-Type'));
        $this->assertEmpty($response->headers->getCookies());

        $this->getJson('/getadmobile/999')->assertNotFound()->assertJson(['error' => 'Unknown ad zone']);
    }

    #[Test]
    public function cors_preflight_is_answered(): void
    {
        $zone = AdZone::factory()->create();

        $this->call('OPTIONS', "/getadmobile/{$zone->id}")
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
    }
}
