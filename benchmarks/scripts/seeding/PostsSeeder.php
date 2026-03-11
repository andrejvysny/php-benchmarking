<?php

declare(strict_types=1);

require_once __DIR__ . '/BaseSeeder.php';

use Faker\Factory as FakerFactory;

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

        $stmt = $this->pdo->query('SELECT MIN(id) as min_id, MAX(id) as max_id FROM users');
        $userRange = $stmt->fetch();
        $minUserId = (int)$userRange['min_id'];
        $maxUserId = (int)$userRange['max_id'];

        $stmt = $this->pdo->query('SELECT id FROM categories');
        $categoryIds = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        if (empty($categoryIds)) {
            echo "No categories found. Please run schema initialization first.\n";
            return;
        }

        $currentCount = $this->getTableCount('posts');
        
        if ($currentCount >= $this->targetCount) {
            echo "Already seeded ({$currentCount} records)\n";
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

        echo "\nCompleted: " . number_format($this->getTableCount('posts')) . " posts\n\n";
    }
}
