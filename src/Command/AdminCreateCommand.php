<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\AdminUser;
use App\Repository\AdminUserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:admin:create',
    description: 'Crée ou met à jour un compte administrateur (ROLE_ADMIN) pour l’espace d’édition.',
)]
final class AdminCreateCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AdminUserRepository $adminUserRepository,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Adresse e-mail du compte administrateur.')
            ->addArgument('password', InputArgument::OPTIONAL, 'Mot de passe (saisie masquée si omis).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error('Adresse e-mail invalide.');

            return Command::FAILURE;
        }

        $plainPassword = $input->getArgument('password');
        if (!is_string($plainPassword) || $plainPassword === '') {
            $plainPassword = (string) $io->askHidden('Mot de passe administrateur (minimum 10 caractères)', static function (?string $value): string {
                $value = (string) $value;
                if (mb_strlen($value) < 10) {
                    throw new \RuntimeException('Le mot de passe doit contenir au moins 10 caractères.');
                }

                return $value;
            });
        } elseif (mb_strlen($plainPassword) < 10) {
            $io->error('Le mot de passe doit contenir au moins 10 caractères.');

            return Command::FAILURE;
        }

        $user = $this->adminUserRepository->findOneByEmail($email);
        $isNew = $user === null;
        if ($isNew) {
            $user = new AdminUser($email);
        }

        $user->setRoles(['ROLE_ADMIN']);
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success(sprintf(
            'Compte administrateur %s : %s (ROLE_ADMIN).',
            $isNew ? 'créé' : 'mis à jour',
            $user->getEmail()
        ));

        return Command::SUCCESS;
    }
}
