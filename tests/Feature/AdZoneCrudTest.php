<?php

namespace Tests\Feature;

use App\Enums\Platform;
use App\Models\AdZone;
use App\Models\CustomAd;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdZoneCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    #[Test]
    public function admin_can_create_view_update_and_delete_a_zone(): void
    {
        $this->post('/adzone', ['name' => 'Sidebar', 'platform' => 0, 'width' => 300, 'height' => 250])
            ->assertRedirect();

        $zone = AdZone::where('name', 'Sidebar')->firstOrFail();
        $this->assertSame(Platform::Web, $zone->platform);
        $this->assertSame([300, 250], [$zone->width, $zone->height]);

        $this->get('/adzone')->assertOk()->assertSee('Sidebar');
        $this->get("/adzone/{$zone->id}")->assertOk()
            ->assertSee(e('<script type="text/javascript" src="'.url("/getad/{$zone->id}").'"></script>'), false);
        $this->get("/adzone/{$zone->id}/edit")->assertOk();

        $this->put("/adzone/{$zone->id}", ['name' => 'Sidebar iOS', 'platform' => 1, 'width' => 320, 'height' => 50])
            ->assertRedirect(route('zones.index'));
        $zone->refresh();
        $this->assertSame('Sidebar iOS', $zone->name);
        $this->assertSame(Platform::Ios, $zone->platform);

        $this->get("/adzone/{$zone->id}")->assertSee(url("/getadmobile/{$zone->id}"));

        $this->delete("/adzone/{$zone->id}")->assertRedirect(route('zones.index'));
        $this->assertModelMissing($zone);
    }

    #[Test]
    public function zone_input_is_validated(): void
    {
        $this->post('/adzone', ['name' => 'x', 'platform' => 9, 'width' => 0, 'height' => 'a'])
            ->assertSessionHasErrors(['name', 'platform', 'width', 'height']);
        $this->assertSame(0, AdZone::count());
    }

    #[Test]
    public function a_zone_with_ads_cannot_be_deleted(): void
    {
        $zone = AdZone::factory()->create();
        CustomAd::factory()->inZone($zone)->create();

        $this->delete("/adzone/{$zone->id}")->assertSessionHasErrors('zone');
        $this->assertModelExists($zone);
    }

    #[Test]
    public function zone_names_are_escaped(): void
    {
        AdZone::factory()->create(['name' => '<img src=x onerror=alert(1)>']);

        $this->get('/adzone')->assertOk()
            ->assertDontSee('<img src=x onerror=alert(1)>', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);
    }
}
