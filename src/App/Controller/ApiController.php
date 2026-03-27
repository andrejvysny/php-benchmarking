<?php

declare(strict_types=1);

namespace App\Controller;

use App\Database\ConnectionFactory;
use App\Database\ConnectionPool;
use App\Http\Request;
use App\Http\Response;
use PDO;

class ApiController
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

    public function listUsers(Request $request): Response
    {
        $page = max(1, (int)$request->getQueryParam('page', 1));
        $perPage = min(100, max(1, (int)$request->getQueryParam('per_page', 20)));
        $country = $request->getQueryParam('country');
        $sort = $request->getQueryParam('sort', 'created_at');
        $order = strtoupper((string)$request->getQueryParam('order', 'desc')) === 'ASC' ? 'ASC' : 'DESC';

        $allowedSorts = ['id', 'name', 'email', 'country', 'created_at'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'created_at';
        }

        $offset = ($page - 1) * $perPage;

        $startTime = microtime(true);

        try {
            $result = $this->pool->execute(function (PDO $pdo) use ($country, $sort, $order, $perPage, $offset) {
                $where = '1=1';
                $params = [];

                if ($country !== null && $country !== '') {
                    $where .= ' AND country = ?';
                    $params[] = $country;
                }

                $countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM users WHERE {$where}");
                $countStmt->execute($params);
                $total = (int)($countStmt->fetch()['total'] ?? 0);

                $listParams = $params;
                $listParams[] = $perPage;
                $listParams[] = $offset;

                $stmt = $pdo->prepare(
                    "SELECT id, name, email, country, created_at FROM users WHERE {$where} ORDER BY {$sort} {$order} LIMIT ? OFFSET ?"
                );
                $stmt->execute($listParams);
                $users = $stmt->fetchAll();

                return ['total' => $total, 'users' => $users];
            });

            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'api/users',
                'operation' => 'paginated_list',
                'query_time_ms' => round($duration, 3),
                'page' => $page,
                'per_page' => $perPage,
                'total' => $result['total'],
                'total_pages' => (int)ceil($result['total'] / $perPage),
                'users' => $result['users'],
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('api/users', 'paginated_list', $e);
        }
    }

    public function getUserFeed(Request $request): Response
    {
        $userId = max(1, (int)$request->getQueryParam('userId', 1));

        $startTime = microtime(true);

        try {
            $result = $this->pool->execute(function (PDO $pdo) use ($userId) {
                $stmt = $pdo->prepare('SELECT id, name, email, country, created_at FROM users WHERE id = ?');
                $stmt->execute([$userId]);
                $user = $stmt->fetch();

                if ($user === false) {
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

                $stmt = $pdo->prepare('
                    SELECT
                        cm.id, cm.body, cm.created_at,
                        u.name as commenter_name,
                        p.title as post_title
                    FROM comments cm
                    INNER JOIN users u ON cm.user_id = u.id
                    INNER JOIN posts p ON cm.post_id = p.id
                    WHERE p.user_id = ?
                    ORDER BY cm.created_at DESC
                    LIMIT 10
                ');
                $stmt->execute([$userId]);
                $recentComments = $stmt->fetchAll();

                return [
                    'user' => $user,
                    'posts' => $posts,
                    'recent_comments' => $recentComments,
                ];
            });

            $duration = (microtime(true) - $startTime) * 1000;

            if ($result === null) {
                return Response::json([
                    'endpoint' => 'api/users/feed',
                    'operation' => 'feed_aggregation',
                    'found' => false,
                    'query_time_ms' => round($duration, 3),
                ], 404);
            }

            return Response::json([
                'endpoint' => 'api/users/feed',
                'operation' => 'feed_aggregation',
                'query_time_ms' => round($duration, 3),
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('api/users/feed', 'feed_aggregation', $e);
        }
    }

    public function createPost(Request $request): Response
    {
        $body = $request->getJsonBody() ?? [];
        $userId = (int)($body['userId'] ?? 0);
        $title = (string)($body['title'] ?? '');
        $postBody = (string)($body['body'] ?? '');
        $categoryId = isset($body['categoryId']) ? (int)$body['categoryId'] : null;

        $errors = [];

        $titleLen = strlen($title);
        if ($titleLen < 3 || $titleLen > 200) {
            $errors[] = 'title must be between 3 and 200 characters';
        }

        $bodyLen = strlen($postBody);
        if ($bodyLen < 10 || $bodyLen > 10000) {
            $errors[] = 'body must be between 10 and 10000 characters';
        }

        if ($userId < 1) {
            $errors[] = 'userId is required';
        }

        if (!empty($errors)) {
            return Response::json([
                'endpoint' => 'api/posts',
                'operation' => 'create_with_validation',
                'error' => 'Validation failed',
                'errors' => $errors,
            ], 400);
        }

        $startTime = microtime(true);

        try {
            $post = $this->pool->execute(function (PDO $pdo) use ($userId, $title, $postBody, $categoryId) {
                $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ?');
                $stmt->execute([$userId]);

                if ($stmt->fetch() === false) {
                    return null;
                }

                $stmt = $pdo->prepare(
                    'INSERT INTO posts (user_id, title, body, category_id, view_count) VALUES (?, ?, ?, ?, 0)'
                );
                $stmt->execute([$userId, $title, $postBody, $categoryId]);
                $postId = (int)$pdo->lastInsertId();

                $stmt = $pdo->prepare('
                    SELECT p.id, p.title, p.body, p.view_count, p.created_at, c.name as category_name
                    FROM posts p
                    LEFT JOIN categories c ON p.category_id = c.id
                    WHERE p.id = ?
                ');
                $stmt->execute([$postId]);
                return $stmt->fetch();
            });

            $duration = (microtime(true) - $startTime) * 1000;

            if ($post === null) {
                return Response::json([
                    'endpoint' => 'api/posts',
                    'operation' => 'create_with_validation',
                    'error' => 'User not found',
                    'query_time_ms' => round($duration, 3),
                ], 404);
            }

            return Response::json([
                'endpoint' => 'api/posts',
                'operation' => 'create_with_validation',
                'query_time_ms' => round($duration, 3),
                'post' => $post,
            ], 201);
        } catch (\Throwable $e) {
            return $this->errorResponse('api/posts', 'create_with_validation', $e);
        }
    }

    public function search(Request $request): Response
    {
        $q = (string)($request->getQueryParam('q') ?? '');
        $limit = min(100, max(1, (int)$request->getQueryParam('limit', 20)));

        if ($q === '') {
            return Response::json([
                'endpoint' => 'api/search',
                'operation' => 'combined_search',
                'error' => 'Query parameter q is required',
            ], 400);
        }

        $startTime = microtime(true);

        try {
            $results = $this->pool->execute(function (PDO $pdo) use ($q, $limit) {
                $like = '%' . $q . '%';

                $stmt = $pdo->prepare(
                    'SELECT id, name, email, country FROM users WHERE name LIKE ? LIMIT ?'
                );
                $stmt->execute([$like, $limit]);
                $users = $stmt->fetchAll();

                $stmt = $pdo->prepare(
                    'SELECT id, title, body, view_count, created_at FROM posts WHERE title LIKE ? OR body LIKE ? LIMIT ?'
                );
                $stmt->execute([$like, $like, $limit]);
                $posts = $stmt->fetchAll();

                $stmt = $pdo->prepare(
                    'SELECT id, body, created_at FROM comments WHERE body LIKE ? LIMIT ?'
                );
                $stmt->execute([$like, $limit]);
                $comments = $stmt->fetchAll();

                $combined = [];

                foreach ($users as $row) {
                    $combined[] = ['type' => 'user', 'data' => $row];
                }

                foreach ($posts as $row) {
                    $combined[] = ['type' => 'post', 'data' => $row];
                }

                foreach ($comments as $row) {
                    $combined[] = ['type' => 'comment', 'data' => $row];
                }

                return [
                    'results' => $combined,
                    'counts' => [
                        'users' => count($users),
                        'posts' => count($posts),
                        'comments' => count($comments),
                    ],
                ];
            });

            $duration = (microtime(true) - $startTime) * 1000;

            return Response::json([
                'endpoint' => 'api/search',
                'operation' => 'combined_search',
                'query_time_ms' => round($duration, 3),
                'query' => $q,
                'results' => $results['results'],
                'counts' => $results['counts'],
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('api/search', 'combined_search', $e);
        }
    }

    private function errorResponse(string $endpoint, string $operation, \Throwable $e): Response
    {
        $debug = (bool)(getenv('APP_DEBUG') ?: false);
        $data = [
            'endpoint' => $endpoint,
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
