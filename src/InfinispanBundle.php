<?php

declare(strict_types=1);

namespace Infinispan\Symfony;

use Infinispan\Cache;
use Infinispan\Client;
use Infinispan\Symfony\Cache\InfinispanAdapter;
use Infinispan\Symfony\Command\CreateCachesCommand;
use Infinispan\Symfony\Lock\InfinispanStore;
use Infinispan\Symfony\Session\InfinispanSessionHandler;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Lock\LockFactory;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Registers the Infinispan client and services for the cache adapter
 * (cache.adapter.infinispan), the session handler
 * (infinispan.session.handler), the lock store (infinispan.lock.store) and
 * a lock factory on it (infinispan.lock.factory).
 *
 * framework.lock cannot take a ready-made store, only connections it
 * knows, and FrameworkBundle defaults to a local flock store. So this
 * bundle provides the factory itself and, unless lock.replace_default is
 * false, makes it the application's default LockFactory.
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
                    ->info('SCRAM-SHA-512, SCRAM-SHA-256, DIGEST-SHA-256, PLAIN or EXTERNAL; the last takes no username and needs tls.cert_file and tls.key_file. SCRAM-SHA-256 and EXTERNAL need an extension later than 0.10.0. Use PLAIN only over TLS.')->end()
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
                ->scalarNode('intelligence')->defaultNull()
                    ->info('basic sends every request to the servers above; needs version 0.8 of the extension.')->end()
                ->arrayNode('caches')
                    ->addDefaultsIfNotSet()
                    ->info('The Infinispan caches the services use. They must exist on the server.')
                    ->children()
                        ->scalarNode('cache')->defaultValue('symfony-cache')->end()
                        ->scalarNode('sessions')->defaultValue('symfony-sessions')->end()
                        ->scalarNode('locks')->defaultValue('symfony-locks')->end()
                    ->end()
                ->end()
                ->scalarNode('cache_configuration')
                    ->defaultValue('<distributed-cache><encoding media-type="application/octet-stream"/></distributed-cache>')
                    ->info('What infinispan:caches creates missing caches with, in XML, JSON or YAML.')->end()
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
                        ->booleanNode('replace_default')->defaultTrue()
                            ->info("Make infinispan.lock.factory the application's LockFactory, in place of FrameworkBundle's.")->end()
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
            ->args([array_diff_key($config, array_flip(['caches', 'session', 'lock', 'cache_configuration']))]);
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

        $services->set('infinispan.command.caches', CreateCachesCommand::class)
            ->args([service('infinispan.client'), array_values($config['caches']), $config['cache_configuration']])
            ->tag('console.command');

        $services->set('infinispan.lock.factory', LockFactory::class)
            ->public()
            ->args([service('infinispan.lock.store')])
            ->call('setLogger', [service('logger')->ignoreOnInvalid()])
            ->tag('monolog.logger', ['channel' => 'lock']);

        if ($config['lock']['replace_default']) {
            $builder->setParameter('infinispan.lock.replace_default', true);
        }
    }

    public function build(ContainerBuilder $container): void
    {
        // A compiler pass, since FrameworkBundle sets its own aliases
        // after this bundle's extension has run.
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                if (! $container->hasParameter('infinispan.lock.replace_default')) {
                    return;
                }
                foreach ([LockFactory::class, 'lock.factory'] as $id) {
                    $container->setAlias($id, 'infinispan.lock.factory')->setPublic(true);
                }
            }
        });
    }
}
