<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

final class AdminSessionTimeoutSubscriber implements EventSubscriberInterface
{
    public const LAST_ACTIVITY_KEY = '_admin_last_activity';
    public const TAB_INIT_KEY = '_admin_tab_init';
    public const INACTIVITY_TIMEOUT_SECONDS = 1800;

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 0],
            LogoutEvent::class => ['onLogout', -128],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();
        $isAdmin = $path === '/admin' || str_starts_with($path, '/admin/');
        $isAdminPreview = !$isAdmin && $request->query->get('admin_preview') === '1';

        if (!$isAdmin && !$isAdminPreview) {
            return;
        }

        if ($path === '/admin/connexion' || $path === '/admin/deconnexion') {
            return;
        }

        if (!$this->authorizationChecker->isGranted('ROLE_ADMIN')) {
            return;
        }

        if (!$request->hasSession()) {
            return;
        }

        $session = $request->getSession();
        $now = time();
        $lastActivity = $session->get(self::LAST_ACTIVITY_KEY);

        if (is_int($lastActivity) && ($now - $lastActivity) > self::INACTIVITY_TIMEOUT_SECONDS) {
            $this->tokenStorage->setToken(null);
            $session->invalidate();

            $loginUrl = $this->urlGenerator->generate('app_admin_login', ['raison' => 'inactivite']);
            $accept = (string) $request->headers->get('Accept', '');
            $contentType = (string) $request->headers->get('Content-Type', '');
            $isAjax = $request->isXmlHttpRequest()
                || str_contains($accept, 'application/json')
                || str_contains($contentType, 'application/json');

            if ($isAjax) {
                $event->setResponse(new JsonResponse([
                    'ok' => false,
                    'sessionExpired' => true,
                    'loginUrl' => $loginUrl,
                    'errors' => ['Session expirée après 30 minutes d’inactivité. Veuillez vous reconnecter.'],
                ], Response::HTTP_UNAUTHORIZED));

                return;
            }

            if ($session instanceof FlashBagAwareSessionInterface) {
                $session->getFlashBag()->add(
                    'error',
                    'Votre session a expiré après 30 minutes d’inactivité. Veuillez vous reconnecter.'
                );
            }

            $event->setResponse(new RedirectResponse($loginUrl));

            return;
        }

        $session->set(self::LAST_ACTIVITY_KEY, $now);
    }

    public function onLogout(LogoutEvent $event): void
    {
        if ($event->getRequest()->request->getString('auto_logout') === '1') {
            $event->setResponse(new RedirectResponse(
                $this->urlGenerator->generate('app_admin_login', ['raison' => 'onglet'])
            ));
        }
    }
}
