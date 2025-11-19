<?php

declare(strict_types=1);

/**
 * Benchmark endpoint definitions and configurations
 */
return [
    'endpoints' => [
        'cpu' => [
            'path' => '/cpu',
            'description' => 'CPU-bound workload: prime number calculation using Sieve of Eratosthenes',
            'method' => 'GET',
            'default_params' => [
                'n' => 10000,
            ],
            'param_description' => [
                'n' => 'Calculate primes up to this number (max: 100000)',
            ],
        ],
        'memory' => [
            'path' => '/memory',
            'description' => 'Memory-bound workload: allocate, manipulate, and serialize arrays',
            'method' => 'GET',
            'default_params' => [
                'size' => 1000,
            ],
            'param_description' => [
                'size' => 'Number of items to allocate (max: 50000)',
            ],
        ],
        'io' => [
            'path' => '/io',
            'description' => 'I/O-bound workload: file read/write operations',
            'method' => 'GET',
            'default_params' => [
                'operations' => 10,
            ],
            'param_description' => [
                'operations' => 'Number of file operations to perform (max: 100)',
            ],
        ],
        'mixed' => [
            'path' => '/mixed',
            'description' => 'Mixed workload: combines CPU and I/O operations',
            'method' => 'GET',
            'default_params' => [
                'n' => 5000,
                'operations' => 5,
            ],
            'param_description' => [
                'n' => 'Primes to calculate',
                'operations' => 'File operations to perform',
            ],
        ],
        'json' => [
            'path' => '/json',
            'description' => 'JSON API workload: parse and transform JSON data',
            'method' => 'GET',
            'default_params' => [],
            'param_description' => [],
            'notes' => 'Can accept POST with JSON body containing "items" array',
        ],
    ],
];
