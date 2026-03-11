<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../vendor/autoload.php';

use App\Database\ConnectionFactory;

abstract class BaseSeeder
{
    protected PDO $pdo;
    protected int $batchSize = 1000;
    protected int $processedCount = 0;

    public function __construct()
    {
        $factory = new ConnectionFactory();
        $this->pdo = $factory->create();
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    }

    abstract public function run(): void;
    abstract public function getName(): string;

    protected function batchInsert(string $table, array $data, array $columns): void
    {
        if (empty($data)) {
            return;
        }

        $columnList = implode(', ', $columns);
        $placeholders = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        
        $chunks = array_chunk($data, $this->batchSize);
        
        foreach ($chunks as $chunk) {
            $values = [];
            $allPlaceholders = [];
            
            foreach ($chunk as $record) {
                $allPlaceholders[] = $placeholders;
                foreach ($columns as $column) {
                    $values[] = $record[$column] ?? null;
                }
            }
            
            $sql = sprintf(
                'INSERT INTO %s (%s) VALUES %s',
                $table,
                $columnList,
                implode(', ', $allPlaceholders)
            );
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($values);
            
            $this->processedCount += count($chunk);
            $this->showProgress(count($chunk));
        }
    }

    protected function showProgress(int $count): void
    {
        static $lastPrint = 0;
        
        if ($this->processedCount - $lastPrint >= 1000 || $count === 0) {
            echo sprintf("\r  Processed: %s records", number_format($this->processedCount));
            $lastPrint = $this->processedCount;
        }
    }

    protected function truncateTable(string $table): void
    {
        $this->pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        $this->pdo->exec("TRUNCATE TABLE {$table}");
        $this->pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    }

    protected function getTableCount(string $table): int
    {
        $stmt = $this->pdo->query("SELECT COUNT(*) as count FROM {$table}");
        $result = $stmt->fetch();
        return (int)($result['count'] ?? 0);
    }

    protected function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
    }

    protected function commit(): void
    {
        $this->pdo->commit();
    }

    protected function rollback(): void
    {
        $this->pdo->rollBack();
    }
}
