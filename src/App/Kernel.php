<?php

declare(strict_types=1);

namespace App;

use App\Http\Request;
use App\Http\Response;
use App\Http\Router;

/**
 * Application kernel - central bootstrap and request handler
 */
class Kernel
{
    private Router $router;

    public function __construct()
    {
        $this->router = new Router();
        $this->registerRoutes();
    }

    /**
     * Handle a request and return a response
     */
    public function handle(Request $request): Response
    {
        return $this->router->dispatch($request);
    }

    /**
     * Register all application routes
     */
    private function registerRoutes(): void
    {
        // Load routes from config
        $routesFile = __DIR__ . '/../../config/routes.php';
        if (file_exists($routesFile)) {
            $registerRoutes = require $routesFile;
            $registerRoutes($this->router);
        }
    }

    /**
     * Get the router instance (useful for debugging)
     */
    public function getRouter(): Router
    {
        return $this->router;
    }
}
