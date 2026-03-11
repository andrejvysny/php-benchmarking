<?php

declare(strict_types=1);

require_once __DIR__ . '/BaseSeeder.php';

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

        $stmt = $this->pdo->query('SELECT MIN(id) as min_id, MAX(id) as max_id FROM users');
        $userRange = $stmt->fetch();
        $minUserId = (int)$userRange['min_id'];
        $maxUserId = (int)$userRange['max_id'];

        $currentCount = $this->getTableCount('followers');
        
        if ($currentCount >= $this->targetCount) {
            echo "Already seeded ({$currentCount} records)\n";
            return;
        }

        echo "Current: {$currentCount}, Need: " . ($this->targetCount - $currentCount) . "\n";

        $this->processedCount = $currentCount;
        $remaining = $this->targetCount - $currentCount;
        
        $usedPairs = [];
        
        while ($remaining > 0) {
            $batchSize = min($this->batchSize, $remaining);
            $followers = [];
            
            for ($i = 0; $i < $batchSize; $i++) {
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
                    continue;
                }
            }
            
            $remaining -= count($followers);
            
            if (count($usedPairs) > 10000) {
                $usedPairs = [];
            }
        }

        echo "\nCompleted: " . number_format($this->getTableCount('followers')) . " relationships\n\n";
    }
}
