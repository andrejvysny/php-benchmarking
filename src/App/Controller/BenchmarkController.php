<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;

/**
 * Controller with various benchmark endpoints simulating different workloads
 */
class BenchmarkController
{
    /**
     * CPU-bound endpoint: calculate prime numbers
     * Query param: n (default: 10000)
     */
    public function cpu(Request $request): Response
    {
        $n = (int)$request->getQueryParam('n', 10000);
        $n = max(1, min($n, 100000)); // Clamp between 1 and 100k

        $primes = $this->calculatePrimes($n);

        return Response::json([
            'endpoint' => 'cpu',
            'operation' => 'prime_calculation',
            'limit' => $n,
            'count' => count($primes),
            'sample' => array_slice($primes, -10), // Last 10 primes
        ]);
    }

    /**
     * Memory-bound endpoint: allocate and manipulate arrays
     * Query param: size (default: 1000)
     */
    public function memory(Request $request): Response
    {
        $size = (int)$request->getQueryParam('size', 1000);
        $size = max(10, min($size, 50000)); // Clamp between 10 and 50k

        $data = [];
        for ($i = 0; $i < $size; $i++) {
            $data[] = [
                'id' => $i,
                'name' => 'Item ' . $i,
                'value' => random_int(1, 1000),
                'timestamp' => time(),
                'metadata' => [
                    'type' => 'benchmark',
                    'iteration' => $i,
                    'hash' => md5((string)$i),
                ],
            ];
        }

        // Manipulate the data
        usort($data, fn($a, $b) => $b['value'] <=> $a['value']);

        // Serialize and deserialize
        $json = json_encode($data);
        $decoded = json_decode($json, true);

        return Response::json([
            'endpoint' => 'memory',
            'operation' => 'array_manipulation',
            'size' => $size,
            'json_size' => strlen($json),
            'memory_peak_bytes' => memory_get_peak_usage(true),
            'memory_current_bytes' => memory_get_usage(true),
            'memory_peak_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
            'top_items' => array_slice($decoded, 0, 5),
        ]);
    }

    /**
     * I/O-bound endpoint: read/write files
     * Query param: operations (default: 10)
     */
    public function io(Request $request): Response
    {
        $operations = (int)$request->getQueryParam('operations', 10);
        $operations = max(1, min($operations, 100));

        $tmpDir = sys_get_temp_dir() . '/php-bench';
        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0755, true);
        }

        $filesWritten = [];
        $filesRead = [];

        $pid = getmypid();
        for ($i = 0; $i < $operations; $i++) {
            $filename = $tmpDir . '/bench_' . $pid . '_' . $i . '_' . mt_rand() . '.json';
            $data = [
                'iteration' => $i,
                'timestamp' => microtime(true),
                'data' => str_repeat('X', 1024), // 1KB of data
            ];

            // Write
            file_put_contents($filename, json_encode($data));
            $filesWritten[] = $filename;

            // Read back
            $content = file_get_contents($filename);
            $decoded = json_decode($content, true);
            $filesRead[] = $decoded['iteration'];

            // Clean up
            unlink($filename);
        }

        return Response::json([
            'endpoint' => 'io',
            'operation' => 'file_read_write',
            'operations' => $operations,
            'files_written' => count($filesWritten),
            'files_read' => count($filesRead),
        ]);
    }

    /**
     * Mixed workload: CPU + I/O combined
     * Query params: n (default: 5000), operations (default: 5)
     */
    public function mixed(Request $request): Response
    {
        $n = (int)$request->getQueryParam('n', 5000);
        $operations = (int)$request->getQueryParam('operations', 5);

        // CPU work: calculate primes
        $primes = $this->calculatePrimes($n);

        // I/O work: write results to file
        $tmpDir = sys_get_temp_dir() . '/php-bench';
        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0755, true);
        }

        $filesProcessed = 0;
        for ($i = 0; $i < $operations; $i++) {
            $filename = $tmpDir . '/mixed_' . getmypid() . '_' . $i . '_' . mt_rand() . '.json';
            $data = [
                'primes_sample' => array_slice($primes, -10),
                'hash' => hash('sha256', implode(',', $primes)),
            ];

            file_put_contents($filename, json_encode($data));
            $content = file_get_contents($filename);
            json_decode($content, true); // Parse it
            unlink($filename);
            $filesProcessed++;
        }

        return Response::json([
            'endpoint' => 'mixed',
            'operation' => 'cpu_and_io',
            'primes_calculated' => count($primes),
            'files_processed' => $filesProcessed,
        ]);
    }

    /**
     * JSON API endpoint: parse input and transform
     * Expects JSON body with 'items' array
     */
    public function json(Request $request): Response
    {
        $input = $request->getJsonBody();

        if ($input === null) {
            // No input provided, generate sample data
            $items = [];
            for ($i = 0; $i < 100; $i++) {
                $items[] = [
                    'id' => $i,
                    'name' => 'Product ' . $i,
                    'price' => random_int(10, 1000) / 10,
                ];
            }
        } else {
            $items = $input['items'] ?? [];
        }

        // Transform: add computed fields
        $transformed = array_map(function ($item) {
            $item['price_with_tax'] = ($item['price'] ?? 0) * 1.2;
            $item['hash'] = md5(json_encode($item));
            return $item;
        }, $items);

        return Response::json([
            'endpoint' => 'json',
            'operation' => 'json_transform',
            'items_count' => count($transformed),
            'items' => array_slice($transformed, 0, 10), // Return first 10
        ]);
    }

    /**
     * Health check endpoint
     */
    public function health(Request $request): Response
    {
        return Response::json([
            'status' => 'ok',
            'timestamp' => time(),
            'php_version' => PHP_VERSION,
        ]);
    }

    /**
     * Streaming response: send N chunks with flush between each.
     * Tests runtime's streaming capability and output buffering.
     */
    public function streaming(Request $request): Response
    {
        $chunks = (int)$request->getQueryParam('chunks', 10);
        $chunks = max(1, min($chunks, 100));
        $chunkSize = (int)$request->getQueryParam('chunk_size', 1024);
        $chunkSize = max(64, min($chunkSize, 8192));

        $data = [];
        for ($i = 0; $i < $chunks; $i++) {
            $data[] = [
                'chunk' => $i,
                'data' => str_repeat('X', $chunkSize),
                'timestamp' => microtime(true),
            ];
        }

        return Response::json([
            'endpoint' => 'benchmark/streaming',
            'operation' => 'chunked_response',
            'chunks' => $chunks,
            'chunk_size' => $chunkSize,
            'total_bytes' => $chunks * $chunkSize,
            'data' => $data,
        ]);
    }

    /**
     * Concurrent operations: execute N independent CPU tasks.
     * Sequential in traditional runtimes; tests overhead of task dispatch.
     */
    public function concurrent(Request $request): Response
    {
        $tasks = (int)$request->getQueryParam('tasks', 5);
        $tasks = max(1, min($tasks, 20));

        $startTime = microtime(true);
        $results = [];

        for ($t = 0; $t < $tasks; $t++) {
            $taskStart = microtime(true);
            // Each task: small prime calculation + hash
            $primes = $this->calculatePrimes(1000);
            $hash = hash('sha256', implode(',', $primes));
            $taskDuration = (microtime(true) - $taskStart) * 1000;

            $results[] = [
                'task' => $t,
                'prime_count' => count($primes),
                'hash' => substr($hash, 0, 16),
                'duration_ms' => round($taskDuration, 3),
            ];
        }

        $totalDuration = (microtime(true) - $startTime) * 1000;
        $sumIndividual = array_sum(array_column($results, 'duration_ms'));

        return Response::json([
            'endpoint' => 'benchmark/concurrent',
            'operation' => 'concurrent_tasks',
            'task_count' => $tasks,
            'total_duration_ms' => round($totalDuration, 3),
            'sum_individual_ms' => round($sumIndividual, 3),
            'parallelism_ratio' => $sumIndividual > 0 ? round($sumIndividual / $totalDuration, 2) : 1.0,
            'results' => $results,
        ]);
    }

    /**
     * Calculate prime numbers up to n using Sieve of Eratosthenes
     */
    private function calculatePrimes(int $n): array
    {
        if ($n < 2) {
            return [];
        }

        $sieve = array_fill(0, $n + 1, true);
        $sieve[0] = $sieve[1] = false;

        for ($i = 2; $i * $i <= $n; $i++) {
            if ($sieve[$i]) {
                for ($j = $i * $i; $j <= $n; $j += $i) {
                    $sieve[$j] = false;
                }
            }
        }

        $primes = [];
        foreach ($sieve as $num => $isPrime) {
            if ($isPrime) {
                $primes[] = $num;
            }
        }

        return $primes;
    }
}
