<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\ContactMessageRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:contact:purge',
    description: 'Purge les messages de contact plus anciens que la durée légale RGPD (12 mois par défaut).',
)]
final class ContactPurgeCommand extends Command
{
    public function __construct(
        private readonly ContactMessageRepository $messageRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('months', 'm', InputOption::VALUE_REQUIRED, 'Durée de conservation maximale en mois.', '12')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simule la purge sans supprimer aucun message.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $rawMonths = (string) $input->getOption('months');
        if (!ctype_digit($rawMonths) || (int) $rawMonths < 1) {
            $io->error('L’option --months doit être un entier supérieur ou égal à 1.');

            return Command::INVALID;
        }

        $months = (int) $rawMonths;
        $dryRun = (bool) $input->getOption('dry-run');
        $cutoff = new \DateTimeImmutable(sprintf('-%d months', $months));
        $count = $this->messageRepository->countOlderThan($cutoff);

        if ($count === 0) {
            $io->success(sprintf('Aucun message antérieur au %s à purger (%d mois).', $cutoff->format('d/m/Y'), $months));

            return Command::SUCCESS;
        }

        if ($dryRun) {
            $io->note(sprintf(
                '[DRY-RUN] %d message(s) antérieur(s) au %s seraient supprimé(s) (%d mois).',
                $count,
                $cutoff->format('d/m/Y'),
                $months
            ));

            return Command::SUCCESS;
        }

        $deleted = $this->messageRepository->deleteOlderThan($cutoff);
        $io->success(sprintf(
            '%d message(s) de contact antérieur(s) au %s supprimé(s) (conservation %d mois).',
            $deleted,
            $cutoff->format('d/m/Y'),
            $months
        ));

        return Command::SUCCESS;
    }
}
