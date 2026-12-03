<?php

namespace Tests\Feature;

use App\Enums\RewardedSourceType;
use App\Models\RewardedSource;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_refuses_outside_local(): void
    {
        $this->seed(DemoSeeder::class);
        $this->assertSame(0, User::query()->count());
    }

    #[Test]
    public function locally_it_builds_a_zone_connected_to_the_network(): void
    {
        Storage::fake('public');
        $this->app['env'] = 'local';
        putenv('DEMO_ADNETWORK_URL=https://network.test');
        putenv('DEMO_ADNETWORK_API_KEY=lan_demo_key_0123456789');
        Http::fake(['network.test/api/v1/publisher/units' => Http::response(['units' => [
            ['key' => 'ru_demo1234567', 'name' => 'Extra coins', 'format' => 'rewarded'],
        ]])]);

        try {
            $this->seed(DemoSeeder::class);
        } finally {
            putenv('DEMO_ADNETWORK_URL');
            putenv('DEMO_ADNETWORK_API_KEY');
        }

        $this->assertTrue(User::query()->where('email', 'admin@example.com')->exists());
        $this->assertSame(
            [RewardedSourceType::Liberty, RewardedSourceType::House],
            RewardedSource::query()->orderBy('priority')->get()->pluck('type')->all(),
        );
        Storage::disk('public')->assertExists('creatives/house-demo.mp4');
    }
}
