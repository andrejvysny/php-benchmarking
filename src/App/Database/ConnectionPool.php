<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

class ConnectionPool
{
    /** @var array<PDO> */
    private array $connections = [];
    
    /** @var array<int, PDO> */
    private array $inUse = [];
    
    /** @var array<string, int|float> */
    private array $metrics = [
        'acquisitions' => 0,
        'releases' => 0,
        'wait_time_total' => 0.0,
        'exhaustions' => 0,
        'created_connections' => 0,
        'failed_acquisitions' => 0,
    ];

    public function __construct(
        private ConnectionFactory $factory,
        private int $maxSize = 10,
        private int $minSize = 2,
        private int $waitTimeout = 5000,
    ) {
        if ($minSize < 1) {
            throw new RuntimeException('minSize must be at least 1');
        }
        
        if ($maxSize < $minSize) {
            throw new RuntimeException('maxSize must be >= minSize');
        }

        for ($i = 0; $i < $this->minSize; $i++) {
            $this->connections[] = $this->createConnection();
        }
    }

    public function acquire(): PDO
    {
        $startTime = microtime(true);
        $this->metrics['acquisitions']++;

        if (!empty($this->connections)) {
            $conn = array_pop($this->connections);
            
            if (!$this->isConnectionAlive($conn)) {
                $conn = $this->createConnection();
            }
            
            $this->inUse[spl_object_id($conn)] = $conn;
            return $conn;
        }

        if (count($this->inUse) < $this->maxSize) {
            $conn = $this->createConnection();
            $this->inUse[spl_object_id($conn)] = $conn;
            return $conn;
        }

        $endTime = microtime(true) + ($this->waitTimeout / 1000);
        
        while (microtime(true) < $endTime) {
            usleep(10000);
            
            if (!empty($this->connections)) {
                $waitTime = (microtime(true) - $startTime) * 1000;
                $this->metrics['wait_time_total'] += $waitTime;
                
                $conn = array_pop($this->connections);
                
                if (!$this->isConnectionAlive($conn)) {
                    $conn = $this->createConnection();
                }
                
                $this->inUse[spl_object_id($conn)] = $conn;
                return $conn;
            }
        }

        $this->metrics['exhaustions']++;
        $this->metrics['failed_acquisitions']++;
        
        throw new RuntimeException(sprintf(
            'Connection pool exhausted (max_size=%d, in_use=%d, wait_timeout=%dms)',
            $this->maxSize,
            count($this->inUse),
            $this->waitTimeout
        ));
    }

    public function release(PDO $conn): void
    {
        $id = spl_object_id($conn);

        if (isset($this->inUse[$id])) {
            unset($this->inUse[$id]);
            
            if (count($this->connections) + count($this->inUse) < $this->maxSize) {
                $this->connections[] = $conn;
                $this->metrics['releases']++;
            }
        }
    }

    /**
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    public function execute(callable $callback): mixed
    {
        $conn = $this->acquire();

        try {
            $result = $callback($conn);
            $this->release($conn);
            return $result;
        } catch (\Throwable $e) {
            $this->release($conn);
            throw $e;
        }
    }

    /**
     * Execute callback with timing breakdown (pool acquire time vs query time).
     * @template T
     * @param callable(PDO): T $callback
     * @return array{result: T, pool_time_ms: float, query_time_ms: float}
     */
    public function executeWithTiming(callable $callback): array
    {
        $acquireStart = microtime(true);
        $conn = $this->acquire();
        $poolTime = (microtime(true) - $acquireStart) * 1000;

        try {
            $queryStart = microtime(true);
            $result = $callback($conn);
            $queryTime = (microtime(true) - $queryStart) * 1000;
            $this->release($conn);

            return [
                'result' => $result,
                'pool_time_ms' => round($poolTime, 3),
                'query_time_ms' => round($queryTime, 3),
            ];
        } catch (\Throwable $e) {
            $this->release($conn);
            throw $e;
        }
    }

    public function getMetrics(): array
    {
        $avgWaitTime = $this->metrics['acquisitions'] > 0
            ? $this->metrics['wait_time_total'] / $this->metrics['acquisitions']
            : 0.0;

        return [
            'pool_size_max' => $this->maxSize,
            'pool_size_min' => $this->minSize,
            'available' => count($this->connections),
            'in_use' => count($this->inUse),
            'acquisitions' => $this->metrics['acquisitions'],
            'releases' => $this->metrics['releases'],
            'exhaustions' => $this->metrics['exhaustions'],
            'failed_acquisitions' => $this->metrics['failed_acquisitions'],
            'created_connections' => $this->metrics['created_connections'],
            'avg_wait_time_ms' => round($avgWaitTime, 2),
            'total_wait_time_ms' => round($this->metrics['wait_time_total'], 2),
        ];
    }

    public function close(): void
    {
        $this->connections = [];
        $this->inUse = [];
    }

    private function createConnection(): PDO
    {
        $this->metrics['created_connections']++;
        return $this->factory->create();
    }

    private function isConnectionAlive(PDO $conn): bool
    {
        try {
            $conn->query('SELECT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function getPoolSize(): array
    {
        return [
            'min' => $this->minSize,
            'max' => $this->maxSize,
        ];
    }
}
