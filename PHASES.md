# PHP Benchmarking Framework - Detailed Implementation Phases

**Version**: 2.1.0
**Target**: Transform v1.0 (basic 3-runtime comparison) → v2.1 (production-ready benchmarking suite)
**Audience**: AI Agents & Developers
**Last Updated**: January 2026

---

## Implementation Status (March 2026)

| Phase                        | Status        | Notes                                                                                              |
| ---------------------------- | ------------- | -------------------------------------------------------------------------------------------------- |
| 1: Database Infrastructure   | **COMPLETE**  | MySQL, ConnectionPool, 17 DB endpoints, seeders                                                    |
| 2: Additional Runtimes       | **75% DONE**  | OpenSwoole + ReactPHP + FrankenPHP Worker. Laravel Octane dropped (replaced by FrankenPHP Worker). |
| 3: Framework Implementations | NOT STARTED   |                                                                                                    |
| 4: Real-Time Chat            | NOT STARTED   | Schema tables exist in MySQL                                                                       |
| 5: Benchmarking Tools        | NOT STARTED   | k6 planned next                                                                                    |
| 6: XDebug Profiling          | NOT STARTED   |                                                                                                    |
| 7: Reporting System          | **~80% DONE** | Python analysis suite, scoring, HTML reports, ./bench CLI                                          |
| 8: Documentation & Testing   | NOT STARTED   |                                                                                                    |

**Additional work beyond original plan:** ApiController (paginated lists, feeds, search), streaming + concurrent benchmark endpoints, 3 new YAML scenarios.

> **Note:** The "Current State Analysis" section below reflects the pre-implementation state from January 2026. See `CLAUDE.md` for current architecture.

---

## 📋 Table of Contents

- [Overview](#overview)
- [Current State Analysis](#current-state-analysis)
- [Phase 1: Database Infrastructure & Foundation](#phase-1-database-infrastructure--foundation)
- [Phase 2: Additional PHP Runtimes](#phase-2-additional-php-runtimes)
- [Phase 3: Framework Implementations](#phase-3-framework-implementations)
- [Phase 4: Real-Time Chat Application](#phase-4-real-time-chat-application)
- [Phase 5: Benchmarking Tools Integration](#phase-5-benchmarking-tools-integration)
- [Phase 6: XDebug Profiling](#phase-6-xdebug-profiling)
- [Phase 7: Reporting System](#phase-7-reporting-system)
- [Phase 8: Documentation & Testing](#phase-8-documentation--testing)
- [Appendices](#appendices)

---

## Overview

### Purpose

This document provides step-by-step implementation instructions to transform the current basic PHP benchmarking framework into a comprehensive production-ready suite as specified in `SPECIFICATION.md v2.1`.

### How to Use This Document (AI Agents)

1. **Read entire phase** before starting implementation
2. **Execute tasks sequentially** within each phase
3. **Validate after each task** using provided commands
4. **Do not skip validation steps** - they ensure correctness
5. **Reference SPECIFICATION.md** when line numbers are provided
6. **Use existing code patterns** from current codebase (see Current State Analysis)
7. **Follow code style guidelines** in `AGENTS.md`

### Key Principles

- ✅ **Strict types**: Always use `declare(strict_types=1);`
- ✅ **Type hints**: All parameters, return types, properties
- ✅ **PSR-4**: Namespace `App\` maps to `src/App/`
- ✅ **Error handling**: Always catch `\Throwable`
- ✅ **JSON responses**: Use `Response::json()` pattern
- ✅ **Modern PHP**: Use PHP 8.3+ features

---

## Current State Analysis

### Existing Structure

```
php-benchmarking/
├── src/App/
│   ├── Controller/BenchmarkController.php  # 5 endpoints: cpu, memory, io, mixed, json
│   ├── Http/
│   │   ├── Request.php                     # HTTP request abstraction
│   │   ├── Response.php                    # HTTP response abstraction
│   │   └── Router.php                      # Simple closure-based router
│   └── Kernel.php                          # Application bootstrap
├── public/
│   ├── index.frankenphp.php                # FrankenPHP entry point
│   ├── index.phpfpm.php                    # PHP-FPM entry point
│   ├── index.roadrunner.php                # RoadRunner worker
│   └── index_common.php                    # Shared bootstrap
├── config/
│   ├── routes.php                          # Route definitions
│   └── benchmarks.php                      # Endpoint specs
├── docker/
│   ├── Dockerfile.frankenphp
│   ├── Dockerfile.phpfpm-nginx
│   ├── Dockerfile.roadrunner
│   └── roadrunner/.rr.yaml
├── benchmarks/
│   ├── scenarios/                          # 5 YAML files (cpu, memory, io, mixed, json)
│   └── scripts/
│       ├── run_benchmarks.sh               # wrk orchestration
│       └── compare_results.sh              # Results comparison
└── docker-compose.yml                      # 3 services + wrk
```

### Existing Patterns to Follow

#### 1. Controller Pattern

```php
// From src/App/Controller/BenchmarkController.php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;

class BenchmarkController
{
    public function methodName(Request $request): Response
    {
        $param = (int)$request->getQueryParam('param', defaultValue);

        // Logic here

        return Response::json([
            'endpoint' => 'endpoint_name',
            'operation' => 'operation_type',
            'result' => $data,
        ]);
    }
}
```

#### 2. Route Registration Pattern

```php
// From config/routes.php
return function (Router $router): void {
    $controller = new BenchmarkController();

    $router->get('/health', [$controller, 'health']);
    $router->get('/cpu', [$controller, 'cpu']);
    // ...
};
```

#### 3. Docker Service Pattern

```yaml
# From docker-compose.yml
service-name:
  build:
    context: .
    dockerfile: docker/Dockerfile.service-name
  container_name: bench-service-name
  image: php-bench-service-name:latest
  ports:
    - "808X:80"
  networks:
    - bench_net
  restart: unless-stopped
  healthcheck:
    test: ["CMD", "curl", "-f", "http://localhost/health"]
    interval: 10s
    timeout: 3s
    retries: 3
    start_period: 5s
```

#### 4. YAML Scenario Pattern

```yaml
# From benchmarks/scenarios/cpu.yaml
name: "CPU Benchmark - Prime Calculation"
description: "Stress test CPU with prime number calculation"
category: "cpu-bound"

targets:
  frankenphp:
    url: "http://frankenphp/cpu"
    port: 80
  phpfpm:
    url: "http://phpfpm-nginx/cpu"
    port: 80
  roadrunner:
    url: "http://roadrunner:8080/cpu"
    port: 8080

wrk_config:
  threads: 4
  connections: 100
  duration: "30s"
  query_params:
    n: 20000
```

---

## Phase 1: Database Infrastructure & Foundation

**Duration**: 2-3 weeks  
**Priority**: CRITICAL  
**Dependencies**: None  
**SPEC Reference**: Section 1 (lines 60-925)

### Phase Overview

Implement complete database layer with MySQL, schema, seeding, connection pooling, and 15+ database benchmark endpoints covering simple/medium/complex queries, workload patterns, and N+1 problem detection.

### Prerequisites

- Docker & Docker Compose installed
- Current codebase cloned
- `make up` successfully runs existing services

---

### Task 1.1: MySQL Database Container Setup

**Objective**: Add MySQL 8.0 service to docker-compose.yml with proper configuration for benchmarking.

**SPEC Reference**: Lines 60-62 (Database Testing requirements)

#### Step 1.1.1: Update docker-compose.yml

**File**: `docker-compose.yml`

**Action**: Add MySQL service after existing services, before networks section:

```yaml
# MySQL Database Service
mysql:
  image: mysql:8.0
  container_name: bench-mysql
  environment:
    MYSQL_ROOT_PASSWORD: benchmark_root_pass
    MYSQL_DATABASE: benchmark_db
    MYSQL_USER: benchmark_user
    MYSQL_PASSWORD: benchmark_pass
  ports:
    - "3306:3306"
  networks:
    - bench_net
  volumes:
    - mysql_data:/var/lib/mysql
    - ./docker/mysql/init.sql:/docker-entrypoint-initdb.d/01-schema.sql
    - ./docker/mysql/my.cnf:/etc/mysql/conf.d/my.cnf
  restart: unless-stopped
  healthcheck:
    test:
      [
        "CMD",
        "mysqladmin",
        "ping",
        "-h",
        "localhost",
        "-u",
        "root",
        "-pbenchmark_root_pass",
      ]
    interval: 10s
    timeout: 5s
    retries: 5
    start_period: 30s
  command:
    - --default-authentication-plugin=mysql_native_password
    - --max-connections=500
    - --innodb-buffer-pool-size=512M
```

**Action**: Add volume definition at end of file (after networks section):

```yaml
volumes:
  mysql_data:
    driver: local
    name: php_bench_mysql_data
```

**Validation**:

```bash
docker compose config  # Validate YAML syntax
grep -A 20 "mysql:" docker-compose.yml  # Verify service added
```

#### Step 1.1.2: Create MySQL Configuration Directory

**Commands**:

```bash
mkdir -p docker/mysql
```

**Validation**:

```bash
ls -la docker/mysql  # Should exist
```

#### Step 1.1.3: Create MySQL Configuration File

**File**: `docker/mysql/my.cnf`

**Content**:

```ini
# MySQL Configuration for Benchmarking
# Optimized for performance testing

[mysqld]
# Connection settings
max_connections = 500
max_allowed_packet = 64M
wait_timeout = 300
interactive_timeout = 300

# InnoDB settings
innodb_buffer_pool_size = 512M
innodb_log_file_size = 128M
innodb_log_buffer_size = 16M
innodb_flush_method = O_DIRECT
innodb_flush_log_at_trx_commit = 2

# Query cache (disabled in MySQL 8.0, but keep for reference)
# query_cache_type = 0
# query_cache_size = 0

# Performance schema
performance_schema = ON

# Logging
slow_query_log = 1
slow_query_log_file = /var/log/mysql/slow-query.log
long_query_time = 1
log_queries_not_using_indexes = 1

# Character set
character_set_server = utf8mb4
collation_server = utf8mb4_unicode_ci

# Binary logging (disabled for benchmarking)
skip_log_bin

# Temp table settings
tmp_table_size = 64M
max_heap_table_size = 64M

# Thread settings
thread_cache_size = 100
table_open_cache = 4096
```

**Validation**:

```bash
cat docker/mysql/my.cnf | head -10  # Verify file created
```

#### Step 1.1.4: Create Database Schema

**File**: `docker/mysql/init.sql`

**SPEC Reference**: Lines 1667-1717 (Database Schema)

**Content**:

```sql
-- PHP Benchmarking Framework - Database Schema
-- Version: 2.1.0
-- MySQL 8.0+

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- CORE TABLES (for standard benchmarks)
-- ============================================================================

-- Users table (100,000+ records for benchmarking)
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    country VARCHAR(2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    INDEX idx_email (email),
    INDEX idx_country (country),
    INDEX idx_created_at (created_at),
    INDEX idx_last_login (last_login)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Categories table (hierarchical structure for recursive CTE tests)
CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    parent_id INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_parent_id (parent_id),
    INDEX idx_name (name),
    FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Posts table (500,000+ records)
CREATE TABLE IF NOT EXISTS posts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    view_count INT UNSIGNED DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_category_id (category_id),
    INDEX idx_created_at (created_at),
    INDEX idx_view_count (view_count),
    FULLTEXT idx_title_body (title, body),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Comments table (1,000,000+ records)
CREATE TABLE IF NOT EXISTS comments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_post_id (post_id),
    INDEX idx_user_id (user_id),
    INDEX idx_created_at (created_at),
    INDEX idx_post_created (post_id, created_at),
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tags table (1,000 records)
CREATE TABLE IF NOT EXISTS tags (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Post-Tag pivot table (many-to-many)
CREATE TABLE IF NOT EXISTS post_tags (
    post_id INT UNSIGNED NOT NULL,
    tag_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (post_id, tag_id),
    INDEX idx_tag_id (tag_id),
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
    FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Followers table (social graph for complex queries)
CREATE TABLE IF NOT EXISTS followers (
    follower_id INT UNSIGNED NOT NULL,
    following_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (follower_id, following_id),
    INDEX idx_following_id (following_id),
    FOREIGN KEY (follower_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (following_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Likes table
CREATE TABLE IF NOT EXISTS likes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_post_user (post_id, user_id),
    INDEX idx_post_id (post_id),
    INDEX idx_user_id (user_id),
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- ANALYTICS/LOGGING TABLES (for write-heavy workloads)
-- ============================================================================

-- Events table (for write-heavy workload tests)
CREATE TABLE IF NOT EXISTS events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    event_type VARCHAR(50) NOT NULL,
    data JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_event_type (event_type),
    INDEX idx_created_at (created_at),
    INDEX idx_type_date (event_type, created_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Notifications table
CREATE TABLE IF NOT EXISTS notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    type VARCHAR(50) NOT NULL,
    message TEXT NOT NULL,
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_user_unread (user_id, is_read),
    INDEX idx_created_at (created_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- CHAT TABLES (for real-time benchmarks - Phase 4)
-- ============================================================================

-- Chat users
CREATE TABLE IF NOT EXISTS chat_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    display_name VARCHAR(100) NULL,
    avatar_url VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_seen TIMESTAMP NULL,
    INDEX idx_username (username),
    INDEX idx_last_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chat channels
CREATE TABLE IF NOT EXISTS chat_channels (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) UNIQUE NOT NULL,
    type ENUM('public', 'private') DEFAULT 'public',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_type (type),
    INDEX idx_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chat messages
CREATE TABLE IF NOT EXISTS chat_messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    channel_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_channel_time (channel_id, created_at),
    INDEX idx_user (user_id),
    FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES chat_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chat presence tracking
CREATE TABLE IF NOT EXISTS chat_presence (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    channel_id INT UNSIGNED NOT NULL,
    status ENUM('online', 'away', 'offline') DEFAULT 'online',
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_channel (user_id, channel_id),
    INDEX idx_user_id (user_id),
    INDEX idx_channel_id (channel_id),
    INDEX idx_status (status),
    FOREIGN KEY (user_id) REFERENCES chat_users(id) ON DELETE CASCADE,
    FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chat typing indicators
CREATE TABLE IF NOT EXISTS chat_typing_indicators (
    user_id INT UNSIGNED NOT NULL,
    channel_id INT UNSIGNED NOT NULL,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, channel_id),
    FOREIGN KEY (user_id) REFERENCES chat_users(id) ON DELETE CASCADE,
    FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- INITIAL DATA (minimal seeding, bulk seeding done via PHP script)
-- ============================================================================

-- Insert sample categories (hierarchical structure)
INSERT INTO categories (id, name, parent_id) VALUES
(1, 'Technology', NULL),
(2, 'Programming', 1),
(3, 'PHP', 2),
(4, 'JavaScript', 2),
(5, 'Databases', 1),
(6, 'MySQL', 5),
(7, 'PostgreSQL', 5),
(8, 'Lifestyle', NULL),
(9, 'Travel', 8),
(10, 'Food', 8);

-- Insert sample tags
INSERT INTO tags (name) VALUES
('php'), ('performance'), ('database'), ('benchmark'),
('mysql'), ('optimization'), ('testing'), ('framework'),
('laravel'), ('symfony'), ('api'), ('rest'), ('graphql'),
('websocket'), ('async'), ('swoole'), ('roadrunner'), ('frankenphp');

-- Insert sample chat channels
INSERT INTO chat_channels (name, type) VALUES
('general', 'public'),
('random', 'public'),
('tech-talk', 'public'),
('announcements', 'public'),
('off-topic', 'public');

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- UTILITY VIEWS (for convenient querying)
-- ============================================================================

-- View: User post counts
CREATE OR REPLACE VIEW user_post_counts AS
SELECT
    u.id,
    u.name,
    u.email,
    COUNT(p.id) as post_count,
    MAX(p.created_at) as last_post_at
FROM users u
LEFT JOIN posts p ON u.id = p.user_id
GROUP BY u.id, u.name, u.email;

-- View: Post with author and category
CREATE OR REPLACE VIEW posts_with_details AS
SELECT
    p.id,
    p.title,
    p.body,
    p.view_count,
    p.created_at,
    u.name as author_name,
    u.email as author_email,
    c.name as category_name
FROM posts p
INNER JOIN users u ON p.user_id = u.id
LEFT JOIN categories c ON p.category_id = c.id;

-- ============================================================================
-- STORED PROCEDURES (for complex benchmarks)
-- ============================================================================

DELIMITER //

-- Procedure: Get user with posts (for N+1 testing)
CREATE PROCEDURE IF NOT EXISTS sp_get_user_with_posts(IN p_user_id INT)
BEGIN
    -- User data
    SELECT * FROM users WHERE id = p_user_id;

    -- User's posts
    SELECT * FROM posts WHERE user_id = p_user_id ORDER BY created_at DESC LIMIT 10;
END //

-- Procedure: Get post with all related data
CREATE PROCEDURE IF NOT EXISTS sp_get_post_full(IN p_post_id INT)
BEGIN
    -- Post data
    SELECT p.*, u.name as author_name, c.name as category_name
    FROM posts p
    INNER JOIN users u ON p.user_id = u.id
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.id = p_post_id;

    -- Comments
    SELECT c.*, u.name as author_name
    FROM comments c
    INNER JOIN users u ON c.user_id = u.id
    WHERE c.post_id = p_post_id
    ORDER BY c.created_at DESC
    LIMIT 50;

    -- Tags
    SELECT t.*
    FROM tags t
    INNER JOIN post_tags pt ON t.id = pt.tag_id
    WHERE pt.post_id = p_post_id;
END //

DELIMITER ;

-- ============================================================================
-- COMPLETION MESSAGE
-- ============================================================================

SELECT 'Database schema initialized successfully!' as status,
       COUNT(*) as table_count
FROM information_schema.tables
WHERE table_schema = DATABASE();
```

**Validation**:

```bash
wc -l docker/mysql/init.sql  # Should be 300+ lines
grep "CREATE TABLE" docker/mysql/init.sql | wc -l  # Should show 14 tables
```

#### Step 1.1.5: Start MySQL Container

**Commands**:

```bash
docker compose up -d mysql
docker compose logs -f mysql  # Watch startup logs (wait for "ready for connections")
```

**Wait for**: Log message containing "ready for connections"

**Validation**:

```bash
docker compose ps mysql  # Status should be "healthy"
docker compose exec mysql mysql -ubenchmark_user -pbenchmark_pass -e "SHOW DATABASES;"
docker compose exec mysql mysql -ubenchmark_user -pbenchmark_pass benchmark_db -e "SHOW TABLES;"
```

**Expected Output**: Should show 14 tables (users, posts, comments, categories, tags, post_tags, followers, likes, events, notifications, chat_users, chat_channels, chat_messages, chat_presence, chat_typing_indicators)

#### Step 1.1.6: Update .gitignore

**File**: `.gitignore`

**Action**: Add MySQL data directory to .gitignore (if not already present):

```
# MySQL data
docker/mysql/data/
```

**Validation**:

```bash
grep -q "mysql" .gitignore && echo "MySQL ignored" || echo "Add to .gitignore"
```

---

### Task 1.2: Database Connection Pool Implementation

**Objective**: Create reusable connection pool abstraction for efficient database access across all benchmarks.

**SPEC Reference**: Lines 816-923 (Connection Pool Implementation)

#### Step 1.2.1: Create Database Directory Structure

**Commands**:

```bash
mkdir -p src/App/Database
```

**Validation**:

```bash
ls -la src/App/Database  # Should exist
```

#### Step 1.2.2: Create PDO Connection Factory

**File**: `src/App/Database/ConnectionFactory.php`

**Purpose**: Centralized PDO connection creation with consistent configuration.

**Content**:

```php
<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use PDOException;

/**
 * Factory for creating PDO database connections
 * Centralizes connection configuration for consistency
 */
class ConnectionFactory
{
    public function __construct(
        private string $host = 'mysql',
        private string $database = 'benchmark_db',
        private string $username = 'benchmark_user',
        private string $password = 'benchmark_pass',
        private int $port = 3306,
    ) {}

    /**
     * Create a new PDO connection
     *
     * @throws PDOException if connection fails
     */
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
            $pdo = new PDO($dsn, $this->username, $this->password, $options);
            return $pdo;
        } catch (PDOException $e) {
            throw new PDOException(
                sprintf('Database connection failed: %s', $e->getMessage()),
                (int)$e->getCode(),
                $e
            );
        }
    }

    /**
     * Test connection and return status
     */
    public function testConnection(): array
    {
        try {
            $pdo = $this->create();
            $stmt = $pdo->query('SELECT VERSION() as version, DATABASE() as database');
            $result = $stmt->fetch();

            return [
                'status' => 'connected',
                'version' => $result['version'] ?? 'unknown',
                'database' => $result['database'] ?? 'unknown',
            ];
        } catch (PDOException $e) {
            return [
                'status' => 'failed',
                'error' => $e->getMessage(),
            ];
        }
    }
}
```

**Validation**:

```bash
php -l src/App/Database/ConnectionFactory.php  # Syntax check
grep -q "class ConnectionFactory" src/App/Database/ConnectionFactory.php && echo "✓ Created"
```

#### Step 1.2.3: Create Connection Pool Class

**File**: `src/App/Database/ConnectionPool.php`

**Purpose**: Manage pool of reusable database connections with configurable sizes and metrics tracking.

**SPEC Reference**: Lines 818-923

**Content**:

```php
<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

/**
 * Connection pool for efficient database access
 *
 * Features:
 * - Configurable min/max pool size
 * - Connection reuse
 * - Wait timeout with retry
 * - Metrics tracking (acquisitions, releases, wait times, exhaustions)
 * - Automatic connection validation
 *
 * SPEC Reference: Lines 818-923
 */
class ConnectionPool
{
    /** @var array<PDO> Available connections */
    private array $connections = [];

    /** @var array<int, PDO> In-use connections (key = object ID) */
    private array $inUse = [];

    /** @var array<string, int|float> Performance metrics */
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
        private int $waitTimeout = 5000, // milliseconds
    ) {
        if ($minSize < 1) {
            throw new RuntimeException('minSize must be at least 1');
        }

        if ($maxSize < $minSize) {
            throw new RuntimeException('maxSize must be >= minSize');
        }

        // Pre-create minimum connections
        for ($i = 0; $i < $this->minSize; $i++) {
            $this->connections[] = $this->createConnection();
        }
    }

    /**
     * Acquire a connection from the pool
     *
     * @throws RuntimeException if pool is exhausted after timeout
     */
    public function acquire(): PDO
    {
        $startTime = microtime(true);
        $this->metrics['acquisitions']++;

        // Return idle connection if available
        if (!empty($this->connections)) {
            $conn = array_pop($this->connections);

            // Validate connection is still alive
            if (!$this->isConnectionAlive($conn)) {
                // Connection died, create new one
                $conn = $this->createConnection();
            }

            $this->inUse[spl_object_id($conn)] = $conn;
            return $conn;
        }

        // Create new if under max size
        if (count($this->inUse) < $this->maxSize) {
            $conn = $this->createConnection();
            $this->inUse[spl_object_id($conn)] = $conn;
            return $conn;
        }

        // Wait for available connection
        $endTime = microtime(true) + ($this->waitTimeout / 1000);

        while (microtime(true) < $endTime) {
            usleep(10000); // 10ms sleep

            if (!empty($this->connections)) {
                $waitTime = (microtime(true) - $startTime) * 1000; // milliseconds
                $this->metrics['wait_time_total'] += $waitTime;

                $conn = array_pop($this->connections);

                // Validate connection
                if (!$this->isConnectionAlive($conn)) {
                    $conn = $this->createConnection();
                }

                $this->inUse[spl_object_id($conn)] = $conn;
                return $conn;
            }
        }

        // Pool exhausted
        $this->metrics['exhaustions']++;
        $this->metrics['failed_acquisitions']++;

        throw new RuntimeException(sprintf(
            'Connection pool exhausted (max_size=%d, in_use=%d, wait_timeout=%dms)',
            $this->maxSize,
            count($this->inUse),
            $this->waitTimeout
        ));
    }

    /**
     * Release a connection back to the pool
     */
    public function release(PDO $conn): void
    {
        $id = spl_object_id($conn);

        if (isset($this->inUse[$id])) {
            unset($this->inUse[$id]);

            // Only keep up to maxSize connections
            if (count($this->connections) + count($this->inUse) < $this->maxSize) {
                $this->connections[] = $conn;
                $this->metrics['releases']++;
            }
            // If over limit, let connection be garbage collected
        }
    }

    /**
     * Execute a callback with an acquired connection, auto-release after
     *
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
     * Get pool metrics
     */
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

    /**
     * Close all connections and clear pool
     */
    public function close(): void
    {
        $this->connections = [];
        $this->inUse = [];
    }

    /**
     * Create a new PDO connection
     */
    private function createConnection(): PDO
    {
        $this->metrics['created_connections']++;
        return $this->factory->create();
    }

    /**
     * Check if connection is still alive
     */
    private function isConnectionAlive(PDO $conn): bool
    {
        try {
            $conn->query('SELECT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Get current pool size configuration
     */
    public function getPoolSize(): array
    {
        return [
            'min' => $this->minSize,
            'max' => $this->maxSize,
        ];
    }
}
```

**Validation**:

```bash
php -l src/App/Database/ConnectionPool.php  # Syntax check
grep -c "public function" src/App/Database/ConnectionPool.php  # Should be 8+ methods
```

---

### Task 1.3: Data Seeding System

**Objective**: Create PHP scripts to populate database with realistic benchmark data (100K users, 500K posts, etc.).

**SPEC Reference**: Section 8 (Data Seeding Strategy)

#### Step 1.3.1: Create Seeding Directory

**Commands**:

```bash
mkdir -p benchmarks/scripts/seeding
```

**Validation**:

```bash
ls -la benchmarks/scripts/seeding  # Should exist
```

#### Step 1.3.2: Add Faker Library

**File**: `composer.json`

**Action**: Add faker dependency to `require-dev` section:

```bash
# Update composer.json to add faker
docker compose exec frankenphp composer require --dev fakerphp/faker:^1.23
```

**Validation**:

```bash
grep -q "fakerphp/faker" composer.json && echo "✓ Faker added"
```

#### Step 1.3.3: Create Base Seeder Class

**File**: `benchmarks/scripts/seeding/BaseSeeder.php`

**Content**:

```php
<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../vendor/autoload.php';

use App\Database\ConnectionFactory;
use PDO;

/**
 * Base class for database seeders
 * Provides common functionality for batch inserts and progress tracking
 */
abstract class BaseSeeder
{
    protected PDO $pdo;
    protected int $batchSize = 1000;
    protected int $processedCount = 0;

    public function __construct()
    {
        $factory = new ConnectionFactory();
        $this->pdo = $factory->create();
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * Run the seeder
     */
    abstract public function run(): void;

    /**
     * Get seeder name for display
     */
    abstract public function getName(): string;

    /**
     * Batch insert data
     *
     * @param string $table Table name
     * @param array<array<string, mixed>> $data Array of records
     * @param array<string> $columns Column names
     */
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

    /**
     * Show progress indicator
     */
    protected function showProgress(int $count): void
    {
        static $lastPrint = 0;

        if ($this->processedCount - $lastPrint >= 1000 || $count === 0) {
            echo sprintf("\r  Processed: %s records", number_format($this->processedCount));
            $lastPrint = $this->processedCount;
        }
    }

    /**
     * Clear table data
     */
    protected function truncateTable(string $table): void
    {
        $this->pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        $this->pdo->exec("TRUNCATE TABLE {$table}");
        $this->pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    }

    /**
     * Get table row count
     */
    protected function getTableCount(string $table): int
    {
        $stmt = $this->pdo->query("SELECT COUNT(*) as count FROM {$table}");
        $result = $stmt->fetch();
        return (int)($result['count'] ?? 0);
    }

    /**
     * Start transaction
     */
    protected function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
    }

    /**
     * Commit transaction
     */
    protected function commit(): void
    {
        $this->pdo->commit();
    }

    /**
     * Rollback transaction
     */
    protected function rollback(): void
    {
        $this->pdo->rollBack();
    }
}
```

**Validation**:

```bash
php -l benchmarks/scripts/seeding/BaseSeeder.php  # Syntax check
```

#### Step 1.3.4: Create Users Seeder

**File**: `benchmarks/scripts/seeding/UsersSeeder.php`

**Target**: 100,000 users with realistic data

**Content**:

```php
<?php

declare(strict_types=1);

require_once __DIR__ . '/BaseSeeder.php';

use Faker\Factory as FakerFactory;

/**
 * Seed users table with 100,000 records
 * SPEC: 100K users for benchmarking
 */
class UsersSeeder extends BaseSeeder
{
    private int $targetCount = 100000;

    public function getName(): string
    {
        return 'Users Seeder';
    }

    public function run(): void
    {
        echo "Starting {$this->getName()}...\n";
        echo "Target: " . number_format($this->targetCount) . " users\n";

        $currentCount = $this->getTableCount('users');

        if ($currentCount >= $this->targetCount) {
            echo "✓ Already seeded ({$currentCount} records)\n";
            return;
        }

        echo "Current: {$currentCount}, Need: " . ($this->targetCount - $currentCount) . "\n";

        $faker = FakerFactory::create();
        $faker->seed(12345); // Fixed seed for reproducibility

        $countries = ['US', 'GB', 'DE', 'FR', 'ES', 'IT', 'JP', 'CN', 'BR', 'IN'];

        $this->processedCount = $currentCount;
        $remaining = $this->targetCount - $currentCount;

        while ($remaining > 0) {
            $batchSize = min($this->batchSize, $remaining);
            $users = [];

            for ($i = 0; $i < $batchSize; $i++) {
                $users[] = [
                    'name' => $faker->name(),
                    'email' => $faker->unique()->email(),
                    'country' => $countries[array_rand($countries)],
                    'last_login' => $faker->optional(0.7)->dateTimeBetween('-30 days', 'now')?->format('Y-m-d H:i:s'),
                ];
            }

            $this->batchInsert('users', $users, ['name', 'email', 'country', 'last_login']);

            $remaining -= $batchSize;
        }

        echo "\n✓ Completed: " . number_format($this->getTableCount('users')) . " users\n\n";
    }
}
```

**Validation**:

```bash
php -l benchmarks/scripts/seeding/UsersSeeder.php  # Syntax check
```

#### Step 1.3.5: Create Posts Seeder

**File**: `benchmarks/scripts/seeding/PostsSeeder.php`

**Target**: 500,000 posts

**Content**:

```php
<?php

declare(strict_types=1);

require_once __DIR__ . '/BaseSeeder.php';

use Faker\Factory as FakerFactory;

/**
 * Seed posts table with 500,000 records
 * SPEC: 500K posts for benchmarking
 */
class PostsSeeder extends BaseSeeder
{
    private int $targetCount = 500000;

    public function getName(): string
    {
        return 'Posts Seeder';
    }

    public function run(): void
    {
        echo "Starting {$this->getName()}...\n";
        echo "Target: " . number_format($this->targetCount) . " posts\n";

        // Get user IDs for foreign keys
        $stmt = $this->pdo->query('SELECT MIN(id) as min_id, MAX(id) as max_id FROM users');
        $userRange = $stmt->fetch();
        $minUserId = (int)$userRange['min_id'];
        $maxUserId = (int)$userRange['max_id'];

        // Get category IDs
        $stmt = $this->pdo->query('SELECT id FROM categories');
        $categoryIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (empty($categoryIds)) {
            echo "✗ No categories found. Please run schema initialization first.\n";
            return;
        }

        $currentCount = $this->getTableCount('posts');

        if ($currentCount >= $this->targetCount) {
            echo "✓ Already seeded ({$currentCount} records)\n";
            return;
        }

        echo "Current: {$currentCount}, Need: " . ($this->targetCount - $currentCount) . "\n";

        $faker = FakerFactory::create();
        $faker->seed(23456);

        $this->processedCount = $currentCount;
        $remaining = $this->targetCount - $currentCount;

        while ($remaining > 0) {
            $batchSize = min($this->batchSize, $remaining);
            $posts = [];

            for ($i = 0; $i < $batchSize; $i++) {
                $posts[] = [
                    'user_id' => rand($minUserId, $maxUserId),
                    'category_id' => $faker->optional(0.8)->randomElement($categoryIds),
                    'title' => $faker->sentence(6),
                    'body' => $faker->paragraphs(rand(3, 8), true),
                    'view_count' => rand(0, 10000),
                ];
            }

            $this->batchInsert('posts', $posts, ['user_id', 'category_id', 'title', 'body', 'view_count']);

            $remaining -= $batchSize;
        }

        echo "\n✓ Completed: " . number_format($this->getTableCount('posts')) . " posts\n\n";
    }
}
```

**Validation**:

```bash
php -l benchmarks/scripts/seeding/PostsSeeder.php  # Syntax check
```

#### Step 1.3.6: Create Comments Seeder

**File**: `benchmarks/scripts/seeding/CommentsSeeder.php`

**Target**: 1,000,000 comments

**Content**:

```php
<?php

declare(strict_types=1);

require_once __DIR__ . '/BaseSeeder.php';

use Faker\Factory as FakerFactory;

/**
 * Seed comments table with 1,000,000 records
 * SPEC: 1M comments for benchmarking
 */
class CommentsSeeder extends BaseSeeder
{
    private int $targetCount = 1000000;

    public function getName(): string
    {
        return 'Comments Seeder';
    }

    public function run(): void
    {
        echo "Starting {$this->getName()}...\n";
        echo "Target: " . number_format($this->targetCount) . " comments\n";

        // Get user IDs
        $stmt = $this->pdo->query('SELECT MIN(id) as min_id, MAX(id) as max_id FROM users');
        $userRange = $stmt->fetch();
        $minUserId = (int)$userRange['min_id'];
        $maxUserId = (int)$userRange['max_id'];

        // Get post IDs
        $stmt = $this->pdo->query('SELECT MIN(id) as min_id, MAX(id) as max_id FROM posts');
        $postRange = $stmt->fetch();
        $minPostId = (int)$postRange['min_id'];
        $maxPostId = (int)$postRange['max_id'];

        $currentCount = $this->getTableCount('comments');

        if ($currentCount >= $this->targetCount) {
            echo "✓ Already seeded ({$currentCount} records)\n";
            return;
        }

        echo "Current: {$currentCount}, Need: " . ($this->targetCount - $currentCount) . "\n";

        $faker = FakerFactory::create();
        $faker->seed(34567);

        $this->processedCount = $currentCount;
        $remaining = $this->targetCount - $currentCount;

        while ($remaining > 0) {
            $batchSize = min($this->batchSize, $remaining);
            $comments = [];

            for ($i = 0; $i < $batchSize; $i++) {
                $comments[] = [
                    'post_id' => rand($minPostId, $maxPostId),
                    'user_id' => rand($minUserId, $maxUserId),
                    'body' => $faker->paragraph(rand(1, 3)),
                ];
            }

            $this->batchInsert('comments', $comments, ['post_id', 'user_id', 'body']);

            $remaining -= $batchSize;
        }

        echo "\n✓ Completed: " . number_format($this->getTableCount('comments')) . " comments\n\n";
    }
}
```

**Validation**:

```bash
php -l benchmarks/scripts/seeding/CommentsSeeder.php  # Syntax check
```

#### Step 1.3.7: Create Followers Seeder

**File**: `benchmarks/scripts/seeding/FollowersSeeder.php`

**Target**: 100,000 follower relationships

**Content**:

```php
<?php

declare(strict_types=1);

require_once __DIR__ . '/BaseSeeder.php';

/**
 * Seed followers table with social graph relationships
 * SPEC: For complex query benchmarks
 */
class FollowersSeeder extends BaseSeeder
{
    private int $targetCount = 100000;

    public function getName(): string
    {
        return 'Followers Seeder';
    }

    public function run(): void
    {
        echo "Starting {$this->getName()}...\n";
        echo "Target: " . number_format($this->targetCount) . " relationships\n";

        // Get user IDs
        $stmt = $this->pdo->query('SELECT MIN(id) as min_id, MAX(id) as max_id FROM users');
        $userRange = $stmt->fetch();
        $minUserId = (int)$userRange['min_id'];
        $maxUserId = (int)$userRange['max_id'];

        $currentCount = $this->getTableCount('followers');

        if ($currentCount >= $this->targetCount) {
            echo "✓ Already seeded ({$currentCount} records)\n";
            return;
        }

        echo "Current: {$currentCount}, Need: " . ($this->targetCount - $currentCount) . "\n";

        $this->processedCount = $currentCount;
        $remaining = $this->targetCount - $currentCount;

        // Track used pairs to avoid duplicates
        $usedPairs = [];

        while ($remaining > 0) {
            $batchSize = min($this->batchSize, $remaining);
            $followers = [];

            for ($i = 0; $i < $batchSize; $i++) {
                // Generate unique follower relationship
                $attempts = 0;
                do {
                    $followerId = rand($minUserId, $maxUserId);
                    $followingId = rand($minUserId, $maxUserId);
                    $pair = "{$followerId}-{$followingId}";
                    $attempts++;
                } while (
                    ($followerId === $followingId || isset($usedPairs[$pair])) &&
                    $attempts < 10
                );

                if ($followerId !== $followingId && !isset($usedPairs[$pair])) {
                    $followers[] = [
                        'follower_id' => $followerId,
                        'following_id' => $followingId,
                    ];
                    $usedPairs[$pair] = true;
                }
            }

            if (!empty($followers)) {
                try {
                    $this->batchInsert('followers', $followers, ['follower_id', 'following_id']);
                } catch (\PDOException $e) {
                    // Duplicate key, skip
                    continue;
                }
            }

            $remaining -= count($followers);

            // Clear memory periodically
            if (count($usedPairs) > 10000) {
                $usedPairs = [];
            }
        }

        echo "\n✓ Completed: " . number_format($this->getTableCount('followers')) . " relationships\n\n";
    }
}
```

**Validation**:

```bash
php -l benchmarks/scripts/seeding/FollowersSeeder.php  # Syntax check
```

#### Step 1.3.8: Create Master Seeder Script

**File**: `benchmarks/scripts/seed_database.php`

**Purpose**: Orchestrate all seeders in correct order

**Content**:

```php
#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__ . '/seeding/BaseSeeder.php';
require_once __DIR__ . '/seeding/UsersSeeder.php';
require_once __DIR__ . '/seeding/PostsSeeder.php';
require_once __DIR__ . '/seeding/CommentsSeeder.php';
require_once __DIR__ . '/seeding/FollowersSeeder.php';

/**
 * Master database seeder
 * Runs all seeders in correct dependency order
 *
 * Usage: php benchmarks/scripts/seed_database.php
 */

echo "========================================\n";
echo " PHP Benchmarking Framework\n";
echo " Database Seeder v2.1\n";
echo "========================================\n\n";

$startTime = microtime(true);

// List of seeders in dependency order
$seeders = [
    new UsersSeeder(),       // Must run first (foreign key dependency)
    new PostsSeeder(),       // Depends on users and categories
    new CommentsSeeder(),    // Depends on posts and users
    new FollowersSeeder(),   // Depends on users
];

$totalSeeders = count($seeders);
$completed = 0;

foreach ($seeders as $seeder) {
    try {
        $seeder->run();
        $completed++;
    } catch (\Throwable $e) {
        echo "✗ Error in {$seeder->getName()}: {$e->getMessage()}\n";
        echo "  File: {$e->getFile()}:{$e->getLine()}\n\n";
        exit(1);
    }
}

$duration = round(microtime(true) - $startTime, 2);

echo "========================================\n";
echo " Seeding Complete!\n";
echo "========================================\n";
echo " Completed: {$completed}/{$totalSeeders} seeders\n";
echo " Duration: {$duration}s\n";
echo "========================================\n\n";

// Show final statistics
echo "Database Statistics:\n";

$factory = new \App\Database\ConnectionFactory();
$pdo = $factory->create();

$tables = ['users', 'posts', 'comments', 'followers', 'categories', 'tags'];

foreach ($tables as $table) {
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM {$table}");
    $result = $stmt->fetch();
    $count = number_format($result['count']);
    echo "  {$table}: {$count}\n";
}

echo "\n";
```

**Make executable**:

```bash
chmod +x benchmarks/scripts/seed_database.php
```

**Validation**:

```bash
php -l benchmarks/scripts/seed_database.php  # Syntax check
ls -lh benchmarks/scripts/seed_database.php  # Should be executable
```

#### Step 1.3.9: Add Makefile Target for Seeding

**File**: `Makefile`

**Action**: Add new target after existing targets:

```makefile
# Database seeding
.PHONY: db-seed
db-seed:  ## Seed database with benchmark data (100K users, 500K posts, etc.)
	@echo "Seeding database (this may take 5-10 minutes)..."
	docker compose exec frankenphp php benchmarks/scripts/seed_database.php

.PHONY: db-stats
db-stats:  ## Show database table statistics
	@docker compose exec mysql mysql -ubenchmark_user -pbenchmark_pass benchmark_db -e "\
		SELECT table_name, table_rows, ROUND((data_length + index_length) / 1024 / 1024, 2) AS size_mb \
		FROM information_schema.tables \
		WHERE table_schema = 'benchmark_db' \
		ORDER BY table_rows DESC;"
```

**Validation**:

```bash
make help | grep db-seed  # Should show new target
```

#### Step 1.3.10: Run Database Seeding

**Commands**:

```bash
# Ensure services are running
docker compose up -d

# Run seeding (will take 5-10 minutes)
make db-seed
```

**Expected Output**:

```
Starting Users Seeder...
Target: 100,000 users
...
✓ Completed: 100,000 users

Starting Posts Seeder...
Target: 500,000 posts
...
✓ Completed: 500,000 posts

...

Seeding Complete!
Duration: 420.5s
```

**Validation**:

```bash
make db-stats  # Should show populated tables
docker compose exec mysql mysql -ubenchmark_user -pbenchmark_pass benchmark_db -e "SELECT COUNT(*) FROM users;"
# Expected: 100000
docker compose exec mysql mysql -ubenchmark_user -pbenchmark_pass benchmark_db -e "SELECT COUNT(*) FROM posts;"
# Expected: 500000
```

---

### Task 1.4: Simple Database Query Endpoints

**Objective**: Create `DatabaseController` with 6 endpoints for simple single-table queries (SELECT, UPDATE, INSERT, batch operations).

**SPEC Reference**: Lines 64-119 (Simple Queries Section)

#### Step 1.4.1: Create DatabaseController

**File**: `src/App/Controller/DatabaseController.php`

**Purpose**: Controller for all database benchmark endpoints using ConnectionPool

**Content**:

```php
<?php

declare(strict_types=1);

namespace App\Controller;

use App\Database\ConnectionFactory;
use App\Database\ConnectionPool;
use App\Http\Request;
use App\Http\Response;
use PDO;

/**
 * Database benchmark endpoints
 *
 * Provides endpoints for testing database performance across query complexity levels:
 * - Simple queries (single table)
 * - Medium queries (2-3 joins)
 * - Complex queries (5+ joins, CTEs)
 * - Workload patterns (read-heavy, write-heavy)
 *
 * SPEC Reference: Section 1 Database Testing (lines 60-925)
 */
class DatabaseController
{
    private ConnectionPool $pool;

    public function __construct(?ConnectionPool $pool = null)
    {
        if ($pool === null) {
            $factory = new ConnectionFactory();
            $pool = new ConnectionPool($factory, maxSize: 20, minSize: 5);
        }

        $this->pool = $pool;
    }

    /**
     * GET /database/user/{id}
     * Simple SELECT by primary key
     * SPEC: Lines 70-72
     */
    public function getUserById(Request $request): Response
    {
        $id = (int)$request->getQueryParam('id', 1);

        $startTime = microtime(true);

        try {
            $user = $this->pool->execute(function (PDO $pdo) use ($id) {
                $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
                $stmt->execute([$id]);
                return $stmt->fetch();
            });

            $duration = (microtime(true) - $startTime) * 1000; // milliseconds

            if ($user === false) {
                return Response::json([
                    'endpoint' => 'database/user',
                    'operation' => 'select_by_id',
                    'found' => false,
                    'query_time_ms' => round($duration, 3),
                ], 404);
            }

            return Response::json([
                'endpoint' => 'database/user',
                'operation' => 'select_by_id',
                'query_time_ms' => round($duration, 3),
                'user' => $user,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('select_by_id', $e);
        }
    }

    /**
     * GET /database/user/by-email
     * Simple SELECT with indexed column
     * SPEC: Lines 74-75
     * Query param: email
     */
    public function getUserByEmail(Request $request): Response
    {
        $email = $request->getQueryParam('email', 'user1@example.com');

        $startTime = microtime(true);

        try {
            $user = $this->pool->execute(function (PDO $pdo) use ($email) {
                $stmt = $pdo->prepare('SELECT id, name, email, country, created_at FROM users WHERE email = ?');
                $stmt->execute([$email]);
                return $stmt->fetch();
            });

            $duration = (microtime(true) - $startTime) * 1000;

            if ($user === false) {
                return Response::json([
                    'endpoint' => 'database/user/by-email',
                    'operation' => 'select_by_index',
                    'found' => false,
                    'query_time_ms' => round($duration, 3),
                ], 404);
            }

            return Response::json([
                'endpoint' => 'database/user/by-email',
                'operation' => 'select_by_index',
                'query_time_ms' => round($duration, 3),
                'user' => $user,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('select_by_index', $e);
        }
    }

    /**
     * GET /database/posts/count
     * Simple COUNT query
     * SPEC: Lines 77-78
     * Query param: userId
     */
    public function getPostsCount(Request $request): Response
    {
        $userId = (int)$request->getQueryParam('userId', 1);

        $startTime = microtime(true);

        try {
            $count = $this->pool->execute(function (PDO $pdo) use ($userId) {
                $stmt = $pdo->prepare('SELECT COUNT(*) as count FROM posts WHERE user_id = ?');
                $stmt->execute([$userId]);
                $result = $stmt->fetch();
                return (int)($result['count'] ?? 0);
            });

            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'database/posts/count',
                'operation' => 'count_query',
                'query_time_ms' => round($duration, 3),
                'user_id' => $userId,
                'post_count' => $count,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('count_query', $e);
        }
    }

    /**
     * POST /database/user/login
     * Simple UPDATE query
     * SPEC: Lines 80-81
     * JSON body: { "userId": 123 }
     */
    public function updateUserLogin(Request $request): Response
    {
        $body = $request->getJsonBody();
        $userId = (int)($body['userId'] ?? 1);

        $startTime = microtime(true);

        try {
            $rowsAffected = $this->pool->execute(function (PDO $pdo) use ($userId) {
                $stmt = $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?');
                $stmt->execute([$userId]);
                return $stmt->rowCount();
            });

            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'database/user/login',
                'operation' => 'update_query',
                'query_time_ms' => round($duration, 3),
                'user_id' => $userId,
                'rows_affected' => $rowsAffected,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('update_query', $e);
        }
    }

    /**
     * POST /database/posts
     * Simple INSERT query
     * SPEC: Lines 83-84
     * JSON body: { "userId": 1, "title": "...", "body": "..." }
     */
    public function createPost(Request $request): Response
    {
        $body = $request->getJsonBody();
        $userId = (int)($body['userId'] ?? 1);
        $title = $body['title'] ?? 'Benchmark Post';
        $postBody = $body['body'] ?? 'This is a benchmark post created for testing purposes.';

        $startTime = microtime(true);

        try {
            $postId = $this->pool->execute(function (PDO $pdo) use ($userId, $title, $postBody) {
                $stmt = $pdo->prepare(
                    'INSERT INTO posts (user_id, title, body, view_count) VALUES (?, ?, ?, 0)'
                );
                $stmt->execute([$userId, $title, $postBody]);
                return (int)$pdo->lastInsertId();
            });

            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'database/posts',
                'operation' => 'insert_query',
                'query_time_ms' => round($duration, 3),
                'post_id' => $postId,
            ], 201);
        } catch (\Throwable $e) {
            return $this->errorResponse('insert_query', $e);
        }
    }

    /**
     * GET /database/simple/batch
     * Batch operations: multiple simple queries in sequence
     * Query param: count (default: 10)
     */
    public function simpleBatch(Request $request): Response
    {
        $count = (int)$request->getQueryParam('count', 10);
        $count = max(1, min($count, 100)); // Clamp 1-100

        $startTime = microtime(true);

        try {
            $results = $this->pool->execute(function (PDO $pdo) use ($count) {
                $operations = [];

                for ($i = 0; $i < $count; $i++) {
                    // Random user ID between 1 and 1000
                    $userId = rand(1, 1000);

                    $stmt = $pdo->prepare('SELECT id, name, email FROM users WHERE id = ?');
                    $stmt->execute([$userId]);
                    $user = $stmt->fetch();

                    if ($user) {
                        $operations[] = [
                            'query' => 'select_user',
                            'user_id' => $userId,
                            'found' => true,
                        ];
                    } else {
                        $operations[] = [
                            'query' => 'select_user',
                            'user_id' => $userId,
                            'found' => false,
                        ];
                    }
                }

                return $operations;
            });

            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'database/simple/batch',
                'operation' => 'batch_queries',
                'query_time_ms' => round($duration, 3),
                'operation_count' => $count,
                'results' => $results,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('batch_queries', $e);
        }
    }

    /**
     * GET /database/health
     * Database connection health check with pool metrics
     */
    public function health(Request $request): Response
    {
        try {
            $factory = new ConnectionFactory();
            $dbStatus = $factory->testConnection();
            $poolMetrics = $this->pool->getMetrics();

            return Response::json([
                'endpoint' => 'database/health',
                'database' => $dbStatus,
                'pool' => $poolMetrics,
            ]);
        } catch (\Throwable $e) {
            return Response::json([
                'endpoint' => 'database/health',
                'status' => 'error',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Helper: Create error response
     */
    private function errorResponse(string $operation, \Throwable $e): Response
    {
        return Response::json([
            'endpoint' => 'database',
            'operation' => $operation,
            'error' => 'Database error',
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ], 500);
    }
}
```

**Validation**:

```bash
php -l src/App/Controller/DatabaseController.php  # Syntax check
grep -c "public function" src/App/Controller/DatabaseController.php  # Should be 8+ methods
```

#### Step 1.4.2: Register Database Routes

**File**: `config/routes.php`

**Action**: Add database routes after existing routes:

```php
<?php

declare(strict_types=1);

use App\Controller\BenchmarkController;
use App\Controller\DatabaseController;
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

    // Database endpoints
    $dbController = new DatabaseController();

    // Database health
    $router->get('/database/health', [$dbController, 'health']);

    // Simple queries (Task 1.4)
    $router->get('/database/user', [$dbController, 'getUserById']);
    $router->get('/database/user/by-email', [$dbController, 'getUserByEmail']);
    $router->get('/database/posts/count', [$dbController, 'getPostsCount']);
    $router->post('/database/user/login', [$dbController, 'updateUserLogin']);
    $router->post('/database/posts', [$dbController, 'createPost']);
    $router->get('/database/simple/batch', [$dbController, 'simpleBatch']);
};
```

**Validation**:

```bash
php -l config/routes.php  # Syntax check
grep -c "database" config/routes.php  # Should show multiple database routes
```

#### Step 1.4.3: Test Database Endpoints

**Commands**:

```bash
# Ensure services are running
docker compose up -d

# Test database health
curl -s http://localhost:8081/database/health | jq

# Test get user by ID
curl -s "http://localhost:8081/database/user?id=1" | jq

# Test get user by email
curl -s "http://localhost:8081/database/user/by-email?email=user1@example.com" | jq

# Test posts count
curl -s "http://localhost:8081/database/posts/count?userId=1" | jq

# Test update login (POST)
curl -s -X POST http://localhost:8081/database/user/login \
  -H "Content-Type: application/json" \
  -d '{"userId": 1}' | jq

# Test create post (POST)
curl -s -X POST http://localhost:8081/database/posts \
  -H "Content-Type: application/json" \
  -d '{"userId": 1, "title": "Test Post", "body": "This is a test post"}' | jq

# Test batch operations
curl -s "http://localhost:8081/database/simple/batch?count=5" | jq
```

**Expected Output Examples**:

```json
// GET /database/user?id=1
{
  "endpoint": "database/user",
  "operation": "select_by_id",
  "query_time_ms": 1.234,
  "user": {
    "id": 1,
    "name": "John Doe",
    "email": "user1@example.com",
    "country": "US",
    "created_at": "2024-01-01 12:00:00"
  }
}

// GET /database/health
{
  "endpoint": "database/health",
  "database": {
    "status": "connected",
    "version": "8.0.35",
    "database": "benchmark_db"
  },
  "pool": {
    "pool_size_max": 20,
    "pool_size_min": 5,
    "available": 4,
    "in_use": 1,
    "acquisitions": 12,
    "releases": 11
  }
}
```

**Validation**:

```bash
# All endpoints should return HTTP 200 (or 201 for POST)
# query_time_ms should be < 10ms for simple queries
# Check logs for any PHP errors
docker compose logs frankenphp | grep -i error
```

---

### Task 1.5: Medium Complexity Query Endpoints

**Objective**: Add 5 endpoints with 2-3 table joins (realistic application queries).

**SPEC Reference**: Lines 123-202 (Medium Queries Section)

#### Step 1.5.1: Add Medium Query Methods to DatabaseController

**File**: `src/App/Controller/DatabaseController.php`

**Action**: Add these methods after the `simpleBatch()` method, before `health()`:

```php
    /**
     * GET /database/user/with-posts
     * User with their posts (1:N relationship, LEFT JOIN)
     * SPEC: Lines 130-136
     * Query param: userId
     */
    public function getUserWithPosts(Request $request): Response
    {
        $userId = (int)$request->getQueryParam('userId', 1);

        $startTime = microtime(true);

        try {
            $result = $this->pool->execute(function (PDO $pdo) use ($userId) {
                // Get user
                $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
                $stmt->execute([$userId]);
                $user = $stmt->fetch();

                if (!$user) {
                    return null;
                }

                // Get user's posts with JOIN
                $stmt = $pdo->prepare('
                    SELECT
                        p.id, p.title, p.body, p.view_count, p.created_at,
                        c.name as category_name
                    FROM posts p
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE p.user_id = ?
                    ORDER BY p.created_at DESC
                    LIMIT 10
                ');
                $stmt->execute([$userId]);
                $posts = $stmt->fetchAll();

                return [
                    'user' => $user,
                    'posts' => $posts,
                    'post_count' => count($posts),
                ];
            });

            $duration = (microtime(true) - $startTime) * 1000;

            if ($result === null) {
                return Response::json([
                    'endpoint' => 'database/user/with-posts',
                    'operation' => 'user_with_posts_join',
                    'found' => false,
                    'query_time_ms' => round($duration, 3),
                ], 404);
            }

            return Response::json([
                'endpoint' => 'database/user/with-posts',
                'operation' => 'user_with_posts_join',
                'query_time_ms' => round($duration, 3),
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('user_with_posts_join', $e);
        }
    }

    /**
     * GET /database/posts/recent
     * Recent posts with author and category (2 joins)
     * SPEC: Lines 138-147
     * Query param: limit (default: 50)
     */
    public function getRecentPosts(Request $request): Response
    {
        $limit = (int)$request->getQueryParam('limit', 50);
        $limit = max(1, min($limit, 200)); // Clamp 1-200

        $startTime = microtime(true);

        try {
            $posts = $this->pool->execute(function (PDO $pdo) use ($limit) {
                $stmt = $pdo->prepare('
                    SELECT
                        p.id,
                        p.title,
                        p.body,
                        p.view_count,
                        p.created_at,
                        u.name as author_name,
                        u.email as author_email,
                        c.name as category_name
                    FROM posts p
                    INNER JOIN users u ON p.user_id = u.id
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE p.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
                    ORDER BY p.created_at DESC
                    LIMIT ?
                ');
                $stmt->execute([$limit]);
                return $stmt->fetchAll();
            });

            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'database/posts/recent',
                'operation' => 'posts_with_author_category',
                'query_time_ms' => round($duration, 3),
                'count' => count($posts),
                'posts' => $posts,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('posts_with_author_category', $e);
        }
    }

    /**
     * GET /database/post/with-comments
     * Post with comments and comment authors (2 joins)
     * Query param: postId
     */
    public function getPostWithComments(Request $request): Response
    {
        $postId = (int)$request->getQueryParam('postId', 1);

        $startTime = microtime(true);

        try {
            $result = $this->pool->execute(function (PDO $pdo) use ($postId) {
                // Get post with author
                $stmt = $pdo->prepare('
                    SELECT
                        p.*,
                        u.name as author_name,
                        u.email as author_email,
                        c.name as category_name
                    FROM posts p
                    INNER JOIN users u ON p.user_id = u.id
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE p.id = ?
                ');
                $stmt->execute([$postId]);
                $post = $stmt->fetch();

                if (!$post) {
                    return null;
                }

                // Get comments with authors
                $stmt = $pdo->prepare('
                    SELECT
                        c.id,
                        c.body,
                        c.created_at,
                        u.name as author_name,
                        u.email as author_email
                    FROM comments c
                    INNER JOIN users u ON c.user_id = u.id
                    WHERE c.post_id = ?
                    ORDER BY c.created_at DESC
                    LIMIT 50
                ');
                $stmt->execute([$postId]);
                $comments = $stmt->fetchAll();

                return [
                    'post' => $post,
                    'comments' => $comments,
                    'comment_count' => count($comments),
                ];
            });

            $duration = (microtime(true) - $startTime) * 1000;

            if ($result === null) {
                return Response::json([
                    'endpoint' => 'database/post/with-comments',
                    'operation' => 'post_with_comments_join',
                    'found' => false,
                    'query_time_ms' => round($duration, 3),
                ], 404);
            }

            return Response::json([
                'endpoint' => 'database/post/with-comments',
                'operation' => 'post_with_comments_join',
                'query_time_ms' => round($duration, 3),
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('post_with_comments_join', $e);
        }
    }

    /**
     * GET /database/aggregation/by-country
     * Aggregation with JOIN and GROUP BY
     * SPEC: Lines 149-157
     */
    public function getAggregationByCountry(Request $request): Response
    {
        $startTime = microtime(true);

        try {
            $stats = $this->pool->execute(function (PDO $pdo) {
                $stmt = $pdo->query('
                    SELECT
                        u.country,
                        COUNT(DISTINCT u.id) as user_count,
                        COUNT(p.id) as post_count,
                        AVG(LENGTH(p.body)) as avg_post_length,
                        MAX(p.created_at) as latest_post_at
                    FROM users u
                    LEFT JOIN posts p ON u.id = p.user_id
                    GROUP BY u.country
                    HAVING post_count > 10
                    ORDER BY post_count DESC
                ');
                return $stmt->fetchAll();
            });

            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'database/aggregation/by-country',
                'operation' => 'aggregation_with_join',
                'query_time_ms' => round($duration, 3),
                'count' => count($stats),
                'stats' => $stats,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('aggregation_with_join', $e);
        }
    }

    /**
     * GET /database/search/posts
     * Full-text search with JOIN
     * Query param: q (search term)
     */
    public function searchPosts(Request $request): Response
    {
        $query = $request->getQueryParam('q', 'benchmark');
        $limit = (int)$request->getQueryParam('limit', 20);
        $limit = max(1, min($limit, 100));

        $startTime = microtime(true);

        try {
            $results = $this->pool->execute(function (PDO $pdo) use ($query, $limit) {
                $stmt = $pdo->prepare('
                    SELECT
                        p.id,
                        p.title,
                        p.body,
                        p.view_count,
                        p.created_at,
                        u.name as author_name,
                        c.name as category_name,
                        MATCH(p.title, p.body) AGAINST(? IN NATURAL LANGUAGE MODE) as relevance
                    FROM posts p
                    INNER JOIN users u ON p.user_id = u.id
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE MATCH(p.title, p.body) AGAINST(? IN NATURAL LANGUAGE MODE)
                    ORDER BY relevance DESC
                    LIMIT ?
                ');
                $stmt->execute([$query, $query, $limit]);
                return $stmt->fetchAll();
            });

            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'database/search/posts',
                'operation' => 'fulltext_search_with_join',
                'query_time_ms' => round($duration, 3),
                'search_query' => $query,
                'count' => count($results),
                'results' => $results,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('fulltext_search_with_join', $e);
        }
    }
```

**Validation**:

```bash
php -l src/App/Controller/DatabaseController.php  # Syntax check
grep -c "public function get" src/App/Controller/DatabaseController.php  # Should be 11+
```

#### Step 1.5.2: Register Medium Query Routes

**File**: `config/routes.php`

**Action**: Add after simple query routes, before the closing `};`:

```php
    // Medium queries (Task 1.5)
    $router->get('/database/user/with-posts', [$dbController, 'getUserWithPosts']);
    $router->get('/database/posts/recent', [$dbController, 'getRecentPosts']);
    $router->get('/database/post/with-comments', [$dbController, 'getPostWithComments']);
    $router->get('/database/aggregation/by-country', [$dbController, 'getAggregationByCountry']);
    $router->get('/database/search/posts', [$dbController, 'searchPosts']);
```

**Validation**:

```bash
php -l config/routes.php  # Syntax check
```

#### Step 1.5.3: Test Medium Query Endpoints

**Commands**:

```bash
# Test user with posts
curl -s "http://localhost:8081/database/user/with-posts?userId=1" | jq '.query_time_ms'

# Test recent posts
curl -s "http://localhost:8081/database/posts/recent?limit=10" | jq '.count'

# Test post with comments
curl -s "http://localhost:8081/database/post/with-comments?postId=1" | jq '.data.comment_count'

# Test aggregation by country
curl -s "http://localhost:8081/database/aggregation/by-country" | jq '.stats | length'

# Test full-text search
curl -s "http://localhost:8081/database/search/posts?q=test&limit=5" | jq '.count'
```

**Expected Performance**:

- User with posts: < 10ms
- Recent posts: < 15ms
- Post with comments: < 20ms
- Aggregation by country: < 100ms
- Full-text search: < 50ms

**Validation**:

```bash
# All endpoints should return HTTP 200
# query_time_ms should be within expected ranges
# Check for any errors
docker compose logs frankenphp | tail -50
```

---
