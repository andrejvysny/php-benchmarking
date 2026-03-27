<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Simple router that maps paths to handlers
 */
class Router
{
    /** @var array<string, callable> */
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->addRoute('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->addRoute('POST', $path, $handler);
    }

    private function addRoute(string $method, string $path, callable $handler): void
    {
        $key = $method . ' ' . $path;
        $this->routes[$key] = $handler;
    }

    /**
     * Dispatch a request to the appropriate handler
     *
     * @return Response
     */
    public function dispatch(Request $request): Response
    {
        $key = $request->getMethod() . ' ' . $request->getPath();

        if (!isset($this->routes[$key])) {
            return Response::json([
                'error' => 'Not found',
                'path' => $request->getPath(),
            ], 404);
        }

        $handler = $this->routes[$key];

        try {
            $response = $handler($request);

            // Allow handlers to return arrays (auto-convert to JSON)
            if (is_array($response)) {
                return Response::json($response);
            }

            return $response;
        } catch (\Throwable $e) {
            $debug = (bool)(getenv('APP_DEBUG') ?: false);
            $data = ['error' => 'Internal server error'];
            if ($debug) {
                $data['message'] = $e->getMessage();
                $data['file'] = $e->getFile();
                $data['line'] = $e->getLine();
            }
            return Response::json($data, 500);
        }
    }

    /**
     * Get all registered routes (for debugging)
     */
    public function getRoutes(): array
    {
        return array_keys($this->routes);
    }
}
