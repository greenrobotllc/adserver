<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminRoutesRequireAuthTest extends TestCase
{
    use RefreshDatabase;

    /** Routes that are intentionally reachable without a session. */
    private const PUBLIC_ROUTE_NAMES = [
        'login', 'login.store',
        'serve.script', 'serve.mobile', 'serve.script.options', 'serve.mobile.options',
        'api.legacy', 'api.custom-ads.rpm', // token authenticated
        // Rewarded ads for game SDKs (impression tokens, see RewardedApiTest)
        'rewarded.ad', 'rewarded.start', 'rewarded.complete', 'rewarded.click', 'rewarded.',
    ];

    private const PUBLIC_URIS = ['/', 'up'];

    /**
     * @return list<Route>
     */
    private function adminRoutes(): array
    {
        return array_values(array_filter(
            RouteFacade::getRoutes()->getRoutes(),
            fn (Route $route) => ! in_array($route->getName(), self::PUBLIC_ROUTE_NAMES, true)
                && ! in_array($route->uri(), self::PUBLIC_URIS, true),
        ));
    }

    #[Test]
    public function every_admin_route_has_the_auth_middleware(): void
    {
        $routes = $this->adminRoutes();
        $this->assertGreaterThan(40, count($routes));

        foreach ($routes as $route) {
            $this->assertContains(
                'auth',
                $route->gatherMiddleware(),
                "Route [{$route->methods()[0]} {$route->uri()}] is missing the auth middleware.",
            );
        }
    }

    #[Test]
    public function guests_are_redirected_to_login_from_every_admin_route(): void
    {
        foreach ($this->adminRoutes() as $route) {
            $uri = '/'.ltrim(preg_replace('/\{[^}]+\}/', '1', $route->uri()), '/');
            $uri = str_replace(['/accounts/1'], ['/accounts/adsense'], $uri);

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->call($method, $uri);
                $this->assertTrue(
                    $response->isRedirect(route('login')),
                    "Guest {$method} {$uri} returned {$response->getStatusCode()} instead of redirecting to login.",
                );
            }
        }
    }

    #[Test]
    public function public_serving_routes_do_not_require_auth(): void
    {
        foreach (['serve.script', 'serve.mobile'] as $name) {
            $this->assertNotContains('auth', RouteFacade::getRoutes()->getByName($name)->gatherMiddleware());
            $this->assertNotContains('web', RouteFacade::getRoutes()->getByName($name)->gatherMiddleware());
        }
    }

    #[Test]
    public function logout_is_post_only(): void
    {
        $this->get('/logout')->assertStatus(405);
    }

    #[Test]
    public function legacy_installer_and_debug_endpoints_are_gone(): void
    {
        $this->assertFileDoesNotExist(public_path('install.php'));
        $this->get('/resetlogin')->assertNotFound();
        $this->get('/wrefresh')->assertNotFound();
    }
}
