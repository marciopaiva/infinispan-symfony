<?php

declare(strict_types=1);

namespace Infinispan\Symfony\Session;

use Infinispan\Cache;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\AbstractSessionHandler;

/**
 * Symfony sessions in an Infinispan cache. Each session is one entry that
 * expires after the TTL, session.gc_maxlifetime by default; the server
 * removes expired sessions, so garbage collection has nothing to do.
 */
class InfinispanSessionHandler extends AbstractSessionHandler
{
    private readonly string $prefix;
    private readonly int|\Closure|null $ttl;

    /**
     * @param  array{prefix?: string, ttl?: int|\Closure|null}  $options
     *         prefix is prepended to session IDs; ttl is in seconds, or a
     *         closure returning them.
     */
    public function __construct(private readonly Cache $cache, array $options = [])
    {
        if ($unknown = array_diff(array_keys($options), ['prefix', 'ttl'])) {
            throw new \InvalidArgumentException(sprintf('The following options are not supported "%s".', implode(', ', $unknown)));
        }
        $this->prefix = $options['prefix'] ?? '';
        $this->ttl = $options['ttl'] ?? null;
    }

    public function close(): bool
    {
        return true;
    }

    protected function doRead(#[\SensitiveParameter] string $sessionId): string
    {
        return $this->cache->get($this->prefix.$sessionId) ?? '';
    }

    protected function doWrite(#[\SensitiveParameter] string $sessionId, string $data): bool
    {
        $this->cache->put($this->prefix.$sessionId, $data, $this->ttl());

        return true;
    }

    /**
     * Called instead of write when the data did not change. Writing the
     * same data again sets the new expiry in one request.
     */
    public function updateTimestamp(#[\SensitiveParameter] string $sessionId, string $data): bool
    {
        if ($data === '') {
            return $this->destroy($sessionId);
        }

        return $this->doWrite($sessionId, $data);
    }

    protected function doDestroy(#[\SensitiveParameter] string $sessionId): bool
    {
        $this->cache->remove($this->prefix.$sessionId);

        return true;
    }

    public function gc(int $maxlifetime): int|false
    {
        return 0;
    }

    private function ttl(): int
    {
        $ttl = $this->ttl instanceof \Closure ? ($this->ttl)() : $this->ttl;

        return max(1, (int) ($ttl ?? \ini_get('session.gc_maxlifetime')));
    }
}
