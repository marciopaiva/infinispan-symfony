<?php

// Copied into a fresh symfony/skeleton app by ci/worker/run.sh: what the
// worker that served the request holds, so the script can check that
// each worker connects once however many requests it serves, across the
// kernel.reset that worker mode runs between requests.

namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;

final class WorkerController
{
    /** Grows only while the kernel stays in memory, as in worker mode. */
    private static int $served = 0;

    #[Route('/worker')]
    public function __invoke(CacheInterface $cache): JsonResponse
    {
        $cache->get('worker-probe', fn () => 'probe');

        return new JsonResponse(infinispan_process_info() + ['served' => ++self::$served]);
    }
}
