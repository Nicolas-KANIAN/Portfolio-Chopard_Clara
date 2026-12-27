<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ProjectSeeder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:portfolio:seed',
    description: 'Initialise de façon idempotente les projets, le parcours et les contenus éditables (compatible --no-dev).',
)]
final class PortfolioSeedCommand extends Command
{
    public function __construct(
        private readonly ProjectSeeder $projectSeeder,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'force',
            null,
            InputOption::VALUE_NONE,
            'Réinitialise aussi les projets, entrées du parcours et textes déjà enregistrés.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = (bool) $input->getOption('force');
        $stats = $this->projectSeeder->seed($force);

        $io->success(sprintf(
            'Portfolio synchronisé : %d projet(s) créé(s), %d mis à jour, %d conservé(s) (%d au total), %d entrée(s) parcours créée(s), %d bloc(s) de contenu créé(s).',
            $stats['created'],
            $stats['updated'],
            $stats['skipped'],
            $stats['total'],
            $stats['journeyCreated'],
            $stats['contentsCreated'],
        ));

        return Command::SUCCESS;
    }
}
