<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use PDOException;

class ConnectionFactory
{
    public function __construct(
        private string $host = 'mysql',
        private string $database = 'benchmark_db',
        private string $username = 'benchmark_user',
        private string $password = 'benchmark_pass',
        private int $port = 3306,
    ) {}

    public function create(): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $this->host,
            $this->port,
            $this->database
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ];

        try {
            return new PDO($dsn, $this->username, $this->password, $options);
        } catch (PDOException $e) {
            throw new PDOException(
                sprintf('Database connection failed: %s', $e->getMessage()),
                (int)$e->getCode(),
                $e
            );
        }
    }

    public function testConnection(): array
    {
        try {
            $pdo = $this->create();
            $stmt = $pdo->query('SELECT VERSION() as version, DATABASE() as db_name');
            $result = $stmt->fetch();
            
            return [
                'status' => 'connected',
                'version' => $result['version'] ?? 'unknown',
                'database' => $result['db_name'] ?? 'unknown',
            ];
        } catch (PDOException $e) {
            return [
                'status' => 'failed',
                'error' => $e->getMessage(),
            ];
        }
    }
}
