<?php

namespace Tests\Unit;

use App\Support\PublicUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PublicUrlTest extends TestCase
{
    protected function setUp(): void
    {
        PublicUrl::$resolver = fn (string $host) => match ($host) {
            'game.example.com' => ['93.184.215.14'],
            'rebind.example.com' => ['93.184.215.14', '10.0.0.7'],   // one public, one private: refused
            'v6.example.com' => ['2606:2800:21f:cb07:6820:80da:af6b:8b2c'],
            'metadata.example.com' => ['169.254.169.254'],
            'db.internal' => ['10.20.0.4'],
            default => [],
        };
    }

    protected function tearDown(): void
    {
        PublicUrl::$resolver = null;
    }

    #[Test]
    public function public_https_hosts_are_allowed_and_pinned(): void
    {
        $this->assertSame(['host' => 'game.example.com', 'ip' => '93.184.215.14', 'port' => 443, 'literal' => false], PublicUrl::check('https://game.example.com/cb?x=1'));
        $this->assertTrue(PublicUrl::check('https://[2606:2800:21f:cb07:6820:80da:af6b:8b2c]/cb')['literal']);
        $this->assertSame('2606:2800:21f:cb07:6820:80da:af6b:8b2c', PublicUrl::check('https://v6.example.com/cb')['ip']);
    }

    /** @return array<string, array{string}> */
    public static function refused(): array
    {
        return [
            'http' => ['http://game.example.com/cb'],
            'other port' => ['https://game.example.com:8443/cb'],
            'credentials' => ['https://user:pass@game.example.com/cb'],
            'localhost' => ['https://localhost/cb'],
            'loopback v4' => ['https://127.0.0.1/cb'],
            'loopback v6' => ['https://[::1]/cb'],
            'private v4' => ['https://10.1.2.3/cb'],
            'private 192' => ['https://192.168.0.10/cb'],
            'metadata ip' => ['https://169.254.169.254/latest/meta-data/'],
            'metadata via dns' => ['https://metadata.example.com/'],
            'cgnat' => ['https://100.64.1.1/cb'],
            'unique local v6' => ['https://[fd00::1]/cb'],
            'benchmarking v6' => ['https://[2001:2::1]/cb'],
            'discard-only v6' => ['https://[100::1]/cb'],
            'v4-mapped v6' => ['https://[::ffff:10.0.0.1]/cb'],
            'partly private dns' => ['https://rebind.example.com/cb'],
            'unresolvable' => ['https://nowhere.example.com/cb'],
            'docker service name' => ['https://mysql/cb'],
            'internal tld' => ['https://db.internal/cb'],
            'not a url' => ['javascript:alert(1)'],
        ];
    }

    #[Test]
    #[DataProvider('refused')]
    public function unsafe_targets_are_refused(string $url): void
    {
        $this->assertNull(PublicUrl::check($url));
    }

    #[Test]
    public function local_development_may_opt_in_to_private_targets(): void
    {
        $this->assertSame('127.0.0.1', PublicUrl::check('https://localhost/cb', allowPrivate: true)['ip']);
        $this->assertSame('10.1.2.3', PublicUrl::check('https://10.1.2.3/cb', allowPrivate: true)['ip']);
        // .internal names are looked up, not assumed to be this machine.
        $this->assertSame('10.20.0.4', PublicUrl::check('https://db.internal/cb', allowPrivate: true)['ip']);
    }

    #[Test]
    public function it_tells_temporary_dns_failures_from_refusals(): void
    {
        $this->assertSame(PublicUrl::UNRESOLVED, PublicUrl::inspect('https://nowhere.example.com/cb'));
        $this->assertSame(PublicUrl::DISALLOWED, PublicUrl::inspect('https://10.0.0.1/cb'));
        $this->assertSame(PublicUrl::DISALLOWED, PublicUrl::inspect('http://game.example.com/cb'));
    }
}
