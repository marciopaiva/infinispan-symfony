# Changelog

All notable changes to `marciopaiva/infinispan-symfony` are documented
here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and versioning
follows [Semantic Versioning](https://semver.org/).


## [Unreleased]

## [0.3.3] - 2026-12-17

### Added

- `EXTERNAL` as the SASL mechanism, without a user name: the client
  authenticates with the TLS client certificate. It needs version 0.10.1
  or later of the extension, which also adds `SCRAM-SHA-256`.

### Changed

- Test against version 0.10.1 of the extension in CI.

## [0.3.2] - 2026-12-13

### Changed

- Accept version 0.10 of the infinispan extension, which adds
  `Cache::continuousQuery` and `Client::protoSchemaErrors`, and test
  against it in CI.

## [0.3.1] - 2026-12-13

### Changed

- Accept version 0.9 of the infinispan extension, which adds
  `Infinispan\ProtoStream`, and test against it in CI.

## [0.3.0] - 2026-12-12

### Added

- The `intelligence` option, passed to the extension's option of the
  same name. `basic` keeps the client to `servers`, for a server in a
  container whose announced address the application cannot reach.
  Needs version 0.8 of the extension.

## [0.2.4] - 2026-12-12

### Changed

- Accept version 0.8 of the infinispan extension, which adds an
  `intelligence` option, and test against it in CI.

## [0.2.3] - 2026-12-11

### Added

- A guide for applications that use Redis today,
  `docs/coming-from-redis.md` (#8).

### Changed

- Accept version 0.7 of the infinispan extension, which adds a `uri`
  option, and test against it in CI.

## [0.2.2] - 2026-12-09

### Added

- CI runs a fresh application in worker mode on FrankenPHP and
  RoadRunner, and the README has a worker mode section (#9).

### Changed

- Accepts the `infinispan` extension 0.6, which adds thread-safe PHP
  (FrankenPHP), and CI tests against it.

## [0.2.1] - 2026-12-06

### Changed

- Accepts the `infinispan` extension 0.5, and CI tests against it.

## [0.2.0] - 2026-12-06

### Added

- `bin/console infinispan:caches`, which creates the caches the
  services use when they are missing, with the configuration in
  `infinispan.cache_configuration`.

### Changed

- Requires the `infinispan` extension 0.3 or 0.4, for its administration
  API,
  and `symfony/console`.

## [0.1.0] - 2026-12-06

### Added

- `InfinispanAdapter`, a Symfony cache adapter (PSR-6 and Symfony Cache
  contracts) with versioned namespaces, so each pool clears on its own.
- `InfinispanSessionHandler`, a Symfony session handler.
- `InfinispanStore`, a Symfony Lock store that only the holder can
  refresh or release, using Infinispan's versioned operations.
- `InfinispanBundle`, which registers the client, the
  `cache.adapter.infinispan` adapter, `infinispan.session.handler` and
  `infinispan.lock.store`.
- Symfony 7.4 and 8, on PHP 8.2 to 8.5, with the `infinispan` extension
  0.2.

[Unreleased]: https://github.com/marciopaiva/infinispan-symfony/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/marciopaiva/infinispan-symfony/releases/tag/v0.1.0
