#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__ . '/seeding/BaseSeeder.php';
require_once __DIR__ . '/seeding/UsersSeeder.php';
require_once __DIR__ . '/seeding/PostsSeeder.php';
require_once __DIR__ . '/seeding/CommentsSeeder.php';
require_once __DIR__ . '/seeding/FollowersSeeder.php';

$fresh = in_array('--fresh', $argv, true);

echo "========================================\n";
echo " PHP Benchmarking Framework\n";
echo " Database Seeder v2.2\n";
if ($fresh) {
    echo " Mode: FRESH (truncating tables)\n";
}
echo "========================================\n\n";

$startTime = microtime(true);

if ($fresh) {
    echo "Truncating tables (FK-dependency order)...\n";
    $factory = new \App\Database\ConnectionFactory();
    $pdo = $factory->create();
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
    $tables = ['followers', 'comments', 'post_tags', 'likes', 'events', 'notifications', 'posts', 'users'];
    foreach ($tables as $table) {
        $pdo->exec("TRUNCATE TABLE {$table}");
        echo "  Truncated: {$table}\n";
    }
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    echo "\n";
}

$seeders = [
    new UsersSeeder(),
    new PostsSeeder(),
    new CommentsSeeder(),
    new FollowersSeeder(),
];

$totalSeeders = count($seeders);
$completed = 0;

foreach ($seeders as $seeder) {
    try {
        $seeder->run();
        $completed++;
    } catch (\Throwable $e) {
        echo "Error in {$seeder->getName()}: {$e->getMessage()}\n";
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
