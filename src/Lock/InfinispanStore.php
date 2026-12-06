<?php

declare(strict_types=1);

namespace Infinispan\Symfony\Lock;

use Infinispan\Cache;
use Symfony\Component\Lock\Exception\InvalidArgumentException;
use Symfony\Component\Lock\Exception\InvalidTtlException;
use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Lock\Store\ExpiringStoreTrait;

/**
 * A Symfony Lock store on an Infinispan cache: each lock is an entry
 * whose value is a random token held by the Key.
 *
 * Saving is putIfAbsent. Refreshing and deleting check the token and
 * write only if the entry still has the version that was read, so a
 * process whose lock expired never extends or deletes the lock another
 * process holds now.
 */
class InfinispanStore implements PersistingStoreInterface
{
    use ExpiringStoreTrait;

    public function __construct(private readonly Cache $cache, private readonly int $initialTtl = 300)
    {
        if ($initialTtl < 1) {
            throw new InvalidArgumentException(sprintf('"%s()" expects a strictly positive TTL, got %d.', __METHOD__, $initialTtl));
        }
    }

    public function save(Key $key): void
    {
        $token = $this->token($key);
        $key->reduceLifetime($this->initialTtl);
        if (! $this->cache->putIfAbsent((string) $key, $token, $this->initialTtl)) {
            // Held already, possibly by this Key: try to extend it.
            $this->putOffExpiration($key, $this->initialTtl);
        }

        $this->checkNotExpired($key);
    }

    public function putOffExpiration(Key $key, float $ttl): void
    {
        if ($ttl < 1) {
            throw new InvalidTtlException(sprintf('"%s()" expects a TTL of at least 1 second, got %s.', __METHOD__, $ttl));
        }
        $seconds = (int) ceil($ttl);
        $token = $this->token($key);
        $entry = $this->cache->getWithVersion((string) $key);
        $key->reduceLifetime($seconds);

        $extended = match (true) {
            // It expired, but nobody took it in the meantime.
            $entry === null => $this->cache->putIfAbsent((string) $key, $token, $seconds),
            $entry['value'] !== $token => false,
            default => $this->cache->replaceWithVersion((string) $key, $token, $entry['version'], $seconds),
        };
        if (! $extended) {
            throw new LockConflictedException();
        }

        $this->checkNotExpired($key);
    }

    public function delete(Key $key): void
    {
        $entry = $this->cache->getWithVersion((string) $key);
        if ($entry !== null && $entry['value'] === $this->token($key)) {
            $this->cache->removeWithVersion((string) $key, $entry['version']);
        }
    }

    public function exists(Key $key): bool
    {
        return $this->cache->get((string) $key) === $this->token($key);
    }

    private function token(Key $key): string
    {
        if (! $key->hasState(self::class)) {
            $key->setState(self::class, base64_encode(random_bytes(32)));
        }

        return $key->getState(self::class);
    }
}
