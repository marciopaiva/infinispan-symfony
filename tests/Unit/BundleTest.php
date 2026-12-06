<?php

declare(strict_types=1);

namespace Infinispan\Symfony\Tests\Unit;

use Infinispan\Client;
use Infinispan\ConnectionException;
use Infinispan\Symfony\Cache\InfinispanAdapter;
use Infinispan\Symfony\Lock\InfinispanStore;
use Infinispan\Symfony\Session\InfinispanSessionHandler;
use Infinispan\Symfony\Tests\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** Runs without a server: building and booting the container connects nowhere. */
final class BundleTest extends TestCase
{
    private ContainerInterface $container;

    protected function setUp(): void
    {
        $kernel = new TestKernel(['servers' => '127.0.0.1:1', 'timeout' => 1]);
        $kernel->boot();
        $this->container = $kernel->getContainer()->get('test.service_container');
    }

    public function test_the_services_are_wired_lazily(): void
    {
        $this->assertTrue($this->container->has('infinispan.client'));
        $this->assertTrue($this->container->has('infinispan.session.handler'));
        $this->assertTrue($this->container->has('infinispan.lock.store'));
        $this->assertTrue($this->container->has(\Symfony\Component\Lock\LockFactory::class), 'the bundle provides the LockFactory');
        $this->assertFalse($this->container->initialized('infinispan.client'));
    }

    public function test_the_app_pool_uses_the_adapter_and_connects_on_first_use(): void
    {
        $this->expectException(ConnectionException::class);
        $this->container->get('cache.app');
    }

    public function test_the_session_handler_and_lock_store_connect_on_first_use(): void
    {
        foreach (['infinispan.session.handler', 'infinispan.lock.store', Client::class] as $id) {
            try {
                $this->container->get($id);
                $this->fail("$id should have tried to connect");
            } catch (ConnectionException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_command_is_registered_without_connecting(): void
    {
        $kernel = new TestKernel(['servers' => '127.0.0.1:1', 'timeout' => 1]);
        $kernel->boot();
        $application = new \Symfony\Bundle\FrameworkBundle\Console\Application($kernel);

        $this->assertTrue($application->has('infinispan:caches'));
        $this->assertFalse($this->container->initialized('infinispan.client'));
    }

    public function test_classes(): void
    {
        $this->assertTrue(is_subclass_of(InfinispanAdapter::class, \Psr\Cache\CacheItemPoolInterface::class));
        $this->assertTrue(is_subclass_of(InfinispanSessionHandler::class, \SessionHandlerInterface::class));
        $this->assertTrue(is_subclass_of(InfinispanStore::class, \Symfony\Component\Lock\PersistingStoreInterface::class));
    }
}
