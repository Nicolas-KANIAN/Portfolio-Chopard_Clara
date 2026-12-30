<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\AdminBruteForceGuard;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:security:ip-unban',
    description: 'Débloque immédiatement une adresse IP bannie sur /admin.',
)]
final class SecurityIpUnbanCommand extends Command
{
    public function __construct(
        private readonly AdminBruteForceGuard $guard,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('ip', InputArgument::REQUIRED, 'Adresse IP à débloquer (IPv4 ou IPv6).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $ip = $this->guard->normalizeIp((string) $input->getArgument('ip'));
        $existed = $this->guard->unban($ip);

        if ($existed) {
            $io->success(sprintf('L’adresse IP %s a été débloquée et son compteur réinitialisé.', $ip));
        } else {
            $io->info(sprintf('Aucun blocage actif trouvé pour l’adresse IP %s.', $ip));
        }

        return Command::SUCCESS;
    }
}
