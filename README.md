<div align="center">

<img src="https://raw.githubusercontent.com/marciopaiva/infinispan-hotrod-rs/main/docs/assets/logo.svg" width="96" alt="">

# infinispan-symfony

**[Infinispan](https://infinispan.org) and Red Hat Data Grid cache, locks and sessions for Symfony.**

[![CI](https://img.shields.io/github/actions/workflow/status/marciopaiva/infinispan-symfony/ci.yml?branch=main&style=flat-square&label=CI)](https://github.com/marciopaiva/infinispan-symfony/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/marciopaiva/infinispan-symfony?style=flat-square&label=packagist&color=6366f1)](https://packagist.org/packages/marciopaiva/infinispan-symfony)
[![Symfony](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-symfony/symfony%2Fhttp-kernel?style=flat-square&label=Symfony&color=0ea5e9)](https://packagist.org/packages/marciopaiva/infinispan-symfony)
[![PHP](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-symfony/php?style=flat-square&label=PHP&color=0ea5e9)](https://packagist.org/packages/marciopaiva/infinispan-symfony)

[Quick start](#quick-start) · [Configuration](#configuration) · [Features](#features) · [Worker mode](#worker-mode) · [Coming from Redis](docs/coming-from-redis.md) · [Changelog](CHANGELOG.md)

</div>

- **Cache, locks and sessions** through Symfony's own components, wired by a bundle
- **Persistent connections**: a PHP-FPM worker connects once and reuses the connection
- **Cluster aware**: sends each key to the node that owns it
- **Works in worker mode** on FrankenPHP and RoadRunner

This is a community package, pre-1.0 and tested on Linux.

## Quick start

**1. Install** the extension with [PIE](https://github.com/php/pie) 1.6 or newer, then the bundle

```shell
pie install marciopaiva/infinispan-php
composer require marciopaiva/infinispan-symfony
```

**2. Check the bundle** in `config/bundles.php`, and add it if it is missing

```php
Infinispan\Symfony\InfinispanBundle::class => ['all' => true],
```

**3. Start a server.** Skip this step if you already have one.

```shell
docker run -d --name infinispan -p 11222:11222 \
  -e USER=admin -e PASS=secret docker.io/infinispan/server:16.3
```

**4. Configure it** in `config/packages/infinispan.yaml`

```yaml
infinispan:
    servers: '%env(INFINISPAN_SERVERS)%'
    username: '%env(INFINISPAN_USERNAME)%'
    password: '%env(INFINISPAN_PASSWORD)%'
    intelligence: basic # only for a server in a local container

framework:
    cache:
        app: cache.adapter.infinispan
    session:
        handler_id: infinispan.session.handler
```

and in `.env.local`

```ini
INFINISPAN_SERVERS=127.0.0.1:11222
INFINISPAN_USERNAME=admin
INFINISPAN_PASSWORD=secret
```

**5. Create the caches**

```shell
php bin/console infinispan:caches
```

`cache.app`, sessions and the default `LockFactory` now use Infinispan.

> [!NOTE]
> `infinispan:caches` needs a user with the admin permission. It creates only the caches that are missing, and `--volatile` makes them disappear when the server restarts. You can also define them on the server.

## Configuration

<details>
<summary><b>All options, with their defaults</b></summary>

```yaml
infinispan:
    servers: '127.0.0.1:11222'
    username: ~
    password: ~
    sasl_mechanism: SCRAM-SHA-512   # or SCRAM-SHA-256, DIGEST-SHA-256, PLAIN (only over
                                    # TLS), or EXTERNAL (no username: the TLS client
                                    # certificate); SCRAM-SHA-256 and EXTERNAL need an
                                    # extension 0.10.1 or later
    tls:
        enabled: false
        server_name: ~              # the first server's host
        ca_file: ~                  # the system trust store when not set
        cert_file: ~                # with key_file, for mutual TLS
        key_file: ~
    timeout: 5                      # seconds, for connecting and each operation
    max_retries: ~                  # the client's default when not set
    intelligence: ~                 # basic: every request to the servers above
    caches:
        cache: symfony-cache
        sessions: symfony-sessions
        locks: symfony-locks
    cache_configuration: '<distributed-cache>...</distributed-cache>'   # for infinispan:caches
    session:
        prefix: ''
        ttl: ~                      # seconds; session.gc_maxlifetime when not set
    lock:
        initial_ttl: 300
        replace_default: true       # infinispan.lock.factory becomes the LockFactory
```

Any value can be an `%env()%` placeholder. They are read when the client is first used, not when the container is compiled.

</details>

<details>
<summary><b>A pool in another Infinispan cache</b></summary>

```yaml
services:
    infinispan.cache.reports:
        class: Infinispan\Cache
        factory: ['@infinispan.client', 'cache']
        arguments: ['reports']

framework:
    cache:
        pools:
            cache.reports:
                adapter: cache.adapter.infinispan
                provider: infinispan.cache.reports
```

</details>

<details>
<summary><b>Without the bundle</b></summary>

```php
$client = new Infinispan\Client(['servers' => 'cache.internal:11222']);
$pool = new Infinispan\Symfony\Cache\InfinispanAdapter($client->cache('app'), 'app');
$store = new Infinispan\Symfony\Lock\InfinispanStore($client->cache('locks'));
```

</details>

## Features

| Feature | Behavior |
|---|---|
| Cache | `cache.adapter.infinispan` works for `cache.app` and any pool. Tags work through `TagAwareAdapter`. |
| Clearing a pool | Starts a new version of it. Old entries stay on the server until they expire, so set a `default_lifetime` on pools you clear often. |
| Sessions | One entry each. The server removes expired ones. |
| Locks | Only the current owner can release or refresh a lock, even after it expires. To keep FrameworkBundle's own store as the default, set `lock.replace_default: false`. |
| Server failures | The cache logs them and carries on, as Symfony's own adapters do. Sessions and locks throw, and so does the first connection. |

## Worker mode

| Server | Connections | Notes |
|---|---|---|
| FrankenPHP | One set for each PHP thread | Needs a build that loads extensions, such as the `dunglas/frankenphp` image, and `symfony/runtime` 7.4 or newer |
| RoadRunner | One set for each worker | CI uses `runtime/roadrunner-symfony-nyholm` |

Connections stay open through the `kernel.reset` between requests. CI runs a new application on each server.

## Development

```shell
composer install
vendor/bin/phpunit --testsuite unit    # Needs the extension

ci/infinispan/setup.sh                 # Tests against a real server, in Docker
INFINISPAN_LIVE=1 INFINISPAN_USERNAME=testuser INFINISPAN_PASSWORD=testpass \
  vendor/bin/phpunit --testsuite live
ci/infinispan/teardown.sh
```

`ci/app/smoke.sh` checks the cache, sessions and locks in a new Symfony application.

## Help

Ask questions in the [Discussions](https://github.com/marciopaiva/infinispan-hotrod-rs/discussions), shared by every Infinispan package here, and report bugs as [issues](https://github.com/marciopaiva/infinispan-symfony/issues).

## License

[MIT](LICENSE-MIT) or [Apache-2.0](LICENSE-APACHE), at your option.
