<?php

declare(strict_types=1);

namespace Infinispan\Symfony\Tests\Live;

use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\LockFactory;

final class LockTest extends LiveTestCase
{
    private function factory(): LockFactory
    {
        return $this->container->get('lock.factory');
    }

    public function test_only_one_holder_at_a_time(): void
    {
        $resource = self::key('lock');
        $first = $this->factory()->createLock($resource, 60);
        $second = $this->factory()->createLock($resource, 60);

        $this->assertTrue($first->acquire());
        $this->assertFalse($second->acquire());
        $this->assertTrue($first->isAcquired());
        $this->assertFalse($second->isAcquired());

        $second->release();
        $this->assertTrue($first->isAcquired(), 'releasing a lock someone else holds does nothing');

        $first->release();
        $this->assertTrue($second->acquire());
        $second->release();
    }

    public function test_refresh_extends_a_held_lock(): void
    {
        $lock = $this->factory()->createLock(self::key('lock-refresh'), 1);
        $this->assertTrue($lock->acquire());
        $lock->refresh(60);

        sleep(2);
        $this->assertTrue($lock->isAcquired());
        $this->assertGreaterThan(50, $lock->getRemainingLifetime());
        $lock->release();
    }

    public function test_an_expired_lock_taken_by_someone_else_stays_theirs(): void
    {
        $resource = self::key('lock-expired');
        $former = $this->factory()->createLock($resource, 1, autoRelease: false);
        $this->assertTrue($former->acquire());

        sleep(2);
        $current = $this->factory()->createLock($resource, 60);
        $this->assertTrue($current->acquire());

        $former->release();
        $this->assertTrue($current->isAcquired());
        $this->assertFalse($former->isAcquired());

        try {
            $former->refresh(60);
            $this->fail('refreshing a lock someone else holds should fail');
        } catch (LockConflictedException) {
            $this->assertTrue($current->isAcquired());
        }
        $current->release();
    }
}
