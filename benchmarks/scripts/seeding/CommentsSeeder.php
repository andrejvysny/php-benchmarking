<?php

declare(strict_types=1);

require_once __DIR__ . '/BaseSeeder.php';

use Faker\Factory as FakerFactory;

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

        $stmt = $this->pdo->query('SELECT MIN(id) as min_id, MAX(id) as max_id FROM users');
        $userRange = $stmt->fetch();
        $minUserId = (int)$userRange['min_id'];
        $maxUserId = (int)$userRange['max_id'];

        $stmt = $this->pdo->query('SELECT MIN(id) as min_id, MAX(id) as max_id FROM posts');
        $postRange = $stmt->fetch();
        $minPostId = (int)$postRange['min_id'];
        $maxPostId = (int)$postRange['max_id'];

        $currentCount = $this->getTableCount('comments');
        
        if ($currentCount >= $this->targetCount) {
            echo "Already seeded ({$currentCount} records)\n";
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

        echo "\nCompleted: " . number_format($this->getTableCount('comments')) . " comments\n\n";
    }
}
