<?php

namespace Tests\Feature;

use App\Models\ProviderSetting;
use App\Models\User;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function legacy_rows_are_still_readable(): void
    {
        ProviderSetting::create(['type' => 'lsm', 'user_id' => 1, 'config' => serialize(['email' => 'a@b.c', 'pass' => 'pw'])]);
        ProviderSetting::create(['type' => 'adsense', 'user_id' => 1, 'config' => 'pub-123']);
        ProviderSetting::create(['type' => 'timezone', 'user_id' => 1, 'config' => 'Europe/Paris']);

        $settings = app(Settings::class);
        $this->assertSame(['email' => 'a@b.c', 'pass' => 'pw'], $settings->array(Settings::LSM_ACCOUNT));
        $this->assertSame('pub-123', $settings->get(Settings::ADSENSE_ACCOUNT));
        $this->assertSame('Europe/Paris', $settings->timezone());
    }

    #[Test]
    public function legacy_serialized_objects_are_not_instantiated(): void
    {
        ProviderSetting::create(['type' => 'lsm', 'user_id' => 1, 'config' => 'a:1:{s:1:"x";O:8:"stdClass":0:{}}']);

        $value = app(Settings::class)->array(Settings::LSM_ACCOUNT);
        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $value['x']);
    }

    #[Test]
    public function provider_credentials_are_encrypted_and_never_rendered(): void
    {
        $this->actingAs(User::factory()->create());

        $this->put('/accounts/lsm', ['lsm_email' => 'me@example.com', 'lsm_pass' => 'hunter2-secret'])->assertRedirect(route('dashboard'));
        $this->put(route('liberty-network.update'), ['url' => 'https://network.test', 'api_key' => 'liberty-secret-key-0123456789'])->assertRedirect();
        $this->put('/accounts/adsense', ['adsense_pub' => 'pub-1234567890'])->assertRedirect();

        foreach (ProviderSetting::pluck('config') as $raw) {
            $this->assertStringStartsWith('enc:', $raw);
            $this->assertStringNotContainsString('secret', $raw);
        }

        $this->get('/admin')->assertOk()
            ->assertSee('me@example.com')
            ->assertSee('pub-1234567890')
            ->assertDontSee('hunter2-secret')
            ->assertDontSee('liberty-secret-key');

        // Blank secret keeps the stored one.
        $this->put('/accounts/lsm', ['lsm_email' => 'me@example.com', 'lsm_pass' => '']);
        $this->assertSame('hunter2-secret', app(Settings::class)->array(Settings::LSM_ACCOUNT)['pass']);
    }

    #[Test]
    public function adsense_publisher_id_is_validated(): void
    {
        $this->actingAs(User::factory()->create());

        $this->put('/accounts/adsense', ['adsense_pub' => '"><script>'])->assertSessionHasErrors('adsense_pub');
    }

    #[Test]
    public function timezone_can_be_changed_and_is_validated(): void
    {
        $this->actingAs(User::factory()->create());

        $this->put('/timezone', ['timezone' => 'Mars/Olympus'])->assertSessionHasErrors('timezone');
        $this->put('/timezone', ['timezone' => 'America/New_York'])->assertRedirect(route('timezone.edit'));

        $this->assertSame('America/New_York', app(Settings::class)->timezone());
        $this->get('/timezone')->assertOk()->assertSee('Timezone: America/New_York');
    }

    #[Test]
    public function admin_pages_send_security_headers(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->get('/admin')->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("script-src 'self'", $response->headers->get('Content-Security-Policy'));
    }

    #[Test]
    public function every_admin_page_renders(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/admin', '/adzone', '/adsense', '/lsm', '/liberty', '/otherads', '/report', '/refresh', '/googleapiconsole', '/timezone', '/api-keys', '/help'] as $uri) {
            $this->get($uri)->assertOk();
        }
    }
}
