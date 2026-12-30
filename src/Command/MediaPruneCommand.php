<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\MediaLibraryService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:media:prune',
    description: 'Liste (ou supprime avec --force) les images orphelines dans public/uploads/.',
)]
final class MediaPruneCommand extends Command
{
    public function __construct(
        private readonly MediaLibraryService $mediaLibrary,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simulation sans suppression (comportement par défaut).')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Supprime effectivement les images orphelines détectées.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = (bool) $input->getOption('force');
        $dryRun = (bool) $input->getOption('dry-run') || !$force;

        $orphans = $this->mediaLibrary->findOrphanedUploads();
        if ($orphans === []) {
            $io->success('Aucune image orpheline trouvée dans public/uploads/.');

            return Command::SUCCESS;
        }

        $totalBytes = 0;
        $rows = [];
        foreach ($orphans as $item) {
            $totalBytes += $item['sizeBytes'];
            $rows[] = [$item['path'], sprintf('%.1f Ko', $item['sizeBytes'] / 1024)];
        }

        $io->table(['Fichier orphelin', 'Poids'], $rows);
        $io->text(sprintf(
            '%d fichier(s) orphelin(s) détecté(s) · espace récupérable : %.1f Ko.',
            count($orphans),
            $totalBytes / 1024
        ));

        if ($dryRun) {
            $io->note('Mode simulation (--dry-run) : aucun fichier supprimé. Relancez avec --force pour nettoyer.');

            return Command::SUCCESS;
        }

        $deletedCount = 0;
        $freedBytes = 0;
        $errors = [];

        foreach ($orphans as $item) {
            if (@unlink($item['fullPath'])) {
                $deletedCount++;
                $freedBytes += $item['sizeBytes'];
            } else {
                $errors[] = $item['path'];
            }
        }

        $io->success(sprintf(
            '%d fichier(s) orphelin(s) supprimé(s) · %.1f Ko libérés.',
            $deletedCount,
            $freedBytes / 1024
        ));

        if ($errors !== []) {
            $io->warning('Impossible de supprimer : ' . implode(', ', $errors));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
