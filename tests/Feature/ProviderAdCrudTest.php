<?php

namespace Tests\Feature;

use App\Enums\ProviderType;
use App\Models\AdsenseZone;
use App\Models\AdZone;
use App\Models\AdZoneMapping;
use App\Models\LibertyZone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProviderAdCrudTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: ProviderType, 1: string, 2: array<string, mixed>, 3: array<string, mixed>}>
     */
    public static function providers(): array
    {
        return [
            'adsense' => [ProviderType::Adsense, '/adsense',
                ['adcode' => '<ins class="adsbygoogle"></ins>', 'adsense_zone' => '__adsense_unit__'],
                ['adcode' => '<ins class="adsbygoogle" data-v="2"></ins>']],
            'lsm' => [ProviderType::Lsm, '/lsm',
                ['adhead' => '<script src="https://ads.lfstmedia.com/getad?site=1"></script>', 'adcode' => '<script>LSM_Slot({});</script>'],
                ['adhead' => '<script src="https://ads.lfstmedia.com/getad?site=2"></script>', 'adcode' => '<script>LSM_Slot({v:2});</script>']],
            'liberty' => [ProviderType::Liberty, '/liberty',
                ['ad_unit_id' => '42', 'liberty_zone' => '__liberty_unit__'],
                ['ad_unit_id' => '43']],
            'custom' => [ProviderType::Custom, '/otherads',
                ['adcode' => '<a href="https://example.com">House</a>', 'rpm' => '1.5'],
                ['adcode' => '<a href="https://example.com/2">House 2</a>', 'rpm' => '2.250']],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function resolve(array $fields): array
    {
        return array_map(fn ($v) => match ($v) {
            '__adsense_unit__' => AdsenseZone::create(['name' => 'Unit', 'adsense_id' => 'ca-pub-1:2'])->id,
            '__liberty_unit__' => LibertyZone::create(['name' => 'W', 'unit_id' => '42', 'app' => 'site', 'platform' => 'web'])->id,
            default => $v,
        }, $fields);
    }

    #[Test]
    #[DataProvider('providers')]
    public function admin_can_crud_provider_ads(ProviderType $type, string $uri, array $create, array $update): void
    {
        $zone = AdZone::factory()->create();
        $otherZone = AdZone::factory()->create();
        $class = $type->modelClass();

        $this->get($uri)->assertOk()->assertSee('New '.$type->label().' ad', false);

        $this->post($uri, ['name' => 'First ad', 'adzone' => $zone->id, ...$this->resolve($create)])
            ->assertRedirect(route($type->routePrefix().'.index'))
            ->assertSessionHasNoErrors();

        $ad = $class::where('name', 'First ad')->firstOrFail();
        $mapping = AdZoneMapping::where('type', $type->value)->where('add_id', $ad->id)->firstOrFail();
        $this->assertSame($zone->id, $mapping->adzone);

        $this->get($uri)->assertOk()->assertSee('First ad');
        $this->get("{$uri}/{$ad->id}")->assertOk()->assertSee('sandbox="allow-scripts', false);
        $this->get("{$uri}/{$ad->id}/edit")->assertOk();

        $frame = $this->get("{$uri}/{$ad->id}/frame")->assertOk();
        $this->assertStringContainsString('sandbox allow-scripts', $frame->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('allow-same-origin', $frame->headers->get('Content-Security-Policy'));

        $this->put("{$uri}/{$ad->id}", ['name' => 'Renamed ad', 'adzone' => $otherZone->id, ...$this->resolve($update)])
            ->assertRedirect(route($type->routePrefix().'.index'))
            ->assertSessionHasNoErrors();

        $ad->refresh();
        $this->assertSame('Renamed ad', $ad->name);
        $this->assertSame($otherZone->id, $mapping->fresh()->adzone);
        foreach ($update as $key => $value) {
            $this->assertEquals($value, $ad->{$key});
        }

        $this->delete("{$uri}/{$ad->id}")->assertRedirect(route($type->routePrefix().'.index'));
        $this->assertModelMissing($ad);
        $this->assertModelMissing($mapping);
    }

    #[Test]
    #[DataProvider('providers')]
    public function provider_ads_are_validated(ProviderType $type, string $uri, array $createFields, array $updateFields): void
    {
        $this->post($uri, ['name' => 'x', 'adzone' => 999])
            ->assertSessionHasErrors(['name', 'adzone']);
        $this->assertSame(0, $type->modelClass()::count());
    }

    #[Test]
    public function liberty_widget_id_must_be_url_safe(): void
    {
        $zone = AdZone::factory()->create();

        $this->post('/liberty', ['name' => 'Bad', 'adzone' => $zone->id, 'ad_unit_id' => '1"><script>'])
            ->assertSessionHasErrors('ad_unit_id');
    }

    #[Test]
    public function ad_names_are_escaped_in_listings(): void
    {
        $zone = AdZone::factory()->create();
        $this->post('/otherads', ['name' => '<b>xss</b>', 'adzone' => $zone->id, 'adcode' => '<p>ok</p>', 'rpm' => 1]);

        $this->get('/otherads')->assertOk()->assertSee('&lt;b&gt;xss&lt;/b&gt;', false)->assertDontSee('<b>xss</b>', false);
    }

    #[Test]
    public function weights_are_recalculated_when_ads_change(): void
    {
        $zone = AdZone::factory()->create();
        $this->post('/otherads', ['name' => 'Cheap', 'adzone' => $zone->id, 'adcode' => '<p>cheap</p>', 'rpm' => 1]);
        $this->post('/otherads', ['name' => 'Pricey', 'adzone' => $zone->id, 'adcode' => '<p>pricey</p>', 'rpm' => 3]);

        $weights = AdZoneMapping::orderBy('id')->pluck('weight')->all();
        $this->assertEqualsWithDelta(0.25, $weights[0], 0.001);
        $this->assertEqualsWithDelta(0.75, $weights[1], 0.001);
    }
}
