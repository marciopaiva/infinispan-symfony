<?php

declare(strict_types=1);

namespace Infinispan\Symfony;

use Infinispan\Cache;
use Infinispan\Client;
use Infinispan\Symfony\Cache\InfinispanAdapter;
use Infinispan\Symfony\Lock\InfinispanStore;
use Infinispan\Symfony\Session\InfinispanSessionHandler;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Registers the Infinispan client and services for the cache adapter
 * (cache.adapter.infinispan), the session handler
 * (infinispan.session.handler) and the lock store (infinispan.lock.store).
 *
 * Nothing connects while the container is built: the client connects
 * when a service first uses it, and the extension keeps the connection
 * for the life of the PHP process.
 */
final class InfinispanBundle extends AbstractBundle
{
    protected string $extensionAlias = 'infinispan';

    public function configure(DefinitionConfigurator $definition): void
    {
        // Scalars throughout, so any value can be an %env()% placeholder;
        // ClientFactory normalizes them at run time.
        $definition->rootNode()
            ->children()
                ->scalarNode('servers')->defaultValue('127.0.0.1:11222')
                    ->info('Seed servers as host:port, separated by commas.')->end()
                ->scalarNode('username')->defaultNull()
                    ->info('Without a username, the client does not authenticate.')->end()
                ->scalarNode('password')->defaultNull()->end()
                ->scalarNode('sasl_mechanism')->defaultValue('SCRAM-SHA-512')
                    ->info('SCRAM-SHA-512, DIGEST-SHA-256 or PLAIN. Use PLAIN only over TLS.')->end()
                ->arrayNode('tls')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('enabled')->defaultFalse()->end()
                        ->scalarNode('server_name')->defaultNull()->end()
                        ->scalarNode('ca_file')->defaultNull()->end()
                        ->scalarNode('cert_file')->defaultNull()->end()
                        ->scalarNode('key_file')->defaultNull()->end()
                    ->end()
                ->end()
                ->scalarNode('timeout')->defaultValue(5)
                    ->info('Seconds allowed for connecting and for each operation.')->end()
                ->scalarNode('max_retries')->defaultNull()->end()
                ->arrayNode('caches')
                    ->addDefaultsIfNotSet()
                    ->info('The Infinispan caches the services use. They must exist on the server.')
                    ->children()
                        ->scalarNode('cache')->defaultValue('symfony-cache')->end()
                        ->scalarNode('sessions')->defaultValue('symfony-sessions')->end()
                        ->scalarNode('locks')->defaultValue('symfony-locks')->end()
                    ->end()
                ->end()
                ->arrayNode('session')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('prefix')->defaultValue('')->end()
                        ->integerNode('ttl')->defaultNull()
                            ->info('Seconds; session.gc_maxlifetime when not set.')->end()
                    ->end()
                ->end()
                ->arrayNode('lock')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('initial_ttl')->defaultValue(300)->min(1)->end()
                    ->end()
                ->end()
            ->end();
    }

    /** @param  array<string, mixed>  $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();

        // The client, the session handler and the lock store are public,
        // so applications can fetch them where injection is not an option.
        $services->set('infinispan.client', Client::class)
            ->public()
            ->factory([ClientFactory::class, 'create'])
            ->args([array_diff_key($config, array_flip(['caches', 'session', 'lock']))]);
        $services->alias(Client::class, 'infinispan.client');

        foreach ($config['caches'] as $role => $name) {
            $services->set("infinispan.cache.$role", Cache::class)
                ->factory([service('infinispan.client'), 'cache'])
                ->args([$name]);
        }

        $services->set('cache.adapter.infinispan', InfinispanAdapter::class)
            ->abstract()
            ->args([
                service('infinispan.cache.cache'),
                '', // namespace
                0, // default lifetime
                service('cache.default_marshaller')->ignoreOnInvalid(),
            ])
            ->call('setLogger', [service('logger')->ignoreOnInvalid()])
            // The pool pass fills the arguments in tag order: provider,
            // namespace, default lifetime. A pool can name another
            // Infinispan\Cache service as its provider.
            ->tag('cache.pool', [
                'provider' => 'infinispan.cache.cache',
                'clearer' => 'cache.default_clearer',
                'reset' => 'reset',
            ])
            ->tag('monolog.logger', ['channel' => 'cache']);

        $services->set('infinispan.session.handler', InfinispanSessionHandler::class)
            ->public()
            ->args([
                service('infinispan.cache.sessions'),
                array_filter($config['session'], fn ($value) => $value !== null),
            ]);

        $services->set('infinispan.lock.store', InfinispanStore::class)
            ->public()
            ->args([service('infinispan.cache.locks'), $config['lock']['initial_ttl']]);
    }
}
