<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\ContactMessageRepository;

/**
 * Logique mutualisée de purge RGPD des messages de contact.
 * Utilisée à la fois par la commande CLI app:contact:purge et l'endpoint CRON sécurisé.
 */
final class ContactMessagePurger
{
    public const DEFAULT_MONTHS = 12;
    public const MIN_MONTHS = 1;
    public const MAX_MONTHS = 120;

    public function __construct(
        private readonly ContactMessageRepository $messageRepository,
    ) {
    }

    /**
     * @return array{dry_run: bool, months: int, cutoff: \DateTimeImmutable, count: int}
     */
    public function purge(int $months = self::DEFAULT_MONTHS, bool $dryRun = false): array
    {
        if ($months < self::MIN_MONTHS || $months > self::MAX_MONTHS) {
            throw new \InvalidArgumentException(sprintf(
                'La durée de conservation doit être comprise entre %d et %d mois.',
                self::MIN_MONTHS,
                self::MAX_MONTHS
            ));
        }

        $cutoff = new \DateTimeImmutable(sprintf('-%d months', $months));
        $count = $this->messageRepository->countOlderThan($cutoff);

        if ($dryRun || $count === 0) {
            return [
                'dry_run' => $dryRun,
                'months' => $months,
                'cutoff' => $cutoff,
                'count' => $count,
            ];
        }

        $deleted = $this->messageRepository->deleteOlderThan($cutoff);

        return [
            'dry_run' => false,
            'months' => $months,
            'cutoff' => $cutoff,
            'count' => $deleted,
        ];
    }
}
