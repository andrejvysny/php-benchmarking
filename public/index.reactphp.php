<?php

declare(strict_types=1);

/**
 * Worker script for ReactPHP
 * Event-loop based HTTP server with non-blocking I/O
 */

use App\Kernel;
use App\Http\Request;
use React\Http\HttpServer;
use React\Http\Message\Response as ReactResponse;
use React\Socket\SocketServer;
use Psr\Http\Message\ServerRequestInterface;

require __DIR__ . '/../vendor/autoload.php';

// Create kernel once (reused across requests)
$kernel = new Kernel();

$http = new HttpServer(function (ServerRequestInterface $psrRequest) use ($kernel) {
    try {
        $queryParams = $psrRequest->getQueryParams();
        $headers = [];
        foreach ($psrRequest->getHeaders() as $name => $values) {
            $headers[strtolower($name)] = implode(', ', $values);
        }

        $request = new Request(
            method: $psrRequest->getMethod(),
            uri: (string)$psrRequest->getUri(),
            queryParams: $queryParams,
            headers: $headers,
            body: (string)$psrRequest->getBody()
        );

        $response = $kernel->handle($request);

        $body = $response->getBody();
        $headers = $response->getHeaders();
        $headers['Content-Length'] = (string)strlen($body);

        return new ReactResponse(
            $response->getStatusCode(),
            $headers,
            $body
        );
    } catch (\Throwable $e) {
        error_log('ReactPHP worker error: ' . $e->getMessage());

        return new ReactResponse(
            500,
            ['Content-Type' => 'application/json'],
            json_encode([
                'error' => 'Internal server error',
                'message' => $e->getMessage(),
            ])
        );
    }
});

$socket = new SocketServer('0.0.0.0:8080');
$http->listen($socket);

// Graceful shutdown on SIGTERM/SIGINT
$loop = \React\EventLoop\Loop::get();
if (function_exists('pcntl_signal')) {
    $shutdown = function () use ($socket, $loop) {
        echo "ReactPHP server shutting down gracefully\n";
        $socket->close();
        $loop->addTimer(1, function () use ($loop) {
            $loop->stop();
        });
    };
    pcntl_signal(SIGTERM, $shutdown);
    pcntl_signal(SIGINT, $shutdown);
}

echo "ReactPHP HTTP server started on 0.0.0.0:8080\n";
