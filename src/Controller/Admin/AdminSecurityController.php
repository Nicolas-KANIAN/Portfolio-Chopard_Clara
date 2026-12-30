<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\AdminBruteForceGuard;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class AdminSecurityController extends AbstractController
{
    #[Route('/admin/connexion', name: 'app_admin_login', methods: ['GET', 'POST'])]
    public function login(
        Request $request,
        AuthenticationUtils $authenticationUtils,
        AdminBruteForceGuard $bruteForceGuard,
    ): Response {
        if ($this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('app_admin_dashboard');
        }

        return $this->render('admin/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
            'blockedRetryAfter' => $bruteForceGuard->retryAfterSeconds($request->getClientIp()),
        ]);
    }

    #[Route('/admin/deconnexion', name: 'app_admin_logout', methods: ['POST'])]
    public function logout(): void
    {
        throw new \LogicException('La déconnexion est interceptée par le pare-feu Symfony Security.');
    }
}
