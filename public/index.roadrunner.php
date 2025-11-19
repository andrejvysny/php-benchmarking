<?php

declare(strict_types=1);

/**
 * Worker script for RoadRunner
 * Uses RoadRunner's PSR-7 worker for long-running process
 */

use Spiral\RoadRunner\Worker;
use Spiral\RoadRunner\Http\PSR7Worker;
use App\Kernel;
use App\Http\Request;

require __DIR__ . '/../vendor/autoload.php';

// Create RoadRunner worker
$worker = Worker::create();
$psr7Worker = new PSR7Worker($worker);

// Create kernel once (reused across requests)
$kernel = new Kernel();

// Request handling loop
while ($req = $psr7Worker->waitRequest()) {
    try {
        // Convert PSR-7 request to our Request object
        $request = new Request(
            method: $req->getMethod(),
            uri: (string)$req->getUri(),
            queryParams: $req->getQueryParams(),
            headers: array_change_key_case($req->getHeaders(), CASE_LOWER),
            body: (string)$req->getBody()
        );

        // Handle request with kernel
        $response = $kernel->handle($request);

        // Convert our Response to PSR-7 and send
        $psr7Worker->respond(
            new \Nyholm\Psr7\Response(
                status: $response->getStatusCode(),
                headers: $response->getHeaders(),
                body: $response->getBody()
            )
        );
    } catch (\Throwable $e) {
        // On error, send error response
        $psr7Worker->respond(
            new \Nyholm\Psr7\Response(
                status: 500,
                headers: ['Content-Type' => 'application/json'],
                body: json_encode([
                    'error' => 'Internal server error',
                    'message' => $e->getMessage(),
                ])
            )
        );

        error_log('RoadRunner worker error: ' . $e->getMessage());
    }
}
