<?php

namespace Tests\Feature;

use App\Models\CustomAd;
use App\Models\User;
use App\Services\ApiToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RpmApiTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function api_is_disabled_until_a_token_is_generated(): void
    {
        CustomAd::factory()->create(['slug' => 'house']);

        $this->postJson('/api/custom-ads/house/rpm', ['rpm' => 1], ['Authorization' => 'Bearer whatever'])
            ->assertForbidden();
    }

    #[Test]
    public function token_is_generated_by_the_admin_and_shown_once(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/api-keys')->assertRedirect(route('api-token.show'));
        $token = session('plain_api_token');
        $this->assertStringStartsWith('ads_', $token);

        $this->get('/api-keys')->assertOk()->assertSee($token);      // right after generation
        $this->get('/api-keys')->assertOk()->assertDontSee($token);  // never again
        $this->assertTrue(app(ApiToken::class)->check($token));
    }

    #[Test]
    public function rpm_can_be_updated_with_a_bearer_token(): void
    {
        $token = app(ApiToken::class)->generate();
        $ad = CustomAd::factory()->create(['slug' => 'house', 'rpm' => 1]);

        $this->postJson('/api/custom-ads/house/rpm', ['rpm' => 2.5], ['Authorization' => "Bearer {$token}"])
            ->assertOk()
            ->assertJson(['success' => 'RPM VALUE UPDATED', 'rpm' => 2.5]);
        $this->assertSame('2.500', $ad->fresh()->rpm);

        $this->postJson('/api/custom-ads/house/rpm', ['rpm' => 2.5], ['Authorization' => 'Bearer wrong'])
            ->assertForbidden();
        $this->postJson('/api/custom-ads/nope/rpm', ['rpm' => 2.5], ['Authorization' => "Bearer {$token}"])
            ->assertNotFound();
        $this->postJson('/api/custom-ads/house/rpm', ['rpm' => 'abc'], ['Authorization' => "Bearer {$token}"])
            ->assertStatus(400);
    }

    #[Test]
    public function legacy_form_endpoint_still_works(): void
    {
        $token = app(ApiToken::class)->generate();
        $ad = CustomAd::factory()->create(['slug' => 'house', 'rpm' => 1]);

        $this->post('/api', ['action' => 'verify', 'token' => $token])->assertOk()->assertJson(['success' => 'API Credentials Verified']);
        $this->post('/api', ['action' => 'rpm', 'addkey' => 'house', 'value' => '0.75', 'token' => $token])
            ->assertOk()->assertJson(['success' => 'RPM VALUE UPDATED']);
        $this->assertSame('0.750', $ad->fresh()->rpm);

        $this->post('/api', ['action' => 'generate', 'token' => $token])->assertStatus(400);
        $this->post('/api', ['action' => 'rpm', 'addkey' => 'house', 'value' => '1'])->assertForbidden();
    }

    #[Test]
    public function revoked_tokens_stop_working(): void
    {
        $this->actingAs(User::factory()->create());
        $token = app(ApiToken::class)->generate();

        $this->delete('/api-keys')->assertRedirect();

        $this->post('/api', ['action' => 'verify', 'token' => $token])->assertForbidden();
    }
}
