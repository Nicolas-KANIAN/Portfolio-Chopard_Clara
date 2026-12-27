<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Service\ProjectSeeder;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

final class AppFixtures extends Fixture
{
    public function __construct(
        private readonly ProjectSeeder $projectSeeder,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->projectSeeder->seed();
    }
}
