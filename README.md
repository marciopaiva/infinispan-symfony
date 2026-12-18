# infinispan-symfony

[![CI](https://github.com/marciopaiva/infinispan-symfony/actions/workflows/ci.yml/badge.svg)](https://github.com/marciopaiva/infinispan-symfony/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/marciopaiva/infinispan-symfony.svg)](https://packagist.org/packages/marciopaiva/infinispan-symfony)
[![Downloads](https://img.shields.io/packagist/dt/marciopaiva/infinispan-symfony.svg)](https://packagist.org/packages/marciopaiva/infinispan-symfony)
[![PHP](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-symfony/php.svg)](https://packagist.org/packages/marciopaiva/infinispan-symfony)
[![ext-infinispan](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-symfony/ext-infinispan.svg?label=ext-infinispan)](https://packagist.org/packages/marciopaiva/infinispan-symfony)
[![Symfony](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-symfony/symfony%2Fhttp-kernel.svg?label=Symfony)](https://packagist.org/packages/marciopaiva/infinispan-symfony)
[![License](https://img.shields.io/badge/license-MIT%20OR%20Apache--2.0-blue.svg)](#license)

A Symfony cache adapter, session handler and lock store for
[Infinispan](https://infinispan.org) and Red Hat Data Grid, with a bundle
that wires them. It talks Hot Rod, Infinispan's binary protocol, through
the [`infinispan` PHP
extension](https://github.com/marciopaiva/infinispan-hotrod-rs/tree/main/php-ext),
which keeps its connections for the life of the PHP process: a PHP-FPM
worker connects once and reuses them for every request. On thread-safe
PHP, such as FrankenPHP, each PHP thread does the same.

**Status: early, pre-1.0.** Symfony 7.4 and 8, PHP 8.2 to 8.5, Linux, with
the `infinispan` extension in the versions the `ext-infinispan` badge
shows.

Moving from Redis? [Coming from Redis](docs/coming-from-redis.md) maps
each Redis setting to its Infinispan counterpart and lists what has none.

## Install

The extension comes first. [PIE](https://github.com/php/pie) 1.6 or newer
installs a prebuilt binary (x86_64 and arm64, glibc 2.28+ or musl):

```sh
pie install marciopaiva/infinispan-php
```

Then the bundle:

```sh
composer require marciopaiva/infinispan-symfony
```

The bundle has no Flex recipe yet, so add it to `config/bundles.php`:

```php
Infinispan\Symfony\InfinispanBundle::class => ['all' => true],
```

The server needs the caches the services use, `symfony-cache`,
`symfony-sessions` and `symfony-locks` by default. Once the connection
is configured (below), create the missing ones:

```sh
php bin/console infinispan:caches
```

It creates each missing cache as a distributed cache, or with
`infinispan.cache_configuration` (XML, JSON or YAML), and leaves
existing ones alone. `--volatile` keeps them out of the server's
configuration, so a restart removes them. The user needs the server's
admin permission. Caches can also be defined in the server's own
configuration instead.

## Configure

`config/packages/infinispan.yaml`:

```yaml
infinispan:
    servers: '%env(INFINISPAN_SERVERS)%'     # host:port, separated by commas
    username: '%env(INFINISPAN_USERNAME)%'   # leave out to skip authentication
    password: '%env(INFINISPAN_PASSWORD)%'

framework:
    cache:
        app: cache.adapter.infinispan
    session:
        handler_id: infinispan.session.handler
```

Locks need no framework setting. `framework.lock` takes only connections
it knows, not a ready-made store, so the bundle provides
`infinispan.lock.factory` and makes it the application's default
`LockFactory`, in place of FrameworkBundle's local flock store. Set
`infinispan.lock.replace_default: false` to keep FrameworkBundle's.

Every option, with its default:

```yaml
infinispan:
    servers: '127.0.0.1:11222'
    username: ~
    password: ~
    sasl_mechanism: SCRAM-SHA-512   # or SCRAM-SHA-256, DIGEST-SHA-256, PLAIN (only over
                                    # TLS), or EXTERNAL (no username: the TLS client
                                    # certificate); SCRAM-SHA-256 and EXTERNAL need an
                                    # extension later than 0.10.0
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

Any value can be an `%env()%` placeholder; the client is built from them
when it is first used, not when the container is compiled.

With the server in a container under Docker Desktop on macOS or Windows,
Podman without root, or WSL, set `intelligence: basic`. The server
announces the container's own address, which the application cannot
reach, and without `basic` some operations wait for the timeout. It
needs version 0.8 of the extension; the
[extension's guide](https://marciopaiva.github.io/infinispan-php/#_basic_intelligence)
explains why.

## What it does

- **Cache adapter.** `cache.adapter.infinispan` works for `cache.app` and
  for any pool. Values go through Symfony's marshaller. Namespaces are
  versioned, as with the Memcached adapter: clearing a pool, for example
  with `cache:pool:clear`, switches it to a new version, and the old
  entries stay on the server until they expire. Give pools a
  `default_lifetime`, or the Infinispan cache an expiration or size
  limit, if they are cleared often. Tags work through Symfony's
  `TagAwareAdapter`. A pool can use another Infinispan cache by naming an
  `Infinispan\Cache` service as its `provider`:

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

- **Sessions.** One entry per session, expiring after the TTL. The server
  removes expired sessions, so garbage collection does nothing.
- **Locks.** Acquiring is one `putIfAbsent`. Refreshing and releasing
  check the lock's token and write only if the entry is unchanged, so a
  process whose lock expired never extends or releases the lock another
  process holds now.

The classes need no bundle. With the extension alone:

```php
$client = new Infinispan\Client(['servers' => 'cache.internal:11222']);
$pool = new Infinispan\Symfony\Cache\InfinispanAdapter($client->cache('app'), 'app');
$store = new Infinispan\Symfony\Lock\InfinispanStore($client->cache('locks'));
```

Failures are the extension's exceptions, such as
`Infinispan\ConnectionException`. The client connects when the first
service that needs it is created, so an unreachable server throws there.
After that, the cache adapter logs and swallows failed operations, as
Symfony's own adapters do, while the session handler and the lock store
let them through.

## Worker mode

The bundle works in worker mode, where one kernel serves many requests,
and CI runs a fresh application in it on FrankenPHP and on RoadRunner.
The extension keeps its connections with the worker: each worker
connects once, on its first request, and keeps the connection through
the `kernel.reset` that runs between requests.

- **FrankenPHP** runs thread-safe PHP, which the extension supports
  from 0.6. Use a FrankenPHP that loads PHP extensions, such as the
  `dunglas/frankenphp` Docker image, and install the extension in it
  with `pie install marciopaiva/infinispan-php`. `symfony/runtime` 7.4
  and later runs FrankenPHP's worker loop without another package. Each
  PHP thread keeps its own connections.
- **RoadRunner** runs non-thread-safe PHP, with one set of connections
  per worker process. CI uses `runtime/roadrunner-symfony-nyholm`.

Calls to Infinispan are synchronous: a worker waits for the server's
answer before it goes on.

## Tests

Unit tests need the extension but no server:

```sh
composer install
vendor/bin/phpunit --testsuite unit
```

Live tests need Docker for the server:

```sh
ci/infinispan/setup.sh
INFINISPAN_LIVE=1 INFINISPAN_USERNAME=testuser INFINISPAN_PASSWORD=testpass \
  vendor/bin/phpunit --testsuite live
ci/infinispan/teardown.sh
```

`ci/app/smoke.sh` creates a fresh Symfony application with the bundle
and checks the cache, session and lock over HTTP.

## Questions and bug reports

Ask questions in the
[Discussions](https://github.com/marciopaiva/infinispan-hotrod-rs/discussions)
of the source repository, shared by every Infinispan package here.
Report bugs in this package as [issues](https://github.com/marciopaiva/infinispan-symfony/issues).

## License

Licensed under either of [Apache License, Version 2.0](LICENSE-APACHE) or
[MIT license](LICENSE-MIT), at your option.
