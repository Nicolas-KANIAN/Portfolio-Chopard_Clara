<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ContactMessage;
use App\Repository\ContactMessageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/messages')]
final class AdminMessageController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ContactMessageRepository $messageRepository,
    ) {
    }

    #[Route('', name: 'app_admin_messages', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/messages/index.html.twig', [
            'messages' => $this->messageRepository->findAllNewestFirst(),
            'unreadCount' => $this->messageRepository->countUnread(),
        ]);
    }

    #[Route('/{id}/statut', name: 'app_admin_message_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleRead(Request $request, ContactMessage $message): Response
    {
        if (!$this->isCsrfTokenValid('message_toggle_' . $message->getId(), (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $message->setIsRead(!$message->isRead());
        $this->entityManager->flush();

        $this->addFlash('success', $message->isRead() ? 'Message marqué comme lu.' : 'Message marqué comme non lu.');

        return $this->redirectToRoute('app_admin_messages', ['id' => $message->getId()]);
    }

    #[Route('/{id}/supprimer', name: 'app_admin_message_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, ContactMessage $message): Response
    {
        if (!$this->isCsrfTokenValid('message_delete_' . $message->getId(), (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->entityManager->remove($message);
        $this->entityManager->flush();

        $this->addFlash('success', 'Le message a bien été supprimé.');

        return $this->redirectToRoute('app_admin_messages');
    }
}
