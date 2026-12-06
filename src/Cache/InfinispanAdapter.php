<?php

declare(strict_types=1);

namespace Infinispan\Symfony\Cache;

use Infinispan\Cache;
use Symfony\Component\Cache\Adapter\AbstractAdapter;
use Symfony\Component\Cache\Marshaller\DefaultMarshaller;
use Symfony\Component\Cache\Marshaller\MarshallerInterface;

/**
 * A Symfony cache adapter, PSR-6 and Symfony Cache contracts, on an
 * Infinispan cache.
 *
 * As with the Memcached adapter, namespaces are versioned: clearing a
 * pool stores a new version for its namespace, so the old entries are no
 * longer read, and they stay on the server until they expire. Give pools
 * a default lifetime, or the Infinispan cache an expiration or a size
 * limit, if they are cleared often.
 */
class InfinispanAdapter extends AbstractAdapter
{
    private readonly MarshallerInterface $marshaller;

    /** The argument order is the one Symfony's cache.pool tag fills in. */
    public function __construct(
        private readonly Cache $cache,
        string $namespace = '',
        int $defaultLifetime = 0,
        ?MarshallerInterface $marshaller = null,
    ) {
        parent::__construct($namespace, $defaultLifetime);
        $this->enableVersioning();
        $this->marshaller = $marshaller ?? new DefaultMarshaller();
    }

    protected function doFetch(array $ids): iterable
    {
        if ($ids === []) {
            return [];
        }
        try {
            $found = $this->cache->getMultiple(array_values($ids));
        } catch (\ValueError) {
            // getMultiple needs UTF-8 keys, since they become array keys.
            $found = [];
            foreach ($ids as $id) {
                $found[$id] = $this->cache->get($id);
            }
        }

        $values = [];
        foreach ($found as $id => $stored) {
            if ($stored !== null) {
                $values[(string) $id] = $this->marshaller->unmarshall($stored);
            }
        }

        return $values;
    }

    protected function doHave(string $id): bool
    {
        return $this->cache->containsKey($id);
    }

    protected function doDelete(array $ids): bool
    {
        foreach ($ids as $id) {
            $this->cache->remove($id);
        }

        return true;
    }

    /** Clears the whole Infinispan cache, and only for the empty namespace. */
    protected function doClear(string $namespace): bool
    {
        if ($namespace !== '') {
            return false;
        }
        $this->cache->clear();

        return true;
    }

    protected function doSave(array $values, int $lifetime): array|bool
    {
        $failed = [];
        $values = $this->marshaller->marshall($values, $failed);
        if ($values !== []) {
            // A lifetime of 0 means no expiry of its own, which is also
            // what a TTL of 0 means to the extension.
            $this->cache->putMultiple(array_map('strval', $values), max(0, $lifetime));
        }

        return $failed === [] ? true : $failed;
    }
}
