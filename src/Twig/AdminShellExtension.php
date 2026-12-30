<?php

declare(strict_types=1);

namespace App\Twig;

use App\EventSubscriber\AdminSessionTimeoutSubscriber;
use App\Repository\ContactMessageRepository;
use App\Repository\JourneyEntryRepository;
use App\Repository\ProjectRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Expose les données globales légères du shell d'administration
 * (compteur de messages non lus et listes rapides pour Ctrl+K)
 * de manière paresseuse afin de n'exécuter aucune requête SQL sur le site public.
 */
final class AdminShellExtension extends AbstractExtension implements ResetInterface
{
    private ?int $unreadCountCache = null;

    /** @var list<array{id: int|null, title: string}>|null */
    private ?array $projectsQuickListCache = null;

    /** @var list<array{id: int|null, title: string}>|null */
    private ?array $journeyQuickListCache = null;

    public function __construct(
        private readonly ContactMessageRepository $messageRepository,
        private readonly ProjectRepository $projectRepository,
        private readonly JourneyEntryRepository $journeyRepository,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('admin_unread_count', [$this, 'getUnreadCount']),
            new TwigFunction('admin_projects_quick_list', [$this, 'getProjectsQuickList']),
            new TwigFunction('admin_journey_quick_list', [$this, 'getJourneyQuickList']),
            new TwigFunction('admin_consume_tab_init', [$this, 'consumeTabInit']),
        ];
    }

    public function consumeTabInit(): bool
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || !$request->hasSession()) {
            return false;
        }

        $session = $request->getSession();
        if ($session->get(AdminSessionTimeoutSubscriber::TAB_INIT_KEY) === true) {
            $session->remove(AdminSessionTimeoutSubscriber::TAB_INIT_KEY);

            return true;
        }

        return false;
    }

    public function reset(): void
    {
        $this->unreadCountCache = null;
        $this->projectsQuickListCache = null;
        $this->journeyQuickListCache = null;
    }

    public function getUnreadCount(): int
    {
        if ($this->unreadCountCache !== null) {
            return $this->unreadCountCache;
        }

        try {
            return $this->unreadCountCache = $this->messageRepository->countUnread();
        } catch (\Throwable) {
            return $this->unreadCountCache = 0;
        }
    }

    /**
     * @return list<array{id: int|null, title: string}>
     */
    public function getProjectsQuickList(): array
    {
        if ($this->projectsQuickListCache !== null) {
            return $this->projectsQuickListCache;
        }

        try {
            return $this->projectsQuickListCache = array_values($this->projectRepository->findQuickList());
        } catch (\Throwable) {
            return $this->projectsQuickListCache = [];
        }
    }

    /**
     * @return list<array{id: int|null, title: string}>
     */
    public function getJourneyQuickList(): array
    {
        if ($this->journeyQuickListCache !== null) {
            return $this->journeyQuickListCache;
        }

        try {
            return $this->journeyQuickListCache = array_values($this->journeyRepository->findQuickList());
        } catch (\Throwable) {
            return $this->journeyQuickListCache = [];
        }
    }
}
