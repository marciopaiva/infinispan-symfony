<?php

declare(strict_types=1);

namespace Infinispan\Symfony\Tests;

use Infinispan\Symfony\InfinispanBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * A minimal application wired the way the README tells users to: a cache
 * pool on cache.adapter.infinispan, the session handler and the lock
 * store.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /** @param  array<string, mixed>  $infinispan */
    public function __construct(private readonly array $infinispan)
    {
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new InfinispanBundle();
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/infinispan-symfony-tests/'.md5(serialize($this->infinispan)).'/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/infinispan-symfony-tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test' => true,
            'secret' => 'test',
            'http_method_override' => false,
            'session' => ['handler_id' => 'infinispan.session.handler', 'storage_factory_id' => 'session.storage.factory.mock_file'],
            'lock' => 'infinispan.lock.store',
            'cache' => [
                'app' => 'cache.adapter.infinispan',
                'pools' => [
                    'pool.short' => ['adapter' => 'cache.adapter.infinispan', 'default_lifetime' => 120],
                ],
            ],
        ]);
        $container->extension('infinispan', $this->infinispan);
    }
}
