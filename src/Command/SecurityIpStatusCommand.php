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
    name: 'app:security:ip-status',
    description: 'Affiche le statut de blocage brute-force d’une adresse IP sur /admin.',
)]
final class SecurityIpStatusCommand extends Command
{
    public function __construct(
        private readonly AdminBruteForceGuard $guard,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('ip', InputArgument::REQUIRED, 'Adresse IP à inspecter (IPv4 ou IPv6).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $ip = (string) $input->getArgument('ip');
        $status = $this->guard->getStatus($ip);

        $blockedUntil = $status['blockedUntil'] !== null
            ? (new \DateTimeImmutable())->setTimestamp($status['blockedUntil'])->format('d/m/Y H:i:s')
            : 'Aucun';
        $lastFailure = $status['lastFailureAt'] !== null
            ? (new \DateTimeImmutable())->setTimestamp($status['lastFailureAt'])->format('d/m/Y H:i:s')
            : 'Aucun';

        $io->title('Statut anti brute-force (/admin/connexion)');
        $io->table(
            ['Champ', 'Valeur'],
            [
                ['IP', $status['ip']],
                ['Statut', $status['blocked'] ? 'BLOQUÉE' : 'Autorisée'],
                ['Échecs cumulés', (string) $status['failures']],
                ['Retry-After', $status['retryAfter'] > 0 ? $status['retryAfter'] . ' s' : '0 s'],
                ['Fin de blocage', $blockedUntil],
                ['Dernier échec', $lastFailure],
            ]
        );

        return Command::SUCCESS;
    }
}
