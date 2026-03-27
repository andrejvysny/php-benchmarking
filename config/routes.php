<?php

declare(strict_types=1);

use App\Controller\ApiController;
use App\Controller\BenchmarkController;
use App\Controller\DatabaseController;
use App\Http\Router;

return function (Router $router) {
    $controller = new BenchmarkController();

    $router->get('/health', [$controller, 'health']);

    $router->get('/cpu', [$controller, 'cpu']);
    $router->get('/memory', [$controller, 'memory']);
    $router->get('/io', [$controller, 'io']);
    $router->get('/mixed', [$controller, 'mixed']);

    $router->get('/json', [$controller, 'json']);
    $router->post('/json', [$controller, 'json']);

    // New benchmark endpoints
    $router->get('/benchmark/streaming', [$controller, 'streaming']);
    $router->get('/benchmark/concurrent', [$controller, 'concurrent']);

    // Database endpoints
    $dbController = new DatabaseController();

    $router->get('/database/health', [$dbController, 'health']);

    $router->get('/database/user', [$dbController, 'getUserById']);
    $router->get('/database/user/by-email', [$dbController, 'getUserByEmail']);
    $router->get('/database/posts/count', [$dbController, 'getPostsCount']);
    $router->post('/database/user/login', [$dbController, 'updateUserLogin']);
    $router->post('/database/posts', [$dbController, 'createPost']);
    $router->get('/database/simple/batch', [$dbController, 'simpleBatch']);

    $router->get('/database/user/with-posts', [$dbController, 'getUserWithPosts']);
    $router->get('/database/posts/recent', [$dbController, 'getRecentPosts']);
    $router->get('/database/post/with-comments', [$dbController, 'getPostWithComments']);
    $router->get('/database/aggregation/by-country', [$dbController, 'getAggregationByCountry']);
    $router->get('/database/search/posts', [$dbController, 'searchPosts']);

    $router->get('/database/complex/user-activity', [$dbController, 'getUserActivityDashboard']);
    $router->get('/database/complex/cte-active-users', [$dbController, 'getCteActiveUsers']);
    $router->get('/database/complex/category-tree', [$dbController, 'getRecursiveCategoryTree']);

    $router->get('/database/workload/read-heavy', [$dbController, 'readHeavyWorkload']);
    $router->get('/database/workload/write-heavy', [$dbController, 'writeHeavyWorkload']);

    $router->get('/database/parallel', [$dbController, 'parallelQueries']);

    // Real-world API simulation
    $apiController = new ApiController();

    $router->get('/api/users', [$apiController, 'listUsers']);
    $router->get('/api/users/feed', [$apiController, 'getUserFeed']);
    $router->post('/api/posts', [$apiController, 'createPost']);
    $router->get('/api/search', [$apiController, 'search']);
};
