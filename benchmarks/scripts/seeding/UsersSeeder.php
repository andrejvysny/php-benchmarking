<?php

declare(strict_types=1);

require_once __DIR__ . '/BaseSeeder.php';

use Faker\Factory as FakerFactory;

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
            echo "Already seeded ({$currentCount} records)\n";
            return;
        }

        echo "Current: {$currentCount}, Need: " . ($this->targetCount - $currentCount) . "\n";

        $faker = FakerFactory::create();
        $faker->seed(12345);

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

        echo "\nCompleted: " . number_format($this->getTableCount('users')) . " users\n\n";
    }
}
