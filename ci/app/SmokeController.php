<?php

// Copied into a fresh symfony/skeleton app by ci/app/smoke.sh: one
// request that uses the app cache pool, the session and a lock, the way
// an application would.

namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;

final class SmokeController
{
    #[Route('/smoke')]
    public function __invoke(Request $request, CacheInterface $cache, LockFactory $locks): JsonResponse
    {
        $session = $request->getSession();
        $session->set('mine', $session->get('mine', 0) + 1);

        $lock = $locks->createLock('smoke-lock', 10);
        $held = $lock->acquire();
        $lock->release();

        return new JsonResponse([
            'cache' => get_class($cache),
            'mine' => $session->get('mine'),
            'remembered' => $cache->get('smoke-remembered', fn () => 'first '.$session->get('mine')),
            'lock' => $held,
        ]);
    }
}
