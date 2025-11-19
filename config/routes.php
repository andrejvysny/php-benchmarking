<?php

declare(strict_types=1);

use App\Controller\BenchmarkController;
use App\Http\Router;

/**
 * Define all application routes
 */
return function (Router $router) {
    $controller = new BenchmarkController();

    // Health check
    $router->get('/health', [$controller, 'health']);

    // Benchmark endpoints
    $router->get('/cpu', [$controller, 'cpu']);
    $router->get('/memory', [$controller, 'memory']);
    $router->get('/io', [$controller, 'io']);
    $router->get('/mixed', [$controller, 'mixed']);

    // JSON endpoint (accepts both GET and POST)
    $router->get('/json', [$controller, 'json']);
    $router->post('/json', [$controller, 'json']);
};
