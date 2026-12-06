<?php

declare(strict_types=1);

namespace Infinispan\Symfony\Tests\Live;

use Infinispan\Symfony\Tests\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Tests against a real server, started by ci/infinispan/setup.sh. They
 * run only with INFINISPAN_LIVE=1 and read the connection from the
 * INFINISPAN_* variables.
 */
abstract class LiveTestCase extends TestCase
{
    protected ContainerInterface $container;

    protected function setUp(): void
    {
        if (! getenv('INFINISPAN_LIVE')) {
            $this->markTestSkipped('set INFINISPAN_LIVE=1 with a server running (ci/infinispan/setup.sh)');
        }
        $kernel = new TestKernel([
            'servers' => getenv('INFINISPAN_SERVERS') ?: '127.0.0.1:11222',
            'username' => getenv('INFINISPAN_USERNAME') ?: null,
            'password' => getenv('INFINISPAN_PASSWORD') ?: null,
            'session' => ['ttl' => 1800],
        ]);
        $kernel->boot();
        $this->container = $kernel->getContainer()->get('test.service_container');
    }

    /** A key no other test, or earlier run, uses. */
    protected static function key(string $name): string
    {
        return $name.'-'.bin2hex(random_bytes(6));
    }
}
