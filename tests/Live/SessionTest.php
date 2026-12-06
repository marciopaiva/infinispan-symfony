<?php

declare(strict_types=1);

namespace Infinispan\Symfony\Tests\Live;

use Infinispan\Symfony\Session\InfinispanSessionHandler;

final class SessionTest extends LiveTestCase
{
    public function test_the_handler_reads_writes_and_destroys(): void
    {
        $handler = $this->container->get('infinispan.session.handler');
        $this->assertInstanceOf(InfinispanSessionHandler::class, $handler);
        $id = self::key('session');
        $handler->open('', 'PHPSESSID');

        $this->assertSame('', $handler->read($id));
        $this->assertTrue($handler->write($id, 'payload'));
        $this->assertSame('payload', $handler->read($id));
        $this->assertTrue($handler->updateTimestamp($id, 'payload'));
        $this->assertTrue($handler->destroy($id));
        $this->assertSame('', $handler->read($id));
        $this->assertSame(0, $handler->gc(0));
    }

    public function test_sessions_expire_after_the_configured_ttl(): void
    {
        $handler = $this->container->get('infinispan.session.handler');
        $id = self::key('session-ttl');
        $handler->open('', 'PHPSESSID');
        $handler->write($id, 'payload');

        $entry = $this->container->get('infinispan.client')->cache('symfony-sessions')->getWithVersion($id);
        $this->assertGreaterThan(1700, $entry['ttl']);
        $this->assertLessThanOrEqual(1800, $entry['ttl']);
        $handler->destroy($id);
    }
}
