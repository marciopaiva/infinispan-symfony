<?php

declare(strict_types=1);

namespace Infinispan\Symfony\Tests\Live;

use Infinispan\Client;
use Infinispan\Symfony\Command\CreateCachesCommand;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateCachesCommandTest extends LiveTestCase
{
    public function test_it_creates_the_missing_caches_and_leaves_the_others(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $client = $this->container->get(Client::class);
        $names = ["symfony-cache-$suffix", 'symfony-locks', "symfony-sessions-$suffix"];
        $command = new CreateCachesCommand(
            $client,
            $names,
            '<distributed-cache><encoding media-type="application/octet-stream"/></distributed-cache>',
        );
        $admin = $client->admin();

        try {
            $tester = new CommandTester($command);
            $this->assertSame(0, $tester->execute(['--volatile' => true]));
            $output = $tester->getDisplay();
            $this->assertStringContainsString("created symfony-cache-$suffix", $output);
            $this->assertStringContainsString('exists  symfony-locks', $output);
            $this->assertStringContainsString("created symfony-sessions-$suffix", $output);
            $this->assertContains("symfony-cache-$suffix", $admin->cacheNames());

            $tester->execute([]);
            $this->assertStringContainsString("exists  symfony-cache-$suffix", $tester->getDisplay());

            $cache = $client->cache("symfony-cache-$suffix");
            $cache->put('k', 'v');
            $this->assertSame('v', $cache->get('k'));
        } finally {
            $admin->removeCache("symfony-cache-$suffix");
            $admin->removeCache("symfony-sessions-$suffix");
        }
    }
}
