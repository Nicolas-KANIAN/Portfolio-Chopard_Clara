<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ?Security $security = null,
    ) {
    }
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => ['onKernelResponse', -256],
        ];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();
        $headers = $response->headers;

        $path = $request->getPathInfo();
        $isAdmin = $path === '/admin' || str_starts_with($path, '/admin/');

        $isAdminPreview = false;
        if (!$isAdmin && $request->query->get('admin_preview') === '1' && $this->security !== null) {
            try {
                $isAdminPreview = $this->security->isGranted('ROLE_ADMIN');
            } catch (\Throwable) {
                $isAdminPreview = false;
            }
        }

        // Tous les scripts (app.js, admin.js, Swiper, GLightbox) et polices WOFF2 sont hébergés localement en 'self'.
        // 'unsafe-inline' est conservé sur style-src pour Swiper/GLightbox et les styles dynamiques JS du scrollytelling.
        // blob: n'est autorisé sur img-src que dans /admin/* et sur ?admin_preview=1 avec ROLE_ADMIN.
        // X-Frame-Options: SAMEORIGIN et frame-ancestors 'self' bloquent le clickjacking externe tout en autorisant l'aperçu temps réel /admin.
        $directives = [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline'",
            "font-src 'self' data:",
            ($isAdmin || $isAdminPreview) ? "img-src 'self' data: blob:" : "img-src 'self' data:",
            "media-src 'self'",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ];

        if ($isAdmin) {
            $directives[] = "frame-src 'self' blob:";
        }

        $headers->set('Content-Security-Policy', implode('; ', $directives));
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $headers->remove('X-Powered-By');

        if ($isAdmin || $isAdminPreview) {
            $headers->set('Cache-Control', 'no-store, private');
            $headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        } elseif ($response->getStatusCode() >= 400) {
            $headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        // HSTS uniquement lorsque la requête est servie en HTTPS
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (\function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }
    }
}
