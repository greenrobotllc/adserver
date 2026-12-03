<?php

namespace Tests\Feature;

use App\Http\Controllers\GoogleOAuthController;
use App\Models\ProviderSetting;
use App\Models\User;
use App\Services\Reporting\GoogleClientFactory;
use App\Services\Settings;
use Google\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GoogleOAuthTest extends TestCase
{
    use RefreshDatabase;

    private const SECRETS = '{"web":{"client_id":"123.apps.googleusercontent.com","client_secret":"s3cr3t","redirect_uris":["http://localhost/refresh"],"auth_uri":"https://accounts.google.com/o/oauth2/auth","token_uri":"https://oauth2.googleapis.com/token"}}';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function saveSecrets(): void
    {
        $this->put('/googleapiconsole', ['data' => self::SECRETS])->assertSessionHasNoErrors();
    }

    /**
     * Replace the Google client with a mock whose code exchange we can observe.
     */
    private function mockClient(?array $token = null): Mockery\MockInterface
    {
        $client = Mockery::mock(Client::class);
        $factory = Mockery::mock(GoogleClientFactory::class, [app(Settings::class)])->makePartial();
        $factory->shouldReceive('make')->andReturn($client);
        $this->app->instance(GoogleClientFactory::class, $factory);

        if ($token === null) {
            $client->shouldNotReceive('fetchAccessTokenWithAuthCode');
        } else {
            $client->shouldReceive('fetchAccessTokenWithAuthCode')->once()->with('auth-code')->andReturn($token);
        }

        return $client;
    }

    #[Test]
    public function connect_redirects_to_google_with_a_session_bound_state(): void
    {
        $this->saveSecrets();

        $response = $this->post('/google/connect');

        $state = session(GoogleOAuthController::STATE_KEY);
        $this->assertIsString($state);
        $this->assertSame(40, strlen($state));

        $location = $response->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame($state, $query['state']);
        $this->assertSame('offline', $query['access_type']);
        $this->assertSame(url('/refresh'), $query['redirect_uri']);
        $this->assertStringContainsString('adsense.readonly', $query['scope']);
    }

    #[Test]
    public function callback_without_a_pending_state_is_rejected(): void
    {
        $this->mockClient();

        $this->get('/refresh?code=auth-code&state=anything')
            ->assertRedirect(route('refresh.show'))
            ->assertSessionHasErrors('google');

        $this->assertFalse(app(Settings::class)->has(Settings::GOOGLE_TOKEN));
    }

    #[Test]
    public function callback_with_a_mismatched_state_is_rejected(): void
    {
        $this->mockClient();

        $this->withSession([GoogleOAuthController::STATE_KEY => 'expected-state'])
            ->get('/refresh?code=auth-code&state=attacker-state')
            ->assertRedirect(route('refresh.show'))
            ->assertSessionHasErrors('google');

        $this->assertFalse(app(Settings::class)->has(Settings::GOOGLE_TOKEN));
        $this->assertNull(session(GoogleOAuthController::STATE_KEY), 'State must be single use.');
    }

    #[Test]
    public function callback_with_the_right_state_stores_the_token_encrypted(): void
    {
        $this->mockClient(['access_token' => 'ya29.token', 'refresh_token' => '1//refresh', 'expires_in' => 3600, 'created' => time()]);

        $this->withSession([GoogleOAuthController::STATE_KEY => 'expected-state'])
            ->get('/refresh?code=auth-code&state=expected-state')
            ->assertRedirect(route('refresh.show'))
            ->assertSessionHasNoErrors();

        $token = app(Settings::class)->array(Settings::GOOGLE_TOKEN);
        $this->assertSame('1//refresh', $token['refresh_token']);

        $raw = ProviderSetting::where('type', Settings::GOOGLE_TOKEN)->value('config');
        $this->assertStringStartsWith('enc:', $raw);
        $this->assertStringNotContainsString('1//refresh', $raw);
    }

    #[Test]
    public function the_oauth_error_response_is_handled(): void
    {
        $this->mockClient();

        $this->withSession([GoogleOAuthController::STATE_KEY => 'expected-state'])
            ->get('/refresh?error=access_denied&state=expected-state')
            ->assertRedirect(route('refresh.show'))
            ->assertSessionHasErrors('google');
    }

    #[Test]
    public function client_secrets_are_validated_and_stored_encrypted_not_on_disk(): void
    {
        $this->put('/googleapiconsole', ['data' => 'not json'])->assertSessionHasErrors('data');
        $this->put('/googleapiconsole', ['data' => '{"foo":1}'])->assertSessionHasErrors('data');

        $this->saveSecrets();

        $this->assertFileDoesNotExist(config_path('google_client_secrets.json'));
        $this->assertFileDoesNotExist(public_path('google_client_secrets.json'));
        $raw = ProviderSetting::where('type', Settings::GOOGLE_CLIENT_SECRETS)->value('config');
        $this->assertStringNotContainsString('s3cr3t', $raw);

        $this->get('/googleapiconsole')->assertOk()
            ->assertSee('123.apps.googleusercontent.com')
            ->assertDontSee('s3cr3t');
    }

    #[Test]
    public function disconnect_is_a_post_that_forgets_the_token(): void
    {
        app(Settings::class)->put(Settings::GOOGLE_TOKEN, ['access_token' => 'x']);

        $this->post('/google/disconnect')->assertRedirect(route('refresh.show'));
        $this->assertFalse(app(Settings::class)->has(Settings::GOOGLE_TOKEN));
    }
}
