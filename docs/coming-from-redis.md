# Coming from Redis

Most Symfony applications that try Infinispan use Redis today. This page
maps each Redis setting to its Infinispan counterpart, and says plainly
what has none.

## Settings

| With Redis | With Infinispan |
| --- | --- |
| `framework.cache.app: cache.adapter.redis` | `framework.cache.app: cache.adapter.infinispan` |
| `framework.cache.default_redis_provider: 'redis://host:6379'` | `infinispan.servers: 'host:11222'`, several separated by commas |
| A pool with `adapter: cache.adapter.redis` | A pool with `adapter: cache.adapter.infinispan`, and a `provider` for another Infinispan cache |
| `RedisSessionHandler` as `framework.session.handler_id` | `framework.session.handler_id: infinispan.session.handler` |
| `framework.lock: 'redis://host:6379'` | Nothing to set: the bundle makes `infinispan.lock.factory` the application's `LockFactory` |
| Redis databases (`/1`, `/2`) | A cache per purpose: `infinispan.caches.cache`, `sessions` and `locks` |
| `phpredis` or `predis` | The `infinispan` PHP extension, installed with `pie install marciopaiva/infinispan-php` |

Run `bin/console infinispan:caches` once to create the caches, the way
you would create Redis databases or a cluster.

## What works the same

- **Cache pools.** `get` with a callback, `delete` and
  `cache:pool:clear` work as with Redis. Values go through Symfony's
  marshaller.
- **Tags.** Give a pool `tags: true`, or wrap it in `TagAwareAdapter`,
  as you would with a Redis pool that is not the `RedisTagAwareAdapter`:

  ```yaml
  framework:
      cache:
          pools:
              cache.products:
                  adapter: cache.adapter.infinispan
                  tags: true
  ```

  `invalidateTags` works across every process and server node.
- **Sessions.** One entry per session, expiring after the TTL
  (`session.gc_maxlifetime` unless `infinispan.session.ttl` is set).
- **Locks.** Acquiring is atomic on the server, as `SET NX` is, and a
  process whose lock expired cannot extend or release the lock another
  process holds now.

## What differs

- **Clearing a pool** switches it to a new namespace version, as with
  the Memcached adapter, instead of deleting keys. The old entries stay
  on the server until they expire, so give pools a `default_lifetime`,
  or the Infinispan cache an expiration or size limit, if they are
  cleared often.
- **Raw Redis commands** have no counterpart. For the data structures
  they reach, use the extension directly through the client the bundle
  registers, the `infinispan.client` service (an `Infinispan\Client`),
  and `$cache = $client->cache('name')` for one of its caches:

  | Redis | Infinispan |
  | --- | --- |
  | `INCR` on a key used as a counter | `$client->counters()->strong('orders')->incrementAndGet()`, or a weak counter when exact reads do not matter |
  | `SADD`, `SMEMBERS` (a set per key) | `$client->multimap('name')`: `put`, `get`, `removeValue` |
  | `RPUSH`, `LRANGE` (a list per key) | `$client->multimap('name', duplicates: true)`, which keeps repeated values but not their order |
  | `MULTI` / `EXEC` | `$cache->transaction(fn ($tx) => ...)`, optimistic and checked on commit |
  | Keyspace notifications | `$cache->listen()`, in a long-running worker |
  | `SCAN` | `$cache->iterate()` |

  Sorted sets, streams, pub/sub channels, geo and HyperLogLog have no
  counterpart.
- **Messenger's Redis transport** has no Infinispan counterpart. Keep
  Redis, or use the Doctrine or AMQP transport, for queues.

## Expiration, eviction and memory limits

Redis takes these from `redis.conf` (`maxmemory`,
`maxmemory-policy`). Infinispan takes them from each cache's
configuration on the server, never from the client.

- **Expiration per entry** works as with Redis: a pool's
  `default_lifetime`, or the lifetime an item is saved with.
- **A default expiration** for entries stored without one, and an
  **eviction limit**, go in the configuration `infinispan:caches`
  creates the caches with:

  ```yaml
  infinispan:
      cache_configuration: '<distributed-cache><encoding media-type="application/octet-stream"/><memory max-count="100000" when-full="REMOVE"/><expiration max-idle="3600000"/></distributed-cache>'
  ```

  `max-count` caps the number of entries and `max-size="200MB"` caps
  their memory; `when-full="REMOVE"` evicts, like an `allkeys-*` policy.
  `max-idle` is in milliseconds. Keep the lock cache without expiration
  or eviction: create it with the default configuration, or by hand, so
  a lock never disappears while it is held.

## Operations

- **Clustering is built in.** Start more Infinispan nodes with the same
  cluster configuration and they form one cluster. There is no Sentinel
  and no Cluster mode to set up. List one or more nodes in
  `infinispan.servers`; the client discovers the others and sends each
  key to the node that owns it.
- **Replicas.** A distributed cache keeps two copies of every entry by
  default (`owners="2"`), so losing a node loses no data.
- **Persistence** is a cache store in the cache's configuration, such as
  a file store or a database, in place of RDB or AOF.
- **Connections.** The extension keeps its connections for the life of
  the PHP process: a PHP-FPM worker, or a worker in worker mode,
  connects once.
