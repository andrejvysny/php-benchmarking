<?php

declare(strict_types=1);

/**
 * Worker script for OpenSwoole
 * Coroutine-based HTTP server with native async support
 */

use App\Kernel;
use App\Http\Request;

require __DIR__ . '/../vendor/autoload.php';

$server = new \OpenSwoole\HTTP\Server('0.0.0.0', 8080);

$workerNum = (int)(getenv('BENCH_WORKERS') ?: (shell_exec('nproc') ?: 4));

$server->set([
    'worker_num' => $workerNum,
    'max_request' => 10000,
    'enable_coroutine' => true,
    'open_http2_protocol' => false,
    'log_level' => SWOOLE_LOG_ERROR,
]);

// Create kernel once per worker (reused across requests)
$kernel = null;

$server->on('workerStart', function () use (&$kernel) {
    $kernel = new Kernel();
});

$server->on('request', function (\OpenSwoole\HTTP\Request $swooleRequest, \OpenSwoole\HTTP\Response $swooleResponse) use (&$kernel) {
    try {
        $queryParams = $swooleRequest->get ?? [];
        $headers = [];
        foreach ($swooleRequest->header ?? [] as $key => $value) {
            $headers[strtolower($key)] = $value;
        }

        $request = new Request(
            method: $swooleRequest->server['request_method'] ?? 'GET',
            uri: $swooleRequest->server['request_uri'] ?? '/',
            queryParams: $queryParams,
            headers: $headers,
            body: $swooleRequest->rawContent() ?: ''
        );

        $response = $kernel->handle($request);

        $swooleResponse->status($response->getStatusCode());
        $body = $response->getBody();
        $swooleResponse->header('Content-Length', (string)strlen($body));
        foreach ($response->getHeaders() as $name => $value) {
            $swooleResponse->header($name, $value);
        }
        $swooleResponse->end($body);
    } catch (\Throwable $e) {
        $swooleResponse->status(500);
        $swooleResponse->header('Content-Type', 'application/json');
        $swooleResponse->end(json_encode([
            'error' => 'Internal server error',
            'message' => $e->getMessage(),
        ]));

        error_log('OpenSwoole worker error: ' . $e->getMessage());
    }
});

// Graceful shutdown: clean up connection pools
$server->on('shutdown', function () {
    echo "OpenSwoole server shutting down gracefully\n";
});

$server->on('workerStop', function () {
    echo "OpenSwoole worker stopped\n";
});

echo "OpenSwoole HTTP server started on 0.0.0.0:8080 (workers: {$workerNum})\n";
$server->start();
