<?php

declare(strict_types=1);

namespace App\Controller;

use App\Database\ConnectionFactory;
use App\Database\ConnectionPool;
use App\Http\Request;
use App\Http\Response;
use PDO;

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
            
            $duration = (microtime(true) - $startTime) * 1000;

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

    public function simpleBatch(Request $request): Response
    {
        $count = (int)$request->getQueryParam('count', 10);
        $count = max(1, min($count, 100));
        
        $startTime = microtime(true);
        
        try {
            $results = $this->pool->execute(function (PDO $pdo) use ($count) {
                $operations = [];
                
                for ($i = 0; $i < $count; $i++) {
                    $userId = rand(1, 1000);
                    
                    $stmt = $pdo->prepare('SELECT id, name, email FROM users WHERE id = ?');
                    $stmt->execute([$userId]);
                    $user = $stmt->fetch();
                    
                    $operations[] = [
                        'query' => 'select_user',
                        'user_id' => $userId,
                        'found' => $user !== false,
                    ];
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

    public function getUserWithPosts(Request $request): Response
    {
        $userId = (int)$request->getQueryParam('userId', 1);
        
        $startTime = microtime(true);
        
        try {
            $result = $this->pool->execute(function (PDO $pdo) use ($userId) {
                $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
                $stmt->execute([$userId]);
                $user = $stmt->fetch();
                
                if (!$user) {
                    return null;
                }
                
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

    public function getRecentPosts(Request $request): Response
    {
        $limit = (int)$request->getQueryParam('limit', 50);
        $limit = max(1, min($limit, 200));
        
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

    public function getPostWithComments(Request $request): Response
    {
        $postId = (int)$request->getQueryParam('postId', 1);
        
        $startTime = microtime(true);
        
        try {
            $result = $this->pool->execute(function (PDO $pdo) use ($postId) {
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

    public function getUserActivityDashboard(Request $request): Response
    {
        $limit = (int)$request->getQueryParam('limit', 20);
        $limit = max(1, min($limit, 500));

        $startTime = microtime(true);

        try {
            $results = $this->pool->execute(function (PDO $pdo) use ($limit) {
                // CTE avoids correlated subquery — follower_counts computed once
                $stmt = $pdo->prepare('
                    WITH follower_counts AS (
                        SELECT following_id, COUNT(*) as cnt
                        FROM followers
                        GROUP BY following_id
                    )
                    SELECT
                        u.id,
                        u.name,
                        u.email,
                        u.country,
                        COUNT(DISTINCT p.id) as post_count,
                        COUNT(DISTINCT c.id) as comment_count,
                        AVG(p.view_count) as avg_post_views,
                        COALESCE(fc.cnt, 0) as follower_count
                    FROM users u
                    LEFT JOIN posts p ON u.id = p.user_id
                    LEFT JOIN comments c ON p.id = c.post_id
                    LEFT JOIN follower_counts fc ON u.id = fc.following_id
                    WHERE u.created_at > DATE_SUB(NOW(), INTERVAL 1 YEAR)
                    GROUP BY u.id, fc.cnt
                    HAVING post_count > 5
                    ORDER BY follower_count DESC
                    LIMIT ?
                ');
                $stmt->execute([$limit]);
                return $stmt->fetchAll();
            });
            
            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'database/complex/user-activity',
                'operation' => 'user_activity_dashboard',
                'query_time_ms' => round($duration, 3),
                'count' => count($results),
                'users' => $results,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('user_activity_dashboard', $e);
        }
    }

    public function getCteActiveUsers(Request $request): Response
    {
        $limit = (int)$request->getQueryParam('limit', 50);
        $limit = max(1, min($limit, 200));
        
        $startTime = microtime(true);
        
        try {
            $results = $this->pool->execute(function (PDO $pdo) use ($limit) {
                $stmt = $pdo->prepare('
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
                    )
                    SELECT * FROM active_users
                    ORDER BY post_count DESC
                    LIMIT ?
                ');
                $stmt->execute([$limit]);
                return $stmt->fetchAll();
            });
            
            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'database/complex/cte-active-users',
                'operation' => 'cte_query',
                'query_time_ms' => round($duration, 3),
                'count' => count($results),
                'users' => $results,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('cte_query', $e);
        }
    }

    public function getRecursiveCategoryTree(Request $request): Response
    {
        $startTime = microtime(true);
        
        try {
            $results = $this->pool->execute(function (PDO $pdo) {
                $stmt = $pdo->query('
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
                    SELECT * FROM category_tree ORDER BY depth, name
                ');
                return $stmt->fetchAll();
            });
            
            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'database/complex/category-tree',
                'operation' => 'recursive_cte',
                'query_time_ms' => round($duration, 3),
                'count' => count($results),
                'categories' => $results,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('recursive_cte', $e);
        }
    }

    public function readHeavyWorkload(Request $request): Response
    {
        $operations = (int)$request->getQueryParam('operations', 100);
        $operations = max(10, min($operations, 1000));
        
        $startTime = microtime(true);
        
        try {
            $results = $this->pool->execute(function (PDO $pdo) use ($operations) {
                $reads = 0;
                $writes = 0;
                $readResults = [];
                
                for ($i = 0; $i < $operations; $i++) {
                    $isRead = rand(1, 100) <= 80;
                    
                    if ($isRead) {
                        $opType = rand(1, 4);
                        switch ($opType) {
                            case 1:
                                $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
                                $stmt->execute([rand(1, 1000)]);
                                $stmt->fetch();
                                break;
                            case 2:
                                $stmt = $pdo->prepare('SELECT p.*, u.name FROM posts p INNER JOIN users u ON p.user_id = u.id ORDER BY p.created_at DESC LIMIT 20');
                                $stmt->execute();
                                $stmt->fetchAll();
                                break;
                            case 3:
                                $stmt = $pdo->prepare('SELECT COUNT(*) FROM posts WHERE user_id = ?');
                                $stmt->execute([rand(1, 1000)]);
                                $stmt->fetch();
                                break;
                            case 4:
                                $stmt = $pdo->prepare('SELECT * FROM posts WHERE id = ?');
                                $stmt->execute([rand(1, 10000)]);
                                $stmt->fetch();
                                break;
                        }
                        $reads++;
                    } else {
                        $opType = rand(1, 2);
                        switch ($opType) {
                            case 1:
                                $stmt = $pdo->prepare('UPDATE posts SET view_count = view_count + 1 WHERE id = ?');
                                $stmt->execute([rand(1, 10000)]);
                                break;
                            case 2:
                                $stmt = $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?');
                                $stmt->execute([rand(1, 1000)]);
                                break;
                        }
                        $writes++;
                    }
                }
                
                return [
                    'reads' => $reads,
                    'writes' => $writes,
                    'read_percentage' => round(($reads / $operations) * 100, 1),
                    'write_percentage' => round(($writes / $operations) * 100, 1),
                ];
            });
            
            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'database/workload/read-heavy',
                'operation' => 'read_heavy_80_20',
                'query_time_ms' => round($duration, 3),
                'total_operations' => $operations,
                'breakdown' => $results,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('read_heavy_workload', $e);
        }
    }

    public function writeHeavyWorkload(Request $request): Response
    {
        $operations = (int)$request->getQueryParam('operations', 100);
        $operations = max(10, min($operations, 1000));
        
        $startTime = microtime(true);
        
        try {
            $results = $this->pool->execute(function (PDO $pdo) use ($operations) {
                $reads = 0;
                $writes = 0;
                
                for ($i = 0; $i < $operations; $i++) {
                    $isRead = rand(1, 100) <= 30;
                    
                    if ($isRead) {
                        $opType = rand(1, 2);
                        switch ($opType) {
                            case 1:
                                $stmt = $pdo->prepare('SELECT * FROM events WHERE created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR) ORDER BY created_at DESC LIMIT 100');
                                $stmt->execute();
                                $stmt->fetchAll();
                                break;
                            case 2:
                                $stmt = $pdo->prepare('SELECT user_id, COUNT(*) as cnt FROM events WHERE user_id = ? GROUP BY user_id');
                                $stmt->execute([rand(1, 1000)]);
                                $stmt->fetch();
                                break;
                        }
                        $reads++;
                    } else {
                        $opType = rand(1, 3);
                        switch ($opType) {
                            case 1:
                                $stmt = $pdo->prepare('INSERT INTO events (user_id, event_type, data) VALUES (?, ?, ?)');
                                $stmt->execute([rand(1, 1000), 'benchmark_event', json_encode(['iteration' => $i])]);
                                break;
                            case 2:
                                $stmt = $pdo->prepare('INSERT INTO notifications (user_id, type, message) VALUES (?, ?, ?)');
                                $stmt->execute([rand(1, 1000), 'benchmark', 'Benchmark notification ' . $i]);
                                break;
                            case 3:
                                $stmt = $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?');
                                $stmt->execute([rand(1, 1000)]);
                                break;
                        }
                        $writes++;
                    }
                }
                
                return [
                    'reads' => $reads,
                    'writes' => $writes,
                    'read_percentage' => round(($reads / $operations) * 100, 1),
                    'write_percentage' => round(($writes / $operations) * 100, 1),
                ];
            });
            
            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'database/workload/write-heavy',
                'operation' => 'write_heavy_30_70',
                'query_time_ms' => round($duration, 3),
                'total_operations' => $operations,
                'breakdown' => $results,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('write_heavy_workload', $e);
        }
    }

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
     * Execute N independent queries in sequence, measure wall clock vs sum of individual times.
     * Tests overhead and potential for parallelism in different runtimes.
     */
    public function parallelQueries(Request $request): Response
    {
        $startTime = microtime(true);

        try {
            $queries = [];

            // Query 1: user count
            $q1Start = microtime(true);
            $count1 = $this->pool->execute(function (PDO $pdo) {
                $stmt = $pdo->query('SELECT COUNT(*) as cnt FROM users');
                return $stmt->fetch()['cnt'];
            });
            $queries[] = ['query' => 'user_count', 'result' => $count1, 'duration_ms' => round((microtime(true) - $q1Start) * 1000, 3)];

            // Query 2: recent posts
            $q2Start = microtime(true);
            $posts = $this->pool->execute(function (PDO $pdo) {
                $stmt = $pdo->query('SELECT id, title FROM posts ORDER BY created_at DESC LIMIT 5');
                return $stmt->fetchAll();
            });
            $queries[] = ['query' => 'recent_posts', 'result_count' => count($posts), 'duration_ms' => round((microtime(true) - $q2Start) * 1000, 3)];

            // Query 3: top countries
            $q3Start = microtime(true);
            $countries = $this->pool->execute(function (PDO $pdo) {
                $stmt = $pdo->query('SELECT country, COUNT(*) as cnt FROM users GROUP BY country ORDER BY cnt DESC LIMIT 5');
                return $stmt->fetchAll();
            });
            $queries[] = ['query' => 'top_countries', 'result_count' => count($countries), 'duration_ms' => round((microtime(true) - $q3Start) * 1000, 3)];

            // Query 4: comment stats
            $q4Start = microtime(true);
            $commentStats = $this->pool->execute(function (PDO $pdo) {
                $stmt = $pdo->query('SELECT COUNT(*) as cnt, MAX(created_at) as latest FROM comments');
                return $stmt->fetch();
            });
            $queries[] = ['query' => 'comment_stats', 'result' => $commentStats, 'duration_ms' => round((microtime(true) - $q4Start) * 1000, 3)];

            $totalDuration = (microtime(true) - $startTime) * 1000;
            $sumIndividual = array_sum(array_column($queries, 'duration_ms'));

            return Response::json([
                'endpoint' => 'database/parallel',
                'operation' => 'parallel_queries',
                'query_count' => count($queries),
                'total_duration_ms' => round($totalDuration, 3),
                'sum_individual_ms' => round($sumIndividual, 3),
                'parallelism_ratio' => $sumIndividual > 0 ? round($sumIndividual / $totalDuration, 2) : 1.0,
                'queries' => $queries,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('parallel_queries', $e);
        }
    }

    private function errorResponse(string $operation, \Throwable $e): Response
    {
        $debug = (bool)(getenv('APP_DEBUG') ?: false);
        $data = [
            'endpoint' => 'database',
            'operation' => $operation,
            'error' => 'Database error',
        ];
        if ($debug) {
            $data['message'] = $e->getMessage();
            $data['file'] = $e->getFile();
            $data['line'] = $e->getLine();
        }
        return Response::json($data, 500);
    }
}
