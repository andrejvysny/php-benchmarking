<?php

declare(strict_types=1);

/**
 * Common bootstrap for traditional request-response cycle
 * Used by PHP-FPM and FrankenPHP
 */

require_once __DIR__ . '/../vendor/autoload.php';

use App\Kernel;
use App\Http\Request;

// Create kernel
$kernel = new Kernel();

// Create request from globals
$request = Request::fromGlobals();

// Handle request
$response = $kernel->handle($request);

// Send response
$response->send();
