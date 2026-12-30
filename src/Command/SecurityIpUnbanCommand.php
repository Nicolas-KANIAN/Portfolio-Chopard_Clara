<?php

declare(strict_types=1);

namespace App\Command;

use App\Security\AdminLoginRateLimiter;
use App\Service\AdminBruteForceGuard;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:security:ip-unban',
    description: 'Débloque immédiatement une adresse IP bannie sur /admin (ban IP + rate limiter Symfony).',
)]
final class SecurityIpUnbanCommand extends Command
{
    public function __construct(
        private readonly AdminBruteForceGuard $guard,
        private readonly AdminLoginRateLimiter $loginRateLimiter,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('ip', InputArgument::REQUIRED, 'Adresse IP à débloquer (IPv4 ou IPv6).')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Adresse e-mail éventuelle pour réinitialiser aussi le compteur (IP, e-mail).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $ip = $this->guard->normalizeIp((string) $input->getArgument('ip'));
        $rawEmail = $input->getOption('email');
        $email = is_string($rawEmail) && trim($rawEmail) !== '' ? trim($rawEmail) : null;

        $existed = $this->guard->unban($ip);
        $this->loginRateLimiter->resetForIp($ip, $email);

        if ($email !== null) {
            $detail = sprintf('ban IP, limiteur global IP et limiteur local (%s) réinitialisés', $email);
        } else {
            $detail = 'ban IP et limiteur global IP réinitialisés';
        }

        if ($existed) {
            $io->success(sprintf('L’adresse IP %s a été débloquée (%s).', $ip, $detail));
        } else {
            $io->info(sprintf('Aucun blocage actif trouvé pour l’adresse IP %s (%s).', $ip, $detail));
        }

        if ($email === null) {
            $io->note('Si un compte précis reste temporairement bloqué par Symfony Security, relancez avec --email=<adresse>.');
        }

        return Command::SUCCESS;
    }
}
