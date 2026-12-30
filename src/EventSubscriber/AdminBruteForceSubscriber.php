<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\AdminBruteForceGuard;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Twig\Environment;

/**
 * Intercepte POST /admin/connexion avant le firewall Symfony Security pour :
 * - bloquer immédiatement les bots remplissant le honeypot (_website),
 * - refuser en HTTP 429 + Retry-After toute IP en cooldown progressif,
 * - enregistrer chaque échec et réinitialiser sur connexion réussie.
 */
final class AdminBruteForceSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly AdminBruteForceGuard $guard,
        private readonly Environment $twig,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 20],
            LoginFailureEvent::class => 'onLoginFailure',
            LoginSuccessEvent::class => 'onLoginSuccess',
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if ($request->getPathInfo() !== '/admin/connexion' || !$request->isMethod('POST')) {
            return;
        }

        $ip = $request->getClientIp() ?? 'unknown';

        // 1. Honeypot anti-bot : rejette sans solliciter le password hasher ni révéler l'existence d'un compte
        $honeypot = trim((string) $request->request->get('_website', ''));
        if ($honeypot !== '') {
            $status = $this->guard->recordFailure($ip);
            $retryAfter = max(60, $status['retryAfter']);
            $event->setResponse($this->buildTooManyRequestsResponse($retryAfter));

            return;
        }

        // 2. IP déjà sous cooldown temporaire progressif
        $retryAfter = $this->guard->retryAfterSeconds($ip);
        if ($retryAfter > 0) {
            $event->setResponse($this->buildTooManyRequestsResponse($retryAfter));
        }
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $request = $event->getRequest();
        if ($request->getPathInfo() !== '/admin/connexion') {
            return;
        }

        // Ne pas double-compter les refus déclenchés par login_throttling de Symfony Security
        if ($event->getException() instanceof TooManyLoginAttemptsAuthenticationException) {
            return;
        }

        $this->guard->recordFailure($request->getClientIp());
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $this->guard->recordSuccess($event->getRequest()->getClientIp());
    }

    private function buildTooManyRequestsResponse(int $retryAfter): Response
    {
        $html = $this->twig->render('admin/login.html.twig', [
            'last_username' => '',
            'error' => null,
            'blockedRetryAfter' => $retryAfter,
        ]);

        return new Response($html, Response::HTTP_TOO_MANY_REQUESTS, [
            'Retry-After' => (string) $retryAfter,
        ]);
    }
}
