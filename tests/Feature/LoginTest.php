<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function admin_can_log_in_and_out(): void
    {
        $user = User::factory()->create(['password' => 'secret-password-123']);

        $this->get('/login')->assertOk()->assertSee('Sign in');

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-password-123'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->get('/admin')->assertOk();

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[Test]
    public function wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'secret-password-123']);

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'nope'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function login_is_throttled_after_five_attempts(): void
    {
        $user = User::factory()->create(['password' => 'secret-password-123']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertStatus(302);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-password-123'])
            ->assertStatus(429);
        $this->assertGuest();
    }

    #[Test]
    public function make_admin_command_creates_and_updates_a_user(): void
    {
        $this->artisan('adserver:make-admin', ['email' => 'Boss@Example.com', '--password' => 'a-long-password-1'])
            ->assertSuccessful();

        $user = User::where('email', 'boss@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('a-long-password-1', $user->password));

        $this->artisan('adserver:make-admin', ['email' => 'boss@example.com', '--password' => 'another-password-2'])
            ->assertSuccessful();
        $this->assertTrue(Hash::check('another-password-2', $user->fresh()->password));
        $this->assertSame(1, User::count());
    }

    #[Test]
    public function make_admin_rejects_short_passwords(): void
    {
        $this->artisan('adserver:make-admin', ['email' => 'a@example.com', '--password' => 'short'])
            ->assertFailed();
        $this->assertSame(0, User::count());
    }

    #[Test]
    public function seeding_does_not_create_a_default_admin(): void
    {
        $this->seed();
        $this->assertSame(0, User::count());
    }
}
