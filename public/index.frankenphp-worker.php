<?php

declare(strict_types=1);

/**
 * FrankenPHP Worker Mode entry point.
 * Kernel created once and reused across requests (like RoadRunner/OpenSwoole).
 */

use App\Kernel;
use App\Http\Request;

require __DIR__ . '/../vendor/autoload.php';

// Create kernel once (reused across all requests in this worker)
$kernel = new Kernel();

$maxRequests = (int)(getenv('MAX_REQUESTS') ?: 0);
$count = 0;

// FrankenPHP worker loop
while (frankenphp_handle_request(function () use ($kernel, &$count, $maxRequests): void {
    $request = Request::fromGlobals();
    $response = $kernel->handle($request);
    $response->send();

    $count++;
    if ($maxRequests > 0 && $count >= $maxRequests) {
        // Signal worker restart after N requests (memory leak protection)
        exit(0);
    }
})) {
    // Worker loop continues
}
