<?php

declare(strict_types=1);

namespace Infinispan\Symfony\Tests\Live;

use Infinispan\Symfony\Cache\InfinispanAdapter;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class AdapterTest extends LiveTestCase
{
    private function pool(string $id = 'cache.app'): CacheItemPoolInterface&CacheInterface
    {
        $pool = $this->container->get($id);
        $this->assertInstanceOf(InfinispanAdapter::class, $pool);

        return $pool;
    }

    public function test_items_round_trip_with_their_type(): void
    {
        $pool = $this->pool();
        $key = self::key('item');
        foreach (['text', 42, 1.5, true, false, null, ['a' => [1]], new \ArrayObject([1])] as $value) {
            $this->assertTrue($pool->save($pool->getItem($key)->set($value)));
            $item = $pool->getItem($key);
            $this->assertTrue($item->isHit());
            $this->assertEquals($value, $item->get());
        }

        $this->assertFalse($pool->getItem(self::key('missing'))->isHit());
    }

    public function test_the_contracts_get_computes_once(): void
    {
        $pool = $this->pool();
        $key = self::key('computed');
        $calls = 0;
        $compute = function (ItemInterface $item) use (&$calls) {
            $item->expiresAfter(60);

            return 'value '.++$calls;
        };

        $this->assertSame('value 1', $pool->get($key, $compute));
        $this->assertSame('value 1', $pool->get($key, $compute));
        $this->assertTrue($pool->delete($key));
        $this->assertSame('value 2', $pool->get($key, $compute));
    }

    public function test_many_items_and_deletion(): void
    {
        $pool = $this->pool();
        [$a, $b, $c] = [self::key('a'), self::key('b'), self::key('missing')];
        $pool->saveDeferred($pool->getItem($a)->set(1));
        $pool->saveDeferred($pool->getItem($b)->set(2));
        $this->assertTrue($pool->commit());

        $hits = [];
        foreach ($pool->getItems([$a, $b, $c]) as $key => $item) {
            $hits[$key] = $item->isHit() ? $item->get() : 'miss';
        }
        $this->assertSame([$a => 1, $b => 2, $c => 'miss'], $hits);

        $this->assertTrue($pool->hasItem($a));
        $this->assertTrue($pool->deleteItems([$a, $b]));
        $this->assertFalse($pool->hasItem($a));
    }

    public function test_items_expire(): void
    {
        $pool = $this->pool();
        $key = self::key('expiring');
        $pool->save($pool->getItem($key)->set('soon gone')->expiresAfter(1));
        $this->assertTrue($pool->getItem($key)->isHit());

        sleep(2);
        $this->assertFalse($pool->getItem($key)->isHit());
    }

    public function test_clearing_one_pool_leaves_the_others(): void
    {
        $app = $this->pool();
        $short = $this->pool('pool.short');
        $key = self::key('cleared');
        $app->save($app->getItem($key)->set('app'));
        $short->save($short->getItem($key)->set('short'));

        $this->assertTrue($app->clear());
        $this->assertFalse($app->getItem($key)->isHit());
        $this->assertSame('short', $short->getItem($key)->get());
    }

    public function test_the_default_lifetime_applies_to_items_without_one(): void
    {
        $cache = $this->container->get('infinispan.client')->cache('symfony-cache');
        $pool = new InfinispanAdapter($cache, self::key('ns'), 1);
        $key = self::key('lifetime');
        $pool->save($pool->getItem($key)->set('value'));
        $this->assertTrue($pool->getItem($key)->isHit());

        sleep(2);
        $this->assertFalse($pool->getItem($key)->isHit());
    }

    public function test_tags_invalidate_through_a_tag_aware_adapter(): void
    {
        $pool = new TagAwareAdapter($this->pool());
        $key = self::key('tagged');
        $pool->get($key, function (ItemInterface $item) {
            $item->tag(['products']);

            return 'tagged value';
        });
        $this->assertTrue($pool->getItem($key)->isHit());

        $pool->invalidateTags(['products']);
        $this->assertFalse($pool->getItem($key)->isHit());
    }
}
