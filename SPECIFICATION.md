# PHP Runtime Benchmarking Framework - Complete Specification v2.1

**Version:** 2.1.0 - Implementation Ready  
**Last Updated:** January 2026  
**Status:** Detailed Technical Specification  
**Project Type:** Personal Research / Production-Quality Hobby Project

---

## Executive Summary

### Scope Confirmation

This specification defines a **production-ready PHP benchmarking suite** testing:

**Runtimes (6):**
- FrankenPHP, PHP-FPM+Nginx, RoadRunner, OpenSwoole, ReactPHP, Laravel Octane

**Frameworks (4):**
- Pure PHP, Symfony 7.x (all core bundles), Laravel 11.x (Blade/queues/broadcasting), API Platform 4.x (REST+GraphQL)

**Database Testing:**
- Query Complexity: Simple (1 table), Medium (2-3 joins), Complex (5+ joins, subqueries, aggregations)
- Workloads: Read-heavy (80/20) AND Write-heavy (30/70)
- ORM: N+1 detection, eager loading comparisons
- Connection Pools: 5, 10, 20, 50 connections

**Real-Time:**
- WebSocket: Chat application (100-1000 concurrent users)
- SSE: Production-scale event streaming

**Benchmarking Tools:**
- **wrk** - Primary HTTP load testing
- **Locust** - Python-based, programmable scenarios
- **k6** - JavaScript-based, modern load testing
- **XDebug** - Profiling integration

**Reporting:**
- v1: Markdown reports with embedded charts
- v2: Interactive web dashboard (future)

---

## Table of Contents

1. [Database Benchmark Design](#1-database-benchmark-design)
2. [Framework-Specific Implementations](#2-framework-specific-implementations)
3. [Real-Time Chat Application](#3-real-time-chat-application)
4. [Benchmarking Tools Integration](#4-benchmarking-tools-integration)
5. [Profiling with XDebug](#5-profiling-with-xdebug)
6. [Complete Benchmark Scenarios](#6-complete-benchmark-scenarios)
7. [Implementation Details](#7-implementation-details)
8. [Data Seeding Strategy](#8-data-seeding-strategy)
9. [Metrics Collection](#9-metrics-collection)
10. [Reporting System](#10-reporting-system)
11. [Development Workflow](#11-development-workflow)

---

## 1. Database Benchmark Design

### 1.1 Query Complexity Levels

#### Simple Queries (Single Table)

**Purpose:** Baseline database performance, minimal overhead

**Query Examples:**

```sql
-- Simple SELECT by ID
SELECT * FROM users WHERE id = ?;

-- Simple SELECT with index
SELECT email, name FROM users WHERE email = ?;

-- Simple COUNT
SELECT COUNT(*) FROM posts WHERE user_id = ?;

-- Simple UPDATE
UPDATE users SET last_login = NOW() WHERE id = ?;

-- Simple INSERT
INSERT INTO posts (user_id, title, body) VALUES (?, ?, ?);
```

**Benchmark Scenarios:**
```yaml
# benchmarks/scenarios/database/simple-queries.yaml

name: "Simple Database Queries"
category: "database-simple"

queries:
  select_by_id:
    sql: "SELECT * FROM users WHERE id = ?"
    params: ["random_user_id"]
    expected_time: "<1ms"
    
  select_by_email:
    sql: "SELECT id, name, email FROM users WHERE email = ?"
    params: ["random_email"]
    expected_time: "<2ms"
    
  count_posts:
    sql: "SELECT COUNT(*) FROM posts WHERE user_id = ?"
    params: ["random_user_id"]
    expected_time: "<3ms"
    
  simple_update:
    sql: "UPDATE users SET last_login = NOW() WHERE id = ?"
    params: ["random_user_id"]
    expected_time: "<2ms"

test_config:
  iterations: 1000
  concurrent: 10
  pool_sizes: [5, 10, 20]
```

---

#### Medium Queries (2-3 Joins)

**Purpose:** Realistic application queries with relationships

**Query Examples:**

```sql
-- User with Posts (1:N)
SELECT 
    u.id, u.name, u.email,
    p.id as post_id, p.title, p.created_at
FROM users u
LEFT JOIN posts p ON u.id = p.user_id
WHERE u.id = ?;

-- Posts with Author and Category (N:1)
SELECT 
    p.id, p.title, p.body,
    u.name as author_name,
    c.name as category_name
FROM posts p
INNER JOIN users u ON p.user_id = u.id
LEFT JOIN categories c ON p.category_id = c.id
WHERE p.created_at > ?
LIMIT 50;

-- Aggregation with Join
SELECT 
    u.country,
    COUNT(p.id) as post_count,
    AVG(LENGTH(p.body)) as avg_post_length
FROM users u
LEFT JOIN posts p ON u.id = p.user_id
GROUP BY u.country
HAVING post_count > 10;
```

**Benchmark Scenarios:**
```yaml
# benchmarks/scenarios/database/medium-queries.yaml

name: "Medium Complexity Database Queries"
category: "database-medium"

queries:
  user_with_posts:
    sql: |
      SELECT u.*, p.id as post_id, p.title
      FROM users u
      LEFT JOIN posts p ON u.id = p.user_id
      WHERE u.id = ?
    params: ["random_user_id"]
    expected_time: "<10ms"
    
  posts_with_author_category:
    sql: |
      SELECT p.*, u.name as author, c.name as category
      FROM posts p
      INNER JOIN users u ON p.user_id = u.id
      LEFT JOIN categories c ON p.category_id = c.id
      WHERE p.created_at > ?
      LIMIT 50
    params: ["recent_date"]
    expected_time: "<15ms"
    
  country_aggregation:
    sql: |
      SELECT u.country, COUNT(p.id) as posts, AVG(LENGTH(p.body)) as avg_len
      FROM users u
      LEFT JOIN posts p ON u.id = p.user_id
      GROUP BY u.country
      HAVING posts > 10
    params: []
    expected_time: "<100ms"

test_config:
  iterations: 500
  concurrent: 20
  pool_sizes: [10, 20, 50]
```

---

#### Complex Queries (5+ Joins, Subqueries, CTEs)

**Purpose:** Stress test database and ORM capabilities

**Query Examples:**

```sql
-- Complex query with multiple joins and subquery
SELECT 
    u.id,
    u.name,
    u.email,
    u.country,
    COUNT(DISTINCT p.id) as post_count,
    COUNT(DISTINCT c.id) as comment_count,
    AVG(p.view_count) as avg_post_views,
    (SELECT COUNT(*) FROM followers f WHERE f.following_id = u.id) as follower_count
FROM users u
LEFT JOIN posts p ON u.id = p.user_id
LEFT JOIN comments c ON p.id = c.post_id
LEFT JOIN post_tags pt ON p.id = pt.post_id
LEFT JOIN tags t ON pt.tag_id = t.id
WHERE u.created_at > DATE_SUB(NOW(), INTERVAL 1 YEAR)
GROUP BY u.id
HAVING post_count > 5
ORDER BY follower_count DESC
LIMIT 100;

-- CTE (Common Table Expression) query
WITH active_users AS (
    SELECT 
        u.id,
        u.name,
        COUNT(p.id) as post_count
    FROM users u
    LEFT JOIN posts p ON u.id = p.user_id
    WHERE u.last_login > DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY u.id
    HAVING post_count > 3
),
user_engagement AS (
    SELECT 
        au.id,
        au.name,
        au.post_count,
        COUNT(DISTINCT c.id) as comment_count,
        COUNT(DISTINCT l.id) as like_count
    FROM active_users au
    LEFT JOIN posts p ON au.id = p.user_id
    LEFT JOIN comments c ON p.id = c.post_id
    LEFT JOIN likes l ON p.id = l.post_id
    GROUP BY au.id
)
SELECT * FROM user_engagement
WHERE comment_count + like_count > 50
ORDER BY (post_count * 0.3 + comment_count * 0.5 + like_count * 0.2) DESC;

-- Recursive CTE (category tree)
WITH RECURSIVE category_tree AS (
    SELECT id, name, parent_id, 1 as depth
    FROM categories
    WHERE parent_id IS NULL
    
    UNION ALL
    
    SELECT c.id, c.name, c.parent_id, ct.depth + 1
    FROM categories c
    INNER JOIN category_tree ct ON c.parent_id = ct.id
    WHERE ct.depth < 5
)
SELECT * FROM category_tree ORDER BY depth, name;
```

**Benchmark Scenarios:**
```yaml
# benchmarks/scenarios/database/complex-queries.yaml

name: "Complex Database Queries"
category: "database-complex"

queries:
  user_activity_dashboard:
    sql: |
      SELECT 
        u.id, u.name, u.email,
        COUNT(DISTINCT p.id) as posts,
        COUNT(DISTINCT c.id) as comments,
        AVG(p.view_count) as avg_views,
        (SELECT COUNT(*) FROM followers WHERE following_id = u.id) as followers
      FROM users u
      LEFT JOIN posts p ON u.id = p.user_id
      LEFT JOIN comments c ON p.id = c.post_id
      WHERE u.created_at > DATE_SUB(NOW(), INTERVAL 1 YEAR)
      GROUP BY u.id
      HAVING posts > 5
      ORDER BY followers DESC
      LIMIT 100
    params: []
    expected_time: "<500ms"
    
  cte_active_users:
    sql: |
      WITH active_users AS (
        SELECT u.id, u.name, COUNT(p.id) as posts
        FROM users u
        LEFT JOIN posts p ON u.id = p.user_id
        WHERE u.last_login > DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY u.id
        HAVING posts > 3
      )
      SELECT * FROM active_users
      ORDER BY posts DESC
      LIMIT 50
    params: []
    expected_time: "<200ms"
    
  recursive_category_tree:
    sql: |
      WITH RECURSIVE tree AS (
        SELECT id, name, parent_id, 1 as depth
        FROM categories WHERE parent_id IS NULL
        UNION ALL
        SELECT c.id, c.name, c.parent_id, t.depth + 1
        FROM categories c
        INNER JOIN tree t ON c.parent_id = t.id
        WHERE t.depth < 5
      )
      SELECT * FROM tree ORDER BY depth, name
    params: []
    expected_time: "<100ms"

test_config:
  iterations: 100
  concurrent: 10
  pool_sizes: [20, 50]
  explain_analyze: true
```

---

### 1.2 Read-Heavy vs Write-Heavy Workloads

#### Read-Heavy Workload (80% Read / 20% Write)

**Use Case:** Content platforms, blogs, e-commerce product catalogs

**Scenario File:** `benchmarks/scenarios/database/read-heavy.yaml`

```yaml
name: "Read-Heavy Database Workload"
description: "80% reads, 20% writes - typical content platform"
category: "database-workload"

workload_pattern:
  read_percentage: 80
  write_percentage: 20
  
operations:
  reads:
    - operation: "fetch_user_profile"
      weight: 30
      query: "SELECT * FROM users WHERE id = ?"
      
    - operation: "list_recent_posts"
      weight: 25
      query: |
        SELECT p.*, u.name as author
        FROM posts p
        INNER JOIN users u ON p.user_id = u.id
        ORDER BY p.created_at DESC
        LIMIT 20
      
    - operation: "get_post_with_comments"
      weight: 20
      query: |
        SELECT p.*, u.name as author,
               c.id as comment_id, c.body as comment_body
        FROM posts p
        INNER JOIN users u ON p.user_id = u.id
        LEFT JOIN comments c ON p.id = c.post_id
        WHERE p.id = ?
      
    - operation: "search_posts"
      weight: 5
      query: |
        SELECT * FROM posts
        WHERE title LIKE ? OR body LIKE ?
        LIMIT 10
  
  writes:
    - operation: "create_post"
      weight: 10
      query: "INSERT INTO posts (user_id, title, body) VALUES (?, ?, ?)"
      
    - operation: "create_comment"
      weight: 6
      query: "INSERT INTO comments (post_id, user_id, body) VALUES (?, ?, ?)"
      
    - operation: "update_view_count"
      weight: 4
      query: "UPDATE posts SET view_count = view_count + 1 WHERE id = ?"

test_config:
  total_operations: 10000
  concurrent_users: 50
  duration: 60s
  pool_sizes: [10, 20, 50]
```

**Implementation (Locust):**

```python
# benchmarks/locust/read_heavy_workload.py

from locust import HttpUser, task, between
import random

class ReadHeavyUser(HttpUser):
    wait_time = between(1, 3)
    
    @task(30)  # 30% of read operations
    def fetch_user_profile(self):
        user_id = random.randint(1, 100000)
        self.client.get(f"/database/user/{user_id}")
    
    @task(25)
    def list_recent_posts(self):
        self.client.get("/database/posts/recent?limit=20")
    
    @task(20)
    def get_post_with_comments(self):
        post_id = random.randint(1, 500000)
        self.client.get(f"/database/post/{post_id}/with-comments")
    
    @task(5)
    def search_posts(self):
        query = random.choice(['performance', 'database', 'php', 'benchmark'])
        self.client.get(f"/database/posts/search?q={query}")
    
    @task(10)  # Write operations (20% total)
    def create_post(self):
        self.client.post("/database/posts", json={
            "user_id": random.randint(1, 100000),
            "title": f"Benchmark Post {random.randint(1, 999999)}",
            "body": "Lorem ipsum dolor sit amet..." * 10
        })
    
    @task(6)
    def create_comment(self):
        self.client.post("/database/comments", json={
            "post_id": random.randint(1, 500000),
            "user_id": random.randint(1, 100000),
            "body": "Great post! " * 5
        })
```

---

#### Write-Heavy Workload (30% Read / 70% Write)

**Use Case:** Analytics platforms, logging systems, social media activity feeds

**Scenario File:** `benchmarks/scenarios/database/write-heavy.yaml`

```yaml
name: "Write-Heavy Database Workload"
description: "30% reads, 70% writes - analytics/logging platform"
category: "database-workload"

workload_pattern:
  read_percentage: 30
  write_percentage: 70

operations:
  reads:
    - operation: "get_recent_events"
      weight: 15
      query: |
        SELECT * FROM events
        WHERE created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ORDER BY created_at DESC
        LIMIT 100
      
    - operation: "get_user_stats"
      weight: 10
      query: |
        SELECT user_id, COUNT(*) as event_count, 
               MAX(created_at) as last_event
        FROM events
        WHERE user_id = ?
        GROUP BY user_id
      
    - operation: "aggregated_metrics"
      weight: 5
      query: |
        SELECT 
          DATE(created_at) as date,
          event_type,
          COUNT(*) as count
        FROM events
        WHERE created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at), event_type
  
  writes:
    - operation: "log_event"
      weight: 40
      query: |
        INSERT INTO events (user_id, event_type, data, created_at)
        VALUES (?, ?, ?, NOW())
      
    - operation: "batch_insert_events"
      weight: 15
      query: |
        INSERT INTO events (user_id, event_type, data, created_at)
        VALUES 
          (?, ?, ?, NOW()),
          (?, ?, ?, NOW()),
          (?, ?, ?, NOW())
      
    - operation: "update_user_activity"
      weight: 10
      query: |
        UPDATE users 
        SET last_activity = NOW(), activity_count = activity_count + 1
        WHERE id = ?
      
    - operation: "create_notification"
      weight: 5
      query: |
        INSERT INTO notifications (user_id, type, message)
        VALUES (?, ?, ?)

test_config:
  total_operations: 10000
  concurrent_users: 100
  duration: 60s
  pool_sizes: [20, 50, 100]
  batch_size: 3
```

---

### 1.3 ORM Benchmarks: N+1 Problem

#### N+1 Problem Demonstration

**Scenario:** Fetch users with their posts (1:N relationship)

**Bad Query (N+1):**
```php
// Fetches 1 query for users, then N queries for posts
$users = User::limit(10)->get();

foreach ($users as $user) {
    $posts = $user->posts; // 1 query per user = N queries
    // Total: 1 + N queries
}
```

**Good Query (Eager Loading):**
```php
// Fetches 1 query for users, 1 query for all posts
$users = User::with('posts')->limit(10)->get();

foreach ($users as $user) {
    $posts = $user->posts; // No additional query
    // Total: 2 queries
}
```

**Benchmark Scenario:** `benchmarks/scenarios/orm/n-plus-one.yaml`

```yaml
name: "N+1 Problem Detection"
description: "Compare lazy loading vs eager loading"
category: "orm-n-plus-one"

test_cases:
  n_plus_one_problem:
    description: "Lazy loading - generates N+1 queries"
    endpoint: "/orm/users/lazy?limit=50"
    expected_queries: 51  # 1 for users + 50 for posts
    expected_time: ">500ms"
    
  eager_loading:
    description: "Eager loading - generates 2 queries"
    endpoint: "/orm/users/eager?limit=50"
    expected_queries: 2   # 1 for users + 1 for all posts
    expected_time: "<100ms"
    
  multiple_relations:
    description: "Multiple relationships - N+1 for each"
    endpoint: "/orm/users/with-posts-comments/lazy?limit=20"
    expected_queries: 41  # 1 users + 20 posts + 20 comments
    expected_time: ">1000ms"
    
  multiple_eager:
    description: "Multiple eager loaded relationships"
    endpoint: "/orm/users/with-posts-comments/eager?limit=20"
    expected_queries: 3   # 1 users + 1 posts + 1 comments
    expected_time: "<200ms"

frameworks:
  doctrine:
    lazy: "findAll() without join"
    eager: "createQueryBuilder()->leftJoin()->addSelect()"
    
  eloquent:
    lazy: "User::all()"
    eager: "User::with('posts', 'comments')"

metrics:
  - query_count
  - total_execution_time
  - memory_usage
  - database_load
```

**Implementation (Symfony + Doctrine):**

```php
// src/Controller/OrmController.php

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Annotation\Route;

class OrmController extends AbstractController
{
    #[Route('/orm/users/lazy')]
    public function usersLazy(EntityManagerInterface $em): Response
    {
        $limit = $this->request->query->get('limit', 50);
        
        // N+1 Problem: 1 query for users + N queries for posts
        $users = $em->getRepository(User::class)
            ->findBy([], ['id' => 'ASC'], $limit);
        
        $data = [];
        foreach ($users as $user) {
            $data[] = [
                'id' => $user->getId(),
                'name' => $user->getName(),
                'posts' => array_map(fn($p) => $p->getTitle(), $user->getPosts()->toArray())
            ];
        }
        
        return $this->json([
            'users' => $data,
            'query_count' => $this->getQueryCount(),
        ]);
    }
    
    #[Route('/orm/users/eager')]
    public function usersEager(EntityManagerInterface $em): Response
    {
        $limit = $this->request->query->get('limit', 50);
        
        // Eager Loading: 2 queries total
        $users = $em->createQueryBuilder()
            ->select('u', 'p')
            ->from(User::class, 'u')
            ->leftJoin('u.posts', 'p')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
        
        $data = [];
        foreach ($users as $user) {
            $data[] = [
                'id' => $user->getId(),
                'name' => $user->getName(),
                'posts' => array_map(fn($p) => $p->getTitle(), $user->getPosts()->toArray())
            ];
        }
        
        return $this->json([
            'users' => $data,
            'query_count' => $this->getQueryCount(),
        ]);
    }
}
```

**Implementation (Laravel + Eloquent):**

```php
// app/Http/Controllers/OrmController.php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

class OrmController extends Controller
{
    public function usersLazy(Request $request)
    {
        $limit = $request->query('limit', 50);
        
        // N+1 Problem
        $users = User::limit($limit)->get();
        
        $data = $users->map(function ($user) {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'posts' => $user->posts->pluck('title') // Triggers N queries
            ];
        });
        
        return response()->json([
            'users' => $data,
            'query_count' => \DB::getQueryLog(),
        ]);
    }
    
    public function usersEager(Request $request)
    {
        $limit = $request->query('limit', 50);
        
        // Eager Loading
        $users = User::with('posts')->limit($limit)->get();
        
        $data = $users->map(function ($user) {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'posts' => $user->posts->pluck('title') // No additional queries
            ];
        });
        
        return response()->json([
            'users' => $data,
            'query_count' => count(\DB::getQueryLog()),
        ]);
    }
}
```

---

### 1.4 Connection Pool Benchmarks

**Pool Sizes to Test:** 5, 10, 20, 50, 100

**Scenario File:** `benchmarks/scenarios/database/connection-pooling.yaml`

```yaml
name: "Connection Pool Performance"
description: "Test different pool sizes under various loads"
category: "database-pooling"

configurations:
  pool_5:
    pool_size: 5
    expected_bottleneck: "High load (50+ concurrent)"
    
  pool_10:
    pool_size: 10
    expected_bottleneck: "Medium load (30-50 concurrent)"
    
  pool_20:
    pool_size: 20
    expected_bottleneck: "Low load (<30 concurrent)"
    
  pool_50:
    pool_size: 50
    expected_optimal: "High concurrency workloads"
    
  pool_100:
    pool_size: 100
    expected_concern: "Memory usage, connection overhead"

test_scenarios:
  low_concurrency:
    concurrent_users: 10
    operations_per_user: 100
    expected_winner: "pool_5 or pool_10"
    
  medium_concurrency:
    concurrent_users: 50
    operations_per_user: 100
    expected_winner: "pool_20"
    
  high_concurrency:
    concurrent_users: 100
    operations_per_user: 100
    expected_winner: "pool_50 or pool_100"
    
  burst_traffic:
    concurrent_users: 200
    operations_per_user: 10
    expected_winner: "pool_50 or pool_100"

metrics:
  - connection_acquisition_time
  - connection_wait_time
  - pool_exhaustion_rate
  - query_execution_time
  - total_throughput
  - error_rate
```

**Implementation (Pool Configuration):**

```php
// apps/pure-php/src/Database/Pool.php

class ConnectionPool
{
    private array $connections = [];
    private array $inUse = [];
    private int $maxSize;
    private int $minSize;
    private int $waitTimeout;
    private array $metrics = [
        'acquisitions' => 0,
        'releases' => 0,
        'wait_time_total' => 0,
        'exhaustions' => 0,
    ];
    
    public function __construct(
        int $maxSize = 10,
        int $minSize = 2,
        int $waitTimeout = 5000 // milliseconds
    ) {
        $this->maxSize = $maxSize;
        $this->minSize = $minSize;
        $this->waitTimeout = $waitTimeout;
        
        // Pre-create minimum connections
        for ($i = 0; $i < $minSize; $i++) {
            $this->connections[] = $this->createConnection();
        }
    }
    
    public function acquire(): PDO
    {
        $startTime = microtime(true);
        $this->metrics['acquisitions']++;
        
        // Return idle connection if available
        if (!empty($this->connections)) {
            $conn = array_pop($this->connections);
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
            usleep(10000); // 10ms
            
            if (!empty($this->connections)) {
                $waitTime = (microtime(true) - $startTime) * 1000;
                $this->metrics['wait_time_total'] += $waitTime;
                
                $conn = array_pop($this->connections);
                $this->inUse[spl_object_id($conn)] = $conn;
                return $conn;
            }
        }
        
        // Pool exhausted
        $this->metrics['exhaustions']++;
        throw new \RuntimeException('Connection pool exhausted');
    }
    
    public function release(PDO $conn): void
    {
        $id = spl_object_id($conn);
        
        if (isset($this->inUse[$id])) {
            unset($this->inUse[$id]);
            $this->connections[] = $conn;
            $this->metrics['releases']++;
        }
    }
    
    public function getMetrics(): array
    {
        return array_merge($this->metrics, [
            'pool_size' => count($this->connections),
            'in_use' => count($this->inUse),
            'available' => count($this->connections),
            'avg_wait_time' => $this->metrics['acquisitions'] > 0 
                ? $this->metrics['wait_time_total'] / $this->metrics['acquisitions'] 
                : 0,
        ]);
    }
    
    private function createConnection(): PDO
    {
        return new PDO(
            sprintf('mysql:host=%s;dbname=%s', getenv('DB_HOST'), getenv('DB_NAME')),
            getenv('DB_USER'),
            getenv('DB_PASS'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_PERSISTENT => false,
            ]
        );
    }
}
```

---

## 2. Framework-Specific Implementations

### 2.1 Symfony 7.x - All Core Bundles

**Core Bundles to Include:**

```json
{
  "require": {
    "symfony/framework-bundle": "^7.0",
    "symfony/console": "^7.0",
    "symfony/dotenv": "^7.0",
    "symfony/flex": "^2.4",
    "symfony/runtime": "^7.0",
    "symfony/yaml": "^7.0",
    
    "doctrine/doctrine-bundle": "^2.11",
    "doctrine/orm": "^3.0",
    "doctrine/doctrine-migrations-bundle": "^3.3",
    
    "symfony/twig-bundle": "^7.0",
    "symfony/form": "^7.0",
    "symfony/validator": "^7.0",
    "symfony/serializer": "^7.0",
    
    "symfony/security-bundle": "^7.0",
    "symfony/mailer": "^7.0",
    "symfony/translation": "^7.0",
    "symfony/cache": "^7.0",
    
    "symfony/http-client": "^7.0",
    "symfony/messenger": "^7.0",
    "symfony/monolog-bundle": "^3.10",
    
    "symfony/asset": "^7.0",
    "symfony/webpack-encore-bundle": "^2.1"
  }
}
```

**Benchmark Scenarios:**

```yaml
# benchmarks/scenarios/framework/symfony-core.yaml

name: "Symfony 7.x Core Bundles Performance"
category: "framework-symfony"

benchmarks:
  routing:
    description: "Router component performance"
    endpoints:
      - "/api/benchmark/simple"
      - "/api/benchmark/{id}"
      - "/api/benchmark/{category}/{slug}"
    expected_overhead: "<5ms"
    
  controller:
    description: "Controller resolution and execution"
    includes:
      - dependency_injection
      - parameter_resolution
      - response_conversion
    expected_overhead: "<10ms"
    
  doctrine:
    description: "Doctrine ORM overhead"
    operations:
      - entity_fetch
      - query_builder
      - repository_method
      - dql_query
    expected_overhead: "<20ms"
    
  serializer:
    description: "Serializer component"
    formats: [json, xml, yaml]
    normalizers: [object, datetime, array]
    expected_overhead: "<15ms"
    
  validator:
    description: "Validator component"
    constraints: [NotBlank, Email, Length, Range]
    expected_overhead: "<10ms"
    
  security:
    description: "Security component (authentication/authorization)"
    operations:
      - token_storage
      - voter_decision
      - firewall_check
    expected_overhead: "<25ms"
    
  cache:
    description: "Cache component"
    adapters: [apcu, redis, filesystem]
    operations: [get, set, delete, clear]
    expected_overhead: "<5ms"
    
  twig:
    description: "Twig templating"
    templates:
      - simple_template
      - template_with_includes
      - template_with_loops
    expected_overhead: "<50ms"

total_framework_overhead: "<150ms"
```

**Implementation:**

```php
// apps/symfony/src/Controller/BenchmarkController.php

namespace App\Controller;

use App\Entity\User;
use App\Entity\Post;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\Security\Core\Security;
use Psr\Log\LoggerInterface;

#[Route('/api/benchmark')]
class BenchmarkController extends AbstractController
{
    private float $startTime;
    
    public function __construct(
        private EntityManagerInterface $em,
        private SerializerInterface $serializer,
        private ValidatorInterface $validator,
        private AdapterInterface $cache,
        private LoggerInterface $logger,
    ) {
        $this->startTime = microtime(true);
    }
    
    #[Route('/routing/simple', methods: ['GET'])]
    public function simpleRouting(): JsonResponse
    {
        return $this->json([
            'endpoint' => 'routing_simple',
            'framework' => 'symfony',
            'overhead_ms' => $this->getOverhead(),
        ]);
    }
    
    #[Route('/doctrine/query-builder', methods: ['GET'])]
    public function doctrineQueryBuilder(Request $request): JsonResponse
    {
        $limit = $request->query->get('limit', 10);
        
        $qb = $this->em->createQueryBuilder();
        $users = $qb->select('u')
            ->from(User::class, 'u')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
        
        return $this->json([
            'endpoint' => 'doctrine_qb',
            'framework' => 'symfony',
            'count' => count($users),
            'overhead_ms' => $this->getOverhead(),
        ]);
    }
    
    #[Route('/serializer/json', methods: ['GET'])]
    public function serializerJson(Request $request): JsonResponse
    {
        $users = $this->em->getRepository(User::class)->findBy([], null, 10);
        
        $json = $this->serializer->serialize($users, 'json', [
            'groups' => ['user:read']
        ]);
        
        return new JsonResponse($json, 200, [], true);
    }
    
    #[Route('/validator/entity', methods: ['POST'])]
    public function validatorEntity(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        
        $user = new User();
        $user->setName($data['name'] ?? '');
        $user->setEmail($data['email'] ?? '');
        
        $errors = $this->validator->validate($user);
        
        return $this->json([
            'endpoint' => 'validator',
            'framework' => 'symfony',
            'valid' => count($errors) === 0,
            'errors' => count($errors),
            'overhead_ms' => $this->getOverhead(),
        ]);
    }
    
    #[Route('/cache/operations', methods: ['GET'])]
    public function cacheOperations(): JsonResponse
    {
        $key = 'benchmark_key_' . time();
        $value = ['data' => str_repeat('x', 1000)];
        
        // Set
        $cacheItem = $this->cache->getItem($key);
        $cacheItem->set($value);
        $this->cache->save($cacheItem);
        
        // Get
        $retrieved = $this->cache->getItem($key)->get();
        
        // Delete
        $this->cache->deleteItem($key);
        
        return $this->json([
            'endpoint' => 'cache',
            'framework' => 'symfony',
            'success' => $retrieved === $value,
            'overhead_ms' => $this->getOverhead(),
        ]);
    }
    
    private function getOverhead(): float
    {
        return round((microtime(true) - $this->startTime) * 1000, 2);
    }
}
```

---

### 2.2 Laravel 11.x - Blade, Queues, Broadcasting

**Dependencies:**

```json
{
  "require": {
    "laravel/framework": "^11.0",
    "laravel/octane": "^2.0",
    
    "laravel/horizon": "^5.21",
    "laravel/echo": "^1.15",
    "laravel/broadcasting": "^11.0",
    
    "predis/predis": "^2.2",
    "pusher/pusher-php-server": "^7.2"
  }
}
```

**Benchmark Scenarios:**

```yaml
# benchmarks/scenarios/framework/laravel-features.yaml

name: "Laravel 11.x Feature Performance"
category: "framework-laravel"

benchmarks:
  blade_rendering:
    description: "Blade template compilation and rendering"
    templates:
      - simple_view: "resources/views/benchmark/simple.blade.php"
      - with_loops: "resources/views/benchmark/loops.blade.php"
      - with_components: "resources/views/benchmark/components.blade.php"
    expected_time:
      simple: "<20ms"
      loops: "<50ms"
      components: "<100ms"
    
  eloquent_operations:
    description: "Eloquent ORM performance"
    operations:
      - model_create
      - model_update
      - query_builder
      - relationships
    expected_overhead: "<30ms"
    
  queue_jobs:
    description: "Queue job dispatch and processing"
    drivers: [sync, database, redis]
    job_types:
      - simple_job
      - job_with_dependencies
      - batch_jobs
    metrics:
      - dispatch_time
      - processing_time
      - throughput
    
  broadcasting:
    description: "Broadcasting event performance"
    channels: [public, private, presence]
    drivers: [pusher, redis, log]
    operations:
      - broadcast_event
      - channel_authorization
      - presence_tracking
    expected_time: "<50ms"
    
  cache_operations:
    description: "Cache facade operations"
    drivers: [file, redis, memcached, array]
    operations: [get, put, remember, forget]
    expected_time: "<10ms"
```

**Blade Template Benchmark:**

```blade
{{-- resources/views/benchmark/loops.blade.php --}}

@extends('layouts.app')

@section('content')
<div class="benchmark-results">
    <h1>Posts</h1>
    
    @foreach($posts as $post)
    <article class="post">
        <h2>{{ $post->title }}</h2>
        <p>By: {{ $post->author->name }}</p>
        <div class="content">
            {{ Str::limit($post->body, 200) }}
        </div>
        
        @if($post->tags->count() > 0)
        <div class="tags">
            @foreach($post->tags as $tag)
            <span class="tag">{{ $tag->name }}</span>
            @endforeach
        </div>
        @endif
        
        <div class="meta">
            Posted {{ $post->created_at->diffForHumans() }}
        </div>
    </article>
    @endforeach
</div>
@endsection
```

**Queue Job Benchmark:**

```php
// app/Jobs/BenchmarkJob.php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class BenchmarkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public int $iterations,
        public string $jobId,
    ) {}

    public function handle(): void
    {
        $startTime = microtime(true);
        
        // Simulate work
        $result = 0;
        for ($i = 0; $i < $this->iterations; $i++) {
            $result += sqrt($i);
        }
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        Log::info("Job {$this->jobId} completed", [
            'duration_ms' => $duration,
            'iterations' => $this->iterations,
            'result' => $result,
        ]);
    }
}
```

**Broadcasting Event:**

```php
// app/Events/BenchmarkEvent.php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BenchmarkEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $message,
        public array $data,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('benchmark'),
            new PresenceChannel('benchmark-presence'),
        ];
    }
    
    public function broadcastAs(): string
    {
        return 'benchmark.event';
    }
}
```

**Controller:**

```php
// app/Http/Controllers/BenchmarkController.php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Jobs\BenchmarkJob;
use App\Events\BenchmarkEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

class BenchmarkController extends Controller
{
    public function bladeSimple()
    {
        $posts = Post::with('author', 'tags')
            ->latest()
            ->limit(20)
            ->get();
        
        $startTime = microtime(true);
        $rendered = view('benchmark.loops', compact('posts'))->render();
        $renderTime = (microtime(true) - $startTime) * 1000;
        
        return response()->json([
            'endpoint' => 'blade_rendering',
            'framework' => 'laravel',
            'render_time_ms' => $renderTime,
            'content_size' => strlen($rendered),
        ]);
    }
    
    public function queueDispatch(Request $request)
    {
        $jobCount = $request->query('count', 10);
        
        $startTime = microtime(true);
        
        for ($i = 0; $i < $jobCount; $i++) {
            BenchmarkJob::dispatch(1000, "job_{$i}");
        }
        
        $dispatchTime = (microtime(true) - $startTime) * 1000;
        
        return response()->json([
            'endpoint' => 'queue_dispatch',
            'framework' => 'laravel',
            'jobs_dispatched' => $jobCount,
            'dispatch_time_ms' => $dispatchTime,
        ]);
    }
    
    public function broadcasting()
    {
        $startTime = microtime(true);
        
        event(new BenchmarkEvent('Test message', [
            'timestamp' => time(),
            'random' => rand(1, 1000),
        ]));
        
        $broadcastTime = (microtime(true) - $startTime) * 1000;
        
        return response()->json([
            'endpoint' => 'broadcasting',
            'framework' => 'laravel',
            'broadcast_time_ms' => $broadcastTime,
        ]);
    }
}
```

---

### 2.3 API Platform 4.x - REST + GraphQL

**Dependencies:**

```json
{
  "require": {
    "api-platform/core": "^4.0",
    "symfony/framework-bundle": "^7.0",
    "doctrine/orm": "^3.0",
    
    "webonyx/graphql-php": "^15.0",
    "api-platform/graphql": "^4.0"
  }
}
```

**REST API Benchmark:**

```php
// src/Entity/Product.php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\RangeFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ApiResource(
    operations: [
        new Get(),
        new GetCollection(),
        new Post(),
        new Put(),
        new Delete(),
    ],
    formats: ['json', 'jsonld', 'html'],
    paginationEnabled: true,
    paginationItemsPerPage: 30,
    paginationMaximumItemsPerPage: 100,
)]
#[ApiFilter(SearchFilter::class, properties: ['name' => 'partial', 'category' => 'exact'])]
#[ApiFilter(RangeFilter::class, properties: ['price'])]
#[ApiFilter(OrderFilter::class, properties: ['name', 'price', 'createdAt'])]
class Product
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 255)]
    private string $name;

    #[ORM\Column(type: 'text')]
    private string $description;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Assert\Positive]
    private string $price;

    #[ORM\Column(length: 100)]
    private string $category;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    private ?User $vendor = null;

    // Getters and setters...
}
```

**GraphQL Schema:**

```php
// src/ApiResource/ProductGraphQL.php

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\GraphQl\Mutation;
use App\Entity\Product;

#[ApiResource(
    graphQlOperations: [
        new Query(),
        new QueryCollection(),
        new Mutation(name: 'create'),
        new Mutation(name: 'update'),
        new Mutation(name: 'delete'),
    ]
)]
class ProductGraphQL extends Product
{
}
```

**Benchmark Scenarios:**

```yaml
# benchmarks/scenarios/framework/api-platform.yaml

name: "API Platform REST + GraphQL Performance"
category: "framework-api-platform"

benchmarks:
  rest_simple_get:
    description: "REST: Get single resource"
    endpoint: "/api/products/1"
    expected_time: "<50ms"
    
  rest_collection:
    description: "REST: Get collection with pagination"
    endpoint: "/api/products?page=1&itemsPerPage=30"
    expected_time: "<100ms"
    
  rest_filtering:
    description: "REST: Collection with filters"
    endpoint: "/api/products?name=bench&price[gte]=10&price[lte]=100"
    expected_time: "<150ms"
    
  rest_post:
    description: "REST: Create resource"
    method: POST
    endpoint: "/api/products"
    body: {name: "Test", price: "99.99", category: "tech"}
    expected_time: "<100ms"
    
  graphql_simple:
    description: "GraphQL: Simple query"
    endpoint: "/api/graphql"
    query: |
      {
        products(first: 10) {
          edges {
            node {
              id
              name
              price
            }
          }
        }
      }
    expected_time: "<100ms"
    
  graphql_nested:
    description: "GraphQL: Nested relationships"
    endpoint: "/api/graphql"
    query: |
      {
        products(first: 10) {
          edges {
            node {
              id
              name
              price
              vendor {
                id
                name
              }
            }
          }
        }
      }
    expected_time: "<150ms"
    
  graphql_mutation:
    description: "GraphQL: Create mutation"
    endpoint: "/api/graphql"
    query: |
      mutation {
        createProduct(input: {
          name: "GraphQL Product"
          price: "49.99"
          category: "test"
        }) {
          product {
            id
            name
          }
        }
      }
    expected_time: "<120ms"

serialization_overhead:
  json: "<10ms"
  jsonld: "<30ms"
  html: "<50ms"
```

---

## 3. Real-Time Chat Application

### 3.1 Chat Application Architecture

**Target Scale:** 100-1000 concurrent users (production-usable)

**Features:**
- User authentication
- Public channels
- Private messaging
- Typing indicators
- Online user tracking
- Message history
- Presence tracking

**Database Schema:**

```sql
CREATE TABLE chat_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    display_name VARCHAR(100),
    avatar_url VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_seen TIMESTAMP,
    INDEX idx_username (username),
    INDEX idx_last_seen (last_seen)
);

CREATE TABLE chat_channels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) UNIQUE NOT NULL,
    type ENUM('public', 'private') DEFAULT 'public',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_type (type)
);

CREATE TABLE chat_messages (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    channel_id INT NOT NULL,
    user_id INT NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (channel_id) REFERENCES chat_channels(id),
    FOREIGN KEY (user_id) REFERENCES chat_users(id),
    INDEX idx_channel_time (channel_id, created_at),
    INDEX idx_user (user_id)
);

CREATE TABLE chat_presence (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    channel_id INT NOT NULL,
    status ENUM('online', 'away', 'offline') DEFAULT 'online',
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_channel (user_id, channel_id),
    FOREIGN KEY (user_id) REFERENCES chat_users(id),
    FOREIGN KEY (channel_id) REFERENCES chat_channels(id)
);

CREATE TABLE chat_typing_indicators (
    user_id INT NOT NULL,
    channel_id INT NOT NULL,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, channel_id),
    FOREIGN KEY (user_id) REFERENCES chat_users(id),
    FOREIGN KEY (channel_id) REFERENCES chat_channels(id)
);
```

---

### 3.2 WebSocket Server Implementation (OpenSwoole)

**File:** `apps/pure-php/public/index.openswoole-chat.php`

```php
<?php

declare(strict_types=1);

use Swoole\WebSocket\Server;
use Swoole\WebSocket\Frame;
use Swoole\Http\Request;

require __DIR__ . '/../vendor/autoload.php';

// Configuration
$config = [
    'host' => '0.0.0.0',
    'port' => 9501,
    'worker_num' => 4,
    'max_request' => 10000,
    'enable_coroutine' => true,
    'hook_flags' => SWOOLE_HOOK_ALL,
];

// Database connection pool
$dbPool = new Swoole\Database\PDOPool(
    (new Swoole\Database\PDOConfig())
        ->withHost(getenv('DB_HOST'))
        ->withPort(3306)
        ->withDbName(getenv('DB_NAME'))
        ->withUsername(getenv('DB_USER'))
        ->withPassword(getenv('DB_PASS'))
        ->withCharset('utf8mb4'),
    10 // pool size
);

// In-memory state
$channels = []; // channel_id => [fd, fd, fd]
$users = [];    // fd => user_data
$metrics = [
    'connections' => 0,
    'messages_sent' => 0,
    'messages_received' => 0,
];

$server = new Server($config['host'], $config['port']);
$server->set($config);

// Connection opened
$server->on('open', function (Server $server, Request $request) use (&$users, &$metrics) {
    $fd = $request->fd;
    
    echo "Connection #{$fd} opened from {$request->server['remote_addr']}\n";
    
    $users[$fd] = [
        'id' => null,
        'username' => null,
        'channels' => [],
        'connected_at' => time(),
    ];
    
    $metrics['connections']++;
    
    // Send welcome message
    $server->push($fd, json_encode([
        'type' => 'system',
        'message' => 'Connected to chat server',
        'metrics' => $metrics,
    ]));
});

// Message received
$server->on('message', function (Server $server, Frame $frame) use (&$channels, &$users, &$metrics, $dbPool) {
    $fd = $frame->fd;
    $data = json_decode($frame->data, true);
    
    if (!$data || !isset($data['type'])) {
        $server->push($fd, json_encode(['error' => 'Invalid message format']));
        return;
    }
    
    $metrics['messages_received']++;
    
    switch ($data['type']) {
        case 'auth':
            handleAuth($server, $fd, $data, $users, $dbPool);
            break;
            
        case 'join_channel':
            handleJoinChannel($server, $fd, $data, $channels, $users, $dbPool);
            break;
            
        case 'leave_channel':
            handleLeaveChannel($server, $fd, $data, $channels, $users);
            break;
            
        case 'chat_message':
            handleChatMessage($server, $fd, $data, $channels, $users, $metrics, $dbPool);
            break;
            
        case 'typing_start':
            handleTypingStart($server, $fd, $data, $channels, $users);
            break;
            
        case 'typing_stop':
            handleTypingStop($server, $fd, $data, $channels, $users);
            break;
            
        case 'ping':
            $server->push($fd, json_encode(['type' => 'pong', 'timestamp' => microtime(true)]));
            break;
            
        default:
            $server->push($fd, json_encode(['error' => 'Unknown message type']));
    }
});

// Connection closed
$server->on('close', function (Server $server, int $fd) use (&$channels, &$users, $dbPool) {
    echo "Connection #{$fd} closed\n";
    
    if (isset($users[$fd])) {
        // Remove from all channels
        foreach ($users[$fd]['channels'] as $channelId) {
            if (isset($channels[$channelId])) {
                $key = array_search($fd, $channels[$channelId]);
                if ($key !== false) {
                    unset($channels[$channelId][$key]);
                }
                
                // Broadcast user left
                broadcastToChannel($server, $channelId, $channels, [
                    'type' => 'user_left',
                    'username' => $users[$fd]['username'],
                    'channel_id' => $channelId,
                ]);
            }
        }
        
        // Update presence in database
        if ($users[$fd]['id']) {
            Swoole\Coroutine::create(function () use ($dbPool, $users, $fd) {
                $pdo = $dbPool->get();
                $stmt = $pdo->prepare("UPDATE chat_users SET last_seen = NOW() WHERE id = ?");
                $stmt->execute([$users[$fd]['id']]);
                $dbPool->put($pdo);
            });
        }
        
        unset($users[$fd]);
    }
});

// Handler functions
function handleAuth(Server $server, int $fd, array $data, array &$users, $dbPool): void
{
    $username = $data['username'] ?? null;
    
    if (!$username) {
        $server->push($fd, json_encode(['error' => 'Username required']));
        return;
    }
    
    // Verify/create user in database (coroutine)
    Swoole\Coroutine::create(function () use ($server, $fd, $username, &$users, $dbPool) {
        $pdo = $dbPool->get();
        
        // Find or create user
        $stmt = $pdo->prepare("SELECT id, username FROM chat_users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            $stmt = $pdo->prepare("INSERT INTO chat_users (username, display_name) VALUES (?, ?)");
            $stmt->execute([$username, $username]);
            $userId = $pdo->lastInsertId();
        } else {
            $userId = $user['id'];
        }
        
        $dbPool->put($pdo);
        
        // Update in-memory state
        $users[$fd]['id'] = $userId;
        $users[$fd]['username'] = $username;
        
        // Send auth success
        $server->push($fd, json_encode([
            'type' => 'auth_success',
            'user_id' => $userId,
            'username' => $username,
        ]));
    });
}

function handleJoinChannel(Server $server, int $fd, array $data, array &$channels, array &$users, $dbPool): void
{
    $channelId = $data['channel_id'] ?? null;
    
    if (!$channelId || !$users[$fd]['id']) {
        $server->push($fd, json_encode(['error' => 'Invalid channel or not authenticated']));
        return;
    }
    
    // Add to channel
    if (!isset($channels[$channelId])) {
        $channels[$channelId] = [];
    }
    
    if (!in_array($fd, $channels[$channelId])) {
        $channels[$channelId][] = $fd;
        $users[$fd]['channels'][] = $channelId;
    }
    
    // Update presence
    Swoole\Coroutine::create(function () use ($dbPool, $users, $fd, $channelId) {
        $pdo = $dbPool->get();
        $stmt = $pdo->prepare(
            "INSERT INTO chat_presence (user_id, channel_id, status) VALUES (?, ?, 'online')
             ON DUPLICATE KEY UPDATE status = 'online', last_activity = NOW()"
        );
        $stmt->execute([$users[$fd]['id'], $channelId]);
        $dbPool->put($pdo);
    });
    
    // Broadcast user joined
    broadcastToChannel($server, $channelId, $channels, [
        'type' => 'user_joined',
        'user_id' => $users[$fd]['id'],
        'username' => $users[$fd]['username'],
        'channel_id' => $channelId,
    ]);
    
    // Send channel history
    sendChannelHistory($server, $fd, $channelId, $dbPool);
}

function handleChatMessage(Server $server, int $fd, array $data, array &$channels, array &$users, array &$metrics, $dbPool): void
{
    $channelId = $data['channel_id'] ?? null;
    $message = $data['message'] ?? null;
    
    if (!$channelId || !$message || !$users[$fd]['id']) {
        $server->push($fd, json_encode(['error' => 'Invalid message data']));
        return;
    }
    
    $userId = $users[$fd]['id'];
    $username = $users[$fd]['username'];
    
    // Save to database (coroutine)
    Swoole\Coroutine::create(function () use ($dbPool, $userId, $channelId, $message) {
        $pdo = $dbPool->get();
        $stmt = $pdo->prepare("INSERT INTO chat_messages (channel_id, user_id, message) VALUES (?, ?, ?)");
        $stmt->execute([$channelId, $userId, $message]);
        $dbPool->put($pdo);
    });
    
    // Broadcast to channel
    $payload = [
        'type' => 'chat_message',
        'channel_id' => $channelId,
        'user_id' => $userId,
        'username' => $username,
        'message' => $message,
        'timestamp' => time(),
    ];
    
    broadcastToChannel($server, $channelId, $channels, $payload);
    $metrics['messages_sent'] += count($channels[$channelId] ?? []);
}

function handleTypingStart(Server $server, int $fd, array $data, array &$channels, array &$users): void
{
    $channelId = $data['channel_id'] ?? null;
    
    if (!$channelId || !isset($channels[$channelId])) {
        return;
    }
    
    broadcastToChannel($server, $channelId, $channels, [
        'type' => 'typing_start',
        'user_id' => $users[$fd]['id'],
        'username' => $users[$fd]['username'],
        'channel_id' => $channelId,
    ], $fd); // Exclude sender
}

function handleTypingStop(Server $server, int $fd, array $data, array &$channels, array &$users): void
{
    $channelId = $data['channel_id'] ?? null;
    
    if (!$channelId || !isset($channels[$channelId])) {
        return;
    }
    
    broadcastToChannel($server, $channelId, $channels, [
        'type' => 'typing_stop',
        'user_id' => $users[$fd]['id'],
        'username' => $users[$fd]['username'],
        'channel_id' => $channelId,
    ], $fd);
}

function broadcastToChannel(Server $server, int $channelId, array $channels, array $payload, ?int $excludeFd = null): void
{
    if (!isset($channels[$channelId])) {
        return;
    }
    
    $json = json_encode($payload);
    
    foreach ($channels[$channelId] as $fd) {
        if ($fd !== $excludeFd && $server->isEstablished($fd)) {
            $server->push($fd, $json);
        }
    }
}

function sendChannelHistory(Server $server, int $fd, int $channelId, $dbPool): void
{
    Swoole\Coroutine::create(function () use ($server, $fd, $channelId, $dbPool) {
        $pdo = $dbPool->get();
        
        $stmt = $pdo->prepare(
            "SELECT m.id, m.message, m.created_at, u.id as user_id, u.username
             FROM chat_messages m
             INNER JOIN chat_users u ON m.user_id = u.id
             WHERE m.channel_id = ?
             ORDER BY m.created_at DESC
             LIMIT 50"
        );
        $stmt->execute([$channelId]);
        $messages = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));
        
        $dbPool->put($pdo);
        
        $server->push($fd, json_encode([
            'type' => 'channel_history',
            'channel_id' => $channelId,
            'messages' => $messages,
        ]));
    });
}

echo "WebSocket chat server started on {$config['host']}:{$config['port']}\n";
$server->start();
```

---

### 3.3 Chat Client (JavaScript)

**File:** `chat-client/index.html`

```html
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat Benchmark</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: system-ui, sans-serif; padding: 20px; }
        #messages { 
            border: 1px solid #ddd; 
            height: 400px; 
            overflow-y: scroll; 
            padding: 10px; 
            margin-bottom: 10px;
        }
        .message { 
            padding: 5px; 
            margin: 5px 0; 
            border-radius: 4px; 
            background: #f5f5f5;
        }
        .system { background: #e3f2fd; }
        .typing { font-style: italic; color: #666; }
        input, button { 
            padding: 10px; 
            margin: 5px; 
            font-size: 14px;
        }
        #metrics {
            background: #f9f9f9;
            padding: 10px;
            margin: 10px 0;
            border-radius: 4px;
        }
    </style>
</head>
<body>
    <h1>WebSocket Chat Benchmark</h1>
    
    <div id="metrics">
        <strong>Metrics:</strong>
        <span id="latency">Latency: -</span> |
        <span id="status">Status: Disconnected</span> |
        <span id="msgCount">Messages: 0</span>
    </div>
    
    <input type="text" id="username" placeholder="Username" />
    <button onclick="connect()">Connect</button>
    <br/>
    <input type="number" id="channelId" value="1" placeholder="Channel ID" />
    <button onclick="joinChannel()">Join Channel</button>
    <br/><br/>
    
    <div id="messages"></div>
    
    <input type="text" id="messageInput" placeholder="Type message..." style="width: 300px" />
    <button onclick="sendMessage()">Send</button>
    
    <script>
        let ws = null;
        let username = null;
        let currentChannel = null;
        let msgCount = 0;
        let typingTimeout = null;
        
        function connect() {
            username = document.getElementById('username').value;
            if (!username) {
                alert('Enter username');
                return;
            }
            
            ws = new WebSocket('ws://localhost:9501');
            
            ws.onopen = () => {
                addMessage('Connected to server', 'system');
                document.getElementById('status').textContent = 'Status: Connected';
                
                // Authenticate
                ws.send(JSON.stringify({
                    type: 'auth',
                    username: username
                }));
            };
            
            ws.onmessage = (event) => {
                const data = JSON.parse(event.data);
                handleMessage(data);
            };
            
            ws.onclose = () => {
                addMessage('Disconnected', 'system');
                document.getElementById('status').textContent = 'Status: Disconnected';
            };
            
            ws.onerror = (error) => {
                console.error('WebSocket error:', error);
            };
        }
        
        function handleMessage(data) {
            switch (data.type) {
                case 'system':
                case 'auth_success':
                    addMessage(JSON.stringify(data), 'system');
                    break;
                    
                case 'chat_message':
                    addMessage(`${data.username}: ${data.message}`);
                    msgCount++;
                    document.getElementById('msgCount').textContent = `Messages: ${msgCount}`;
                    break;
                    
                case 'user_joined':
                    addMessage(`${data.username} joined`, 'system');
                    break;
                    
                case 'user_left':
                    addMessage(`${data.username} left`, 'system');
                    break;
                    
                case 'typing_start':
                    showTyping(data.username);
                    break;
                    
                case 'typing_stop':
                    hideTyping(data.username);
                    break;
                    
                case 'channel_history':
                    data.messages.forEach(msg => {
                        addMessage(`${msg.username}: ${msg.message}`);
                    });
                    break;
                    
                case 'pong':
                    const latency = (Date.now() - parseInt(data.timestamp * 1000));
                    document.getElementById('latency').textContent = `Latency: ${latency}ms`;
                    break;
            }
        }
        
        function joinChannel() {
            currentChannel = parseInt(document.getElementById('channelId').value);
            ws.send(JSON.stringify({
                type: 'join_channel',
                channel_id: currentChannel
            }));
        }
        
        function sendMessage() {
            const input = document.getElementById('messageInput');
            const message = input.value.trim();
            
            if (!message || !currentChannel) return;
            
            ws.send(JSON.stringify({
                type: 'chat_message',
                channel_id: currentChannel,
                message: message
            }));
            
            input.value = '';
            stopTyping();
        }
        
        function addMessage(text, className = 'message') {
            const div = document.createElement('div');
            div.className = className;
            div.textContent = text;
            document.getElementById('messages').appendChild(div);
            div.scrollIntoView();
        }
        
        function showTyping(username) {
            let typingDiv = document.getElementById(`typing-${username}`);
            if (!typingDiv) {
                typingDiv = document.createElement('div');
                typingDiv.id = `typing-${username}`;
                typingDiv.className = 'typing';
                typingDiv.textContent = `${username} is typing...`;
                document.getElementById('messages').appendChild(typingDiv);
            }
        }
        
        function hideTyping(username) {
            const typingDiv = document.getElementById(`typing-${username}`);
            if (typingDiv) typingDiv.remove();
        }
        
        // Typing indicator
        document.getElementById('messageInput').addEventListener('input', () => {
            if (!currentChannel) return;
            
            ws.send(JSON.stringify({
                type: 'typing_start',
                channel_id: currentChannel
            }));
            
            clearTimeout(typingTimeout);
            typingTimeout = setTimeout(stopTyping, 1000);
        });
        
        function stopTyping() {
            if (!currentChannel) return;
            ws.send(JSON.stringify({
                type: 'typing_stop',
                channel_id: currentChannel
            }));
        }
        
        // Ping/pong for latency
        setInterval(() => {
            if (ws && ws.readyState === WebSocket.OPEN) {
                ws.send(JSON.stringify({
                    type: 'ping',
                    timestamp: Date.now() / 1000
                }));
            }
        }, 5000);
    </script>
</body>
</html>
```

---

### 3.4 Chat Benchmark Scenarios

**Scenario File:** `benchmarks/scenarios/realtime/chat-app.yaml`

```yaml
name: "WebSocket Chat Application Benchmark"
description: "Production-scale chat with 100-1000 concurrent users"
category: "realtime-chat"

test_scenarios:
  light_load:
    concurrent_users: 100
    messages_per_user: 10
    channels: 5
    duration: 60s
    expected_metrics:
      - avg_latency: "<50ms"
      - p95_latency: "<100ms"
      - messages_per_second: ">150"
      - connection_success_rate: ">99%"
    
  medium_load:
    concurrent_users: 500
    messages_per_user: 20
    channels: 20
    duration: 120s
    expected_metrics:
      - avg_latency: "<100ms"
      - p95_latency: "<200ms"
      - messages_per_second: ">800"
      - connection_success_rate: ">98%"
    
  production_load:
    concurrent_users: 1000
    messages_per_user: 30
    channels: 50
    duration: 180s
    expected_metrics:
      - avg_latency: "<150ms"
      - p95_latency: "<300ms"
      - messages_per_second: ">1500"
      - connection_success_rate: ">95%"

operations:
  - name: "connect"
    weight: 1
    description: "Establish WebSocket connection"
    
  - name: "auth"
    weight: 1
    description: "Authenticate user"
    
  - name: "join_channel"
    weight: 1
    description: "Join a chat channel"
    
  - name: "send_message"
    weight: 70
    description: "Send chat message"
    
  - name: "typing_indicator"
    weight: 20
    description: "Send typing start/stop"
    
  - name: "ping"
    weight: 7
    description: "Ping for latency measurement"

runtimes:
  openswoole:
    expected_winner: true
    reason: "Native WebSocket, coroutines, connection pool"
    
  reactphp:
    expected_performance: "Good"
    reason: "Event loop, non-blocking I/O"
    
  frankenphp:
    expected_performance: "Fair"
    reason: "Worker mode but limited WebSocket support"
    
  phpfpm:
    expected_performance: "N/A"
    reason: "Cannot handle WebSocket connections"

metrics_collection:
  - connection_time
  - message_latency (send → receive)
  - broadcast_latency (1 → N users)
  - memory_per_connection
  - cpu_usage
  - database_query_time
  - presence_update_time
```

---

## 4. Benchmarking Tools Integration

### 4.1 wrk (Primary Tool)

**Already implemented in v1** - HTTP load testing

**Usage:**
```bash
wrk -t4 -c100 -d30s --latency http://localhost:8081/api/benchmark
```

---

### 4.2 Locust Integration

**Installation:**

```txt
# requirements.txt

locust==2.17.0
```

**Locust File:** `benchmarks/locust/database_scenarios.py`

```python
#!/usr/bin/env python3
"""
Locust scenarios for database benchmarks
"""

from locust import HttpUser, task, between, events
import random
import json
import time

class DatabaseUser(HttpUser):
    wait_time = between(0.5, 2.0)
    host = "http://localhost:8081"
    
    def on_start(self):
        """Called when a simulated user starts"""
        self.user_id = random.randint(1, 100000)
    
    @task(30)  # 30% weight - simple queries
    def simple_query_user(self):
        """Simple SELECT by ID"""
        with self.client.get(
            f"/database/user/{self.user_id}",
            catch_response=True,
            name="/database/user/[id]"
        ) as response:
            if response.status_code == 200:
                data = response.json()
                if 'id' in data:
                    response.success()
                else:
                    response.failure("Missing id in response")
            else:
                response.failure(f"Got status {response.status_code}")
    
    @task(25)  # 25% weight - medium queries
    def medium_query_posts(self):
        """User with posts (2 joins)"""
        with self.client.get(
            f"/database/user/{self.user_id}/posts",
            catch_response=True,
            name="/database/user/[id]/posts"
        ) as response:
            if response.status_code == 200:
                data = response.json()
                response.success()
    
    @task(15)  # 15% weight - complex queries
    def complex_query_dashboard(self):
        """Complex dashboard query"""
        with self.client.get(
            "/database/dashboard/stats",
            catch_response=True
        ) as response:
            if response.status_code == 200:
                response.success()
    
    @task(20)  # 20% weight - writes
    def write_create_post(self):
        """Create new post"""
        with self.client.post(
            "/database/posts",
            json={
                "user_id": self.user_id,
                "title": f"Benchmark Post {random.randint(1, 999999)}",
                "body": "Lorem ipsum " * 50,
            },
            catch_response=True,
            name="/database/posts [POST]"
        ) as response:
            if response.status_code in [200, 201]:
                response.success()
    
    @task(10)  # 10% weight - pooling test
    def connection_pool_stress(self):
        """Rapid-fire queries to stress connection pool"""
        for i in range(5):
            self.client.get(f"/database/user/{random.randint(1, 100000)}")
            time.sleep(0.01)  # 10ms between queries

@events.test_start.add_listener
def on_test_start(environment, **kwargs):
    print("🚀 Starting Locust benchmark...")
    print(f"Target: {environment.host}")

@events.test_stop.add_listener
def on_test_stop(environment, **kwargs):
    print("🏁 Locust benchmark complete")
    stats = environment.stats.total
    print(f"Total requests: {stats.num_requests}")
    print(f"Failures: {stats.num_failures}")
    print(f"RPS: {stats.total_rps:.2f}")
    print(f"Avg response time: {stats.avg_response_time:.2f}ms")
    print(f"P95: {stats.get_response_time_percentile(0.95):.2f}ms")
```

**Locust for ORM N+1:**

```python
# benchmarks/locust/orm_n_plus_one.py

from locust import HttpUser, task, between, events
import json

class OrmUser(HttpUser):
    wait_time = between(1, 3)
    host = "http://localhost:8081"
    
    @task(1)
    def lazy_loading(self):
        """Trigger N+1 problem"""
        with self.client.get(
            "/orm/users/lazy?limit=50",
            name="ORM Lazy (N+1)",
            catch_response=True
        ) as response:
            if response.status_code == 200:
                data = response.json()
                # Verify we got query_count
                if 'query_count' in data:
                    if data['query_count'] > 2:
                        # Expected - this is N+1
                        response.success()
                        # Record custom metric
                        events.request.fire(
                            request_type="N+1",
                            name="Query Count",
                            response_time=data['query_count'],
                            response_length=0,
                            exception=None,
                            context={}
                        )
    
    @task(1)
    def eager_loading(self):
        """Optimized eager loading"""
        with self.client.get(
            "/orm/users/eager?limit=50",
            name="ORM Eager",
            catch_response=True
        ) as response:
            if response.status_code == 200:
                data = response.json()
                if 'query_count' in data:
                    if data['query_count'] <= 3:
                        # Expected - should be ~2 queries
                        response.success()
```

**Running Locust:**

```bash
# Web UI mode
locust -f benchmarks/locust/database_scenarios.py --host=http://localhost:8081

# Headless mode
locust -f benchmarks/locust/database_scenarios.py \
    --host=http://localhost:8081 \
    --users=100 \
    --spawn-rate=10 \
    --run-time=60s \
    --headless
```

---

### 4.3 k6 Integration

**Installation:**

```bash
brew install k6  # macOS
# or download from https://k6.io/
```

**k6 Script:** `benchmarks/k6/database-benchmark.js`

```javascript
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Trend, Counter } from 'k6/metrics';

// Custom metrics
const querySuccessRate = new Rate('query_success');
const queryDuration = new Trend('query_duration');
const queriesPerSecond = new Counter('queries');

// Test configuration
export const options = {
    stages: [
        { duration: '30s', target: 50 },   // Ramp up to 50 users
        { duration: '60s', target: 100 },  // Ramp up to 100 users
        { duration: '60s', target: 100 },  // Stay at 100 users
        { duration: '30s', target: 0 },    // Ramp down
    ],
    thresholds: {
        http_req_duration: ['p(95)<500'],  // 95% of requests < 500ms
        'query_success': ['rate>0.95'],     // 95% success rate
    },
};

const BASE_URL = __ENV.BASE_URL || 'http://localhost:8081';

export default function() {
    // Random user ID
    const userId = Math.floor(Math.random() * 100000) + 1;
    
    // Simple query
    let response = http.get(`${BASE_URL}/database/user/${userId}`);
    check(response, {
        'simple query status 200': (r) => r.status === 200,
        'simple query has id': (r) => JSON.parse(r.body).id !== undefined,
    });
    querySuccessRate.add(response.status === 200);
    queryDuration.add(response.timings.duration);
    queriesPerSecond.add(1);
    
    sleep(0.5);
    
    // Medium complexity query
    response = http.get(`${BASE_URL}/database/user/${userId}/posts`);
    check(response, {
        'medium query status 200': (r) => r.status === 200,
    });
    querySuccessRate.add(response.status === 200);
    queryDuration.add(response.timings.duration);
    queriesPerSecond.add(1);
    
    sleep(0.5);
    
    // Write operation
    const postData = JSON.stringify({
        user_id: userId,
        title: `Benchmark Post ${Date.now()}`,
        body: 'Lorem ipsum '.repeat(50),
    });
    
    response = http.post(`${BASE_URL}/database/posts`, postData, {
        headers: { 'Content-Type': 'application/json' },
    });
    check(response, {
        'post created': (r) => r.status === 200 || r.status === 201,
    });
    querySuccessRate.add(response.status === 200 || response.status === 201);
    queriesPerSecond.add(1);
    
    sleep(1);
}

export function handleSummary(data) {
    return {
        'benchmarks/results/k6/summary.json': JSON.stringify(data),
        stdout: textSummary(data, { indent: ' ', enableColors: true }),
    };
}

function textSummary(data, opts) {
    const { indent = '', enableColors = false } = opts;
    
    const summary = `
${indent}Checks...............: ${data.metrics.checks.values.passes} passed
${indent}HTTP req duration....: avg=${data.metrics.http_req_duration.values.avg.toFixed(2)}ms p95=${data.metrics.http_req_duration.values['p(95)'].toFixed(2)}ms
${indent}Query success........: ${(data.metrics.query_success.values.rate * 100).toFixed(2)}%
${indent}Queries/sec..........: ${(data.metrics.queries.values.count / (data.state.testRunDurationMs / 1000)).toFixed(2)}
    `.trim();
    
    return summary;
}
```

**k6 for ORM N+1:**

```javascript
// benchmarks/k6/orm-n-plus-one.js

import http from 'k6/http';
import { check } from 'k6';
import { Trend } from 'k6/metrics';

const lazyQueryCount = new Trend('lazy_query_count');
const eagerQueryCount = new Trend('eager_query_count');

export const options = {
    vus: 10,
    duration: '30s',
};

const BASE_URL = __ENV.BASE_URL || 'http://localhost:8081';

export default function() {
    // Test lazy loading (N+1 problem)
    let response = http.get(`${BASE_URL}/orm/users/lazy?limit=50`);
    check(response, {
        'lazy status 200': (r) => r.status === 200,
    });
    
    if (response.status === 200) {
        const data = JSON.parse(response.body);
        lazyQueryCount.add(data.query_count || 0);
    }
    
    // Test eager loading (optimized)
    response = http.get(`${BASE_URL}/orm/users/eager?limit=50`);
    check(response, {
        'eager status 200': (r) => r.status === 200,
    });
    
    if (response.status === 200) {
        const data = JSON.parse(response.body);
        eagerQueryCount.add(data.query_count || 0);
    }
}
```

**Running k6:**

```bash
k6 run benchmarks/k6/database-benchmark.js

# With custom URL
k6 run benchmarks/k6/database-benchmark.js --env BASE_URL=http://localhost:8082

# With custom duration
k6 run benchmarks/k6/database-benchmark.js --duration=120s --vus=50
```

---

### 4.4 Tool Comparison Matrix

| Feature | wrk | Locust | k6 |
|---------|-----|--------|-----|
| **Language** | C | Python | Go + JavaScript |
| **Ease of Use** | Simple CLI | Python code | JavaScript |
| **Scenarios** | Limited | Flexible | Very flexible |
| **Metrics** | Basic | Extensive | Extensive |
| **Distributed** | ❌ | ✅ | ✅ (cloud) |
| **Real-time UI** | ❌ | ✅ | ❌ |
| **Custom Logic** | ❌ | ✅ | ✅ |
| **Performance** | Fastest | Good | Very good |
| **Best For** | Simple HTTP | Complex scenarios | Modern APIs |

**Usage Strategy:**
- **wrk**: Quick HTTP benchmarks, baseline measurements
- **Locust**: Database scenarios, ORM testing, complex workflows
- **k6**: API testing, staged load, trend analysis

---

## 5. Profiling with XDebug

### 5.1 XDebug Installation

**Dockerfile Addition:**

```dockerfile
# Add to all runtime Dockerfiles

RUN pecl install xdebug-3.3.1 && \
    docker-php-ext-enable xdebug

# XDebug configuration
RUN echo "xdebug.mode=profile" >> /usr/local/etc/php/conf.d/xdebug.ini && \
    echo "xdebug.output_dir=/tmp/xdebug" >> /usr/local/etc/php/conf.d/xdebug.ini && \
    echo "xdebug.profiler_output_name=cachegrind.out.%t.%p" >> /usr/local/etc/php/conf.d/xdebug.ini && \
    echo "xdebug.start_with_request=trigger" >> /usr/local/etc/php/conf.d/xdebug.ini && \
    echo "xdebug.trigger_value=benchmark_secret" >> /usr/local/etc/php/conf.d/xdebug.ini

RUN mkdir -p /tmp/xdebug && chmod 777 /tmp/xdebug
```

### 5.2 Profiling Trigger

**HTTP Header Method:**

```bash
# Trigger profiling with header
curl -H "XDEBUG_TRIGGER: benchmark_secret" http://localhost:8081/orm/users/lazy?limit=50

# Or with cookie
curl -b "XDEBUG_TRIGGER=benchmark_secret" http://localhost:8081/orm/users/lazy?limit=50
```

**Locust with XDebug:**

```python
# benchmarks/locust/profiled_scenarios.py

from locust import HttpUser, task, between

class ProfiledUser(HttpUser):
    wait_time = between(2, 5)
    host = "http://localhost:8081"
    
    def on_start(self):
        # Enable profiling for this user's requests
        self.client.cookies.set('XDEBUG_TRIGGER', 'benchmark_secret')
    
    @task
    def profile_n_plus_one(self):
        """Profile N+1 query problem"""
        self.client.get("/orm/users/lazy?limit=50")
    
    @task
    def profile_eager_loading(self):
        """Profile optimized eager loading"""
        self.client.get("/orm/users/eager?limit=50")
```

### 5.3 Profile Analysis

**Cachegrind Files:**

```bash
# List profile files
docker exec bench-frankenphp ls -lh /tmp/xdebug/

# Copy to host
docker cp bench-frankenphp:/tmp/xdebug/. benchmarks/results/xdebug/

# Analyze with KCachegrind (GUI)
kcachegrind benchmarks/results/xdebug/cachegrind.out.12345.67890

# Analyze with webgrind (web-based)
# http://localhost:8080
```

**Automated Profile Analysis Script:**

```python
# benchmarks/scripts/analyze_xdebug_profile.py

#!/usr/bin/env python3
"""
Analyze XDebug cachegrind files and generate report
"""

import re
import glob
from pathlib import Path
from typing import Dict, List

class XDebugProfileAnalyzer:
    def __init__(self, profile_dir: str):
        self.profile_dir = Path(profile_dir)
        
    def analyze_file(self, filepath: Path) -> Dict:
        """Parse cachegrind file"""
        with open(filepath) as f:
            content = f.read()
        
        # Extract summary data
        summary = {
            'file': filepath.name,
            'total_time': 0,
            'function_calls': [],
        }
        
        # Parse function calls (simplified)
        # In reality, use a proper parser like callgrind_annotate
        
        return summary
    
    def find_hotspots(self, profile_data: Dict, top_n: int = 10) -> List:
        """Identify performance hotspots"""
        # Sort functions by inclusive time
        sorted_funcs = sorted(
            profile_data['function_calls'],
            key=lambda x: x['inclusive_time'],
            reverse=True
        )
        
        return sorted_funcs[:top_n]
    
    def compare_profiles(self, lazy_profile: Dict, eager_profile: Dict):
        """Compare N+1 vs eager loading profiles"""
        comparison = {
            'lazy_total_time': lazy_profile['total_time'],
            'eager_total_time': eager_profile['total_time'],
            'improvement_percent': 0,
        }
        
        if lazy_profile['total_time'] > 0:
            comparison['improvement_percent'] = (
                (lazy_profile['total_time'] - eager_profile['total_time']) /
                lazy_profile['total_time'] * 100
            )
        
        return comparison
```

**Profile Report Integration:**

```markdown
# XDebug Profile Report

## N+1 Problem Analysis

### Lazy Loading (N+1)
- Total time: 1,234.56 ms
- Database queries: 51
- Top hotspots:
  1. `PDO::query()` - 800ms (64.8%)
  2. `User::getPosts()` - 750ms (60.7%)
  3. `Doctrine\ORM\EntityManager::find()` - 450ms (36.4%)

### Eager Loading (Optimized)
- Total time: 156.78 ms
- Database queries: 2
- Top hotspots:
  1. `PDO::query()` - 120ms (76.5%)
  2. `Doctrine\ORM\Query::getResult()` - 100ms (63.8%)

### Improvement
- **87.3% faster** (1,077.78 ms saved)
- **96% fewer queries** (49 queries eliminated)
```

---

## 6. Complete Benchmark Scenarios

*This section consolidates all scenario definitions*

### 6.1 Scenario Directory Structure

```
benchmarks/scenarios/
├── pure-php/
│   ├── cpu.yaml
│   ├── memory.yaml
│   ├── io.yaml
│   ├── json.yaml
│   └── mixed.yaml
│
├── database/
│   ├── simple-queries.yaml
│   ├── medium-queries.yaml
│   ├── complex-queries.yaml
│   ├── read-heavy.yaml
│   ├── write-heavy.yaml
│   └── connection-pooling.yaml
│
├── orm/
│   ├── n-plus-one.yaml
│   ├── doctrine-overhead.yaml
│   └── eloquent-overhead.yaml
│
├── framework/
│   ├── symfony-core.yaml
│   ├── laravel-features.yaml
│   ├── api-platform.yaml
│   └── routing-overhead.yaml
│
└── realtime/
    ├── chat-app.yaml
    ├── websocket-echo.yaml
    └── sse-stream.yaml
```

---

## 7. Implementation Details

### 7.1 Makefile Updates

```makefile
.PHONY: bench-db bench-orm bench-realtime bench-profile

# Database benchmarks
bench-db-simple:
	@echo "Running simple database queries..."
	wrk -t4 -c50 -d30s http://localhost:8081/database/user/1
	k6 run benchmarks/k6/database-simple.js

bench-db-complex:
	@echo "Running complex database queries..."
	locust -f benchmarks/locust/database_scenarios.py --headless --users=100 --run-time=60s

bench-db-pool:
	@echo "Testing connection pool sizes..."
	@for size in 5 10 20 50; do \
		echo "Pool size: $$size"; \
		DB_POOL_SIZE=$$size wrk -t4 -c100 -d30s http://localhost:8081/database/pooled; \
	done

# ORM benchmarks
bench-orm-n-plus-one:
	@echo "Testing N+1 problem..."
	locust -f benchmarks/locust/orm_n_plus_one.py --headless --users=20 --run-time=60s
	k6 run benchmarks/k6/orm-n-plus-one.js

bench-orm-profile:
	@echo "Profiling ORM with XDebug..."
	locust -f benchmarks/locust/profiled_scenarios.py --headless --users=5 --run-time=30s
	@python benchmarks/scripts/analyze_xdebug_profile.py

# Real-time benchmarks
bench-realtime-chat:
	@echo "Running WebSocket chat benchmark..."
	@python benchmarks/websocket/chat_load_test.py --users=500 --duration=120

# Full suite
bench-all-tools:
	@echo "Running comprehensive benchmarks with all tools..."
	@make bench-wrk
	@make bench-locust
	@make bench-k6
	@make bench-realtime
	@make report
```

---

## 8. Data Seeding Strategy

### 8.1 Comprehensive Seed Data

**File:** `docker/databases/mysql/init.sql`

```sql
-- Create database schema
CREATE DATABASE IF NOT EXISTS benchmark;
USE benchmark;

-- Users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    country VARCHAR(100),
    age INT,
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_country (country),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

-- Posts table
CREATE TABLE posts (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    category_id INT,
    title VARCHAR(255) NOT NULL,
    body TEXT,
    view_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_category (category_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

-- Comments table
CREATE TABLE comments (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    post_id BIGINT NOT NULL,
    user_id INT NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_post (post_id),
    INDEX idx_user (user_id)
) ENGINE=InnoDB;

-- Categories table
CREATE TABLE categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    parent_id INT NULL,
    name VARCHAR(100) UNIQUE NOT NULL,
    FOREIGN KEY (parent_id) REFERENCES categories(id),
    INDEX idx_parent (parent_id)
) ENGINE=InnoDB;

-- Tags table
CREATE TABLE tags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) UNIQUE NOT NULL
) ENGINE=InnoDB;

-- Post-Tag pivot table
CREATE TABLE post_tags (
    post_id BIGINT NOT NULL,
    tag_id INT NOT NULL,
    PRIMARY KEY (post_id, tag_id),
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
    FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Followers table (self-referential many-to-many)
CREATE TABLE followers (
    follower_id INT NOT NULL,
    following_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (follower_id, following_id),
    FOREIGN KEY (follower_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (following_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_following (following_id)
) ENGINE=InnoDB;

-- Likes table
CREATE TABLE likes (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    post_id BIGINT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_post (user_id, post_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Events table (for write-heavy benchmarks)
CREATE TABLE events (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    event_type VARCHAR(50) NOT NULL,
    data JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_type (event_type),
    INDEX idx_created (created_at)
) ENGINE=InnoDB;

-- ============================================
-- SEED DATA
-- ============================================

-- Seed categories
INSERT INTO categories (name, parent_id) VALUES
('Technology', NULL),
('Programming', 1),
('Web Development', 2),
('Mobile Development', 2),
('Science', NULL),
('Physics', 5),
('Biology', 5),
('Arts', NULL),
('Music', 8),
('Painting', 8);

-- Seed tags
INSERT INTO tags (name) VALUES
('php'), ('javascript'), ('python'), ('performance'),
('database'), ('mysql'), ('postgresql'), ('redis'),
('docker'), ('kubernetes'), ('aws'), ('benchmark'),
('tutorial'), ('guide'), ('news'), ('discussion');

-- Seed users (100,000)
DELIMITER $$
CREATE PROCEDURE seed_users()
BEGIN
    DECLARE i INT DEFAULT 1;
    DECLARE countries TEXT DEFAULT 'USA,UK,Germany,France,Japan,Canada,Australia,Brazil,India,China';
    DECLARE country VARCHAR(50);
    
    WHILE i <= 100000 DO
        SET country = SUBSTRING_INDEX(SUBSTRING_INDEX(countries, ',', FLOOR(1 + RAND() * 10)), ',', -1);
        
        INSERT INTO users (username, name, email, country, age, last_login) VALUES (
            CONCAT('user', i),
            CONCAT('User ', i),
            CONCAT('user', i, '@benchmark.test'),
            country,
            FLOOR(18 + RAND() * 50),
            DATE_SUB(NOW(), INTERVAL FLOOR(RAND() * 365) DAY)
        );
        
        IF i % 1000 = 0 THEN
            COMMIT;
        END IF;
        
        SET i = i + 1;
    END WHILE;
    COMMIT;
END$$
DELIMITER ;

CALL seed_users();
DROP PROCEDURE seed_users;

-- Seed posts (500,000) with category assignments
INSERT INTO posts (user_id, category_id, title, body, view_count, created_at)
SELECT 
    FLOOR(1 + RAND() * 100000) as user_id,
    FLOOR(1 + RAND() * 10) as category_id,
    CONCAT('Post Title #', seq) as title,
    CONCAT('Lorem ipsum dolor sit amet, consectetur adipiscing elit. ', REPEAT('Content ', FLOOR(50 + RAND() * 200))) as body,
    FLOOR(RAND() * 10000) as view_count,
    DATE_SUB(NOW(), INTERVAL FLOOR(RAND() * 365) DAY) as created_at
FROM (
    SELECT (@row := @row + 1) as seq 
    FROM information_schema.columns t1,
         information_schema.columns t2,
         (SELECT @row:=0) r
    LIMIT 500000
) x;

-- Seed comments (2,000,000)
INSERT INTO comments (post_id, user_id, body)
SELECT 
    FLOOR(1 + RAND() * 500000),
    FLOOR(1 + RAND() * 100000),
    CONCAT('Comment text ', REPEAT('blah ', FLOOR(5 + RAND() * 20)))
FROM (
    SELECT (@row := @row + 1) as seq 
    FROM information_schema.columns t1,
         information_schema.columns t2,
         (SELECT @row:=0) r
    LIMIT 2000000
) x;

-- Seed post_tags (random associations)
INSERT INTO post_tags (post_id, tag_id)
SELECT DISTINCT
    FLOOR(1 + RAND() * 500000),
    FLOOR(1 + RAND() * 16)
FROM (
    SELECT (@row := @row + 1) as seq 
    FROM information_schema.columns t1,
         (SELECT @row:=0) r
    LIMIT 1000000
) x;

-- Seed followers (social graph)
INSERT INTO followers (follower_id, following_id)
SELECT DISTINCT
    FLOOR(1 + RAND() * 100000),
    FLOOR(1 + RAND() * 100000)
FROM (
    SELECT (@row := @row + 1) as seq 
    FROM information_schema.columns t1,
         (SELECT @row:=0) r
    LIMIT 500000
) x
WHERE follower_id != following_id;

-- Seed likes
INSERT INTO likes (user_id, post_id)
SELECT DISTINCT
    FLOOR(1 + RAND() * 100000),
    FLOOR(1 + RAND() * 500000)
FROM (
    SELECT (@row := @row + 1) as seq 
    FROM information_schema.columns t1,
         (SELECT @row:=0) r
    LIMIT 1000000
) x;

-- Seed events (for write-heavy tests)
INSERT INTO events (user_id, event_type, data)
SELECT 
    FLOOR(1 + RAND() * 100000),
    ELT(FLOOR(1 + RAND() * 5), 'page_view', 'click', 'purchase', 'login', 'logout'),
    JSON_OBJECT('random_data', FLOOR(RAND() * 1000))
FROM (
    SELECT (@row := @row + 1) as seq 
    FROM information_schema.columns t1,
         information_schema.columns t2,
         (SELECT @row:=0) r
    LIMIT 10000000
) x;

-- Optimize tables
ANALYZE TABLE users, posts, comments, categories, tags, post_tags, followers, likes, events;

-- Show statistics
SELECT 
    'users' as table_name, COUNT(*) as row_count FROM users
UNION ALL
SELECT 'posts', COUNT(*) FROM posts
UNION ALL
SELECT 'comments', COUNT(*) FROM comments
UNION ALL
SELECT 'categories', COUNT(*) FROM categories
UNION ALL
SELECT 'tags', COUNT(*) FROM tags
UNION ALL
SELECT 'post_tags', COUNT(*) FROM post_tags
UNION ALL
SELECT 'followers', COUNT(*) FROM followers
UNION ALL
SELECT 'likes', COUNT(*) FROM likes
UNION ALL
SELECT 'events', COUNT(*) FROM events;
```

---

## 9. Metrics Collection

*(Already covered in detail in v2.0 spec)*

**Enhanced Metrics:**
- XDebug profiling data
- Locust custom metrics
- k6 custom metrics
- WebSocket connection metrics

---

## 10. Reporting System

### 10.1 Enhanced Markdown Report

**Updates to include:**
- Locust results
- k6 results
- XDebug profile analysis
- WebSocket chat metrics
- Comparison across all 3 tools

---

## 11. Development Workflow

### 11.1 Recommended Iteration Cycle

**Phase 1: Foundation (Weeks 1-2)**
- Pure PHP app with all database scenarios
- wrk baseline benchmarks
- MySQL/PostgreSQL/Redis setup
- Basic reporting

**Phase 2: Multi-Tool (Week 3)**
- Locust integration
- k6 integration
- Comparison reports

**Phase 3: Database Deep Dive (Weeks 4-5)**
- All query complexity levels
- Read-heavy vs write-heavy
- Connection pooling tests
- XDebug profiling

**Phase 4: ORM (Weeks 6-7)**
- Symfony + Doctrine
- Laravel + Eloquent
- N+1 problem demonstrations
- Eager loading optimizations

**Phase 5: Real-Time (Weeks 8-9)**
- OpenSwoole WebSocket chat
- ReactPHP WebSocket
- Load testing chat scenarios

**Phase 6: Frameworks (Weeks 10-14)**
- Symfony full implementation
- Laravel full implementation
- API Platform REST + GraphQL

**Phase 7: Polish (Weeks 15-16)**
- Multi-architecture builds
- Comprehensive reporting
- Documentation
- Troubleshooting guides

---

## Appendix: Quick Reference

### Commands

```bash
# Build everything
make build-multiarch

# Start specific app type
APP_TYPE=symfony make up

# Run database benchmarks
make bench-db-simple
make bench-db-complex

# Run with specific tool
wrk -t4 -c100 -d30s http://localhost:8081/endpoint
locust -f benchmarks/locust/scenario.py --headless
k6 run benchmarks/k6/scenario.js

# Profile with XDebug
curl -H "XDEBUG_TRIGGER: benchmark_secret" http://localhost:8081/orm/users/lazy?limit=50

# Generate reports
make report

# Clean everything
make clean
```

---

**END OF SPECIFICATION v2.1 - IMPLEMENTATION READY**
