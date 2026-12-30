<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ContactRequest;
use App\Entity\ContactMessage;
use App\Form\ContactType;
use App\Service\ContactFormGuard;
use App\Service\SiteContentProvider;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class ContactController extends AbstractController
{
    #[Route('/la-reservation', name: 'app_contact', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        MailerInterface $mailer,
        EntityManagerInterface $entityManager,
        ContactFormGuard $guard,
        SiteContentProvider $contentProvider,
        LoggerInterface $logger,
        #[Autowire(service: 'limiter.contact_form')] RateLimiterFactory $contactFormLimiter,
        #[Autowire('%app.contact_recipient_email%')] string $recipientEmail,
        #[Autowire('%app.contact_sender_email%')] string $senderEmail,
    ): Response {
        $token = $guard->createTimestampToken();
        $contact = new ContactRequest();
        $form = $this->createForm(ContactType::class, $contact, [
            'issued_at' => $token['ts'],
            'issued_sig' => $token['sig'],
        ]);
        $form->handleRequest($request);

        $freshToken = null;
        if ($form->isSubmitted()) {
            // 1. Limitation de débit par IP (max 5 envois / 15 min)
            $limiter = $contactFormLimiter->create($request->getClientIp() ?? 'unknown');
            if (!$limiter->consume(1)->isAccepted()) {
                $this->addFlash(
                    'error',
                    'Vous avez envoyé trop de messages en peu de temps. Merci de patienter quelques minutes avant de réessayer.'
                );

                return $this->render('contact/index.html.twig', [
                    'form' => $form,
                ], new Response('', Response::HTTP_TOO_MANY_REQUESTS));
            }

            // 2. Piège honeypot anti-bot : succès silencieux sans enregistrement ni e-mail
            $honeypot = trim((string) $form->get('website')->getData());
            if ($honeypot !== '') {
                $this->addFlash(
                    'success',
                    'Merci, votre demande a bien été prise en compte.'
                );

                return $this->redirectToRoute('app_contact');
            }

            // 3. Vérification de l'horodatage signé HMAC et du délai minimal (>= 2s)
            $issuedAt = (string) $form->get('issuedAt')->getData();
            $issuedSig = (string) $form->get('issuedSig')->getData();
            if (!$guard->isValidFillDuration($issuedAt, $issuedSig)) {
                $form->addError(new FormError('Veuillez patienter quelques instants avant de soumettre le formulaire.'));
            }

            if ($form->isValid()) {
                $safeName = $guard->sanitizeHeaderValue($contact->fullName);
                $safeEmail = $guard->sanitizeHeaderValue($contact->email);
                $safeSubject = $guard->sanitizeHeaderValue($contact->subject);
                $safeCompany = $contact->company !== null ? $guard->sanitizeHeaderValue($contact->company) : null;
                $clientIp = $request->getClientIp() ?? 'unknown';

                $processed = $guard->runOncePerSubmission(
                    $clientIp,
                    $safeEmail,
                    $safeSubject,
                    (string) $contact->message,
                    $issuedSig,
                    function () use (
                        $entityManager,
                        $mailer,
                        $contentProvider,
                        $logger,
                        $recipientEmail,
                        $senderEmail,
                        $safeName,
                        $safeEmail,
                        $safeCompany,
                        $safeSubject,
                        $contact,
                    ): void {
                        // Persistance systématique en base de données (traçabilité fiable)
                        $stored = new ContactMessage(
                            $safeName,
                            $safeEmail,
                            $safeCompany !== '' ? $safeCompany : null,
                            $safeSubject,
                            (string) $contact->message,
                            $contact->rgpdConsent,
                        );
                        $entityManager->persist($stored);
                        $entityManager->flush();

                        $sanitizedContact = [
                            'fullName' => $safeName,
                            'email' => $safeEmail,
                            'company' => $safeCompany !== '' ? $safeCompany : null,
                            'subject' => $safeSubject,
                            'message' => trim((string) $contact->message),
                        ];

                        $emailSubject = 'Prise de Contact - ' . $safeSubject;

                        $dbEmail = trim((string) ($contentProvider->getContactInfo()['email'] ?? ''));
                        $effectiveRecipient = filter_var($dbEmail, \FILTER_VALIDATE_EMAIL) ? $dbEmail : $recipientEmail;

                        $email = (new TemplatedEmail())
                            ->from(new Address($senderEmail, 'Portfolio Clara Chopard'))
                            ->to($effectiveRecipient)
                            ->replyTo(new Address($safeEmail, $safeName))
                            ->subject($emailSubject)
                            ->htmlTemplate('emails/contact_notification.html.twig')
                            ->textTemplate('emails/contact_notification.txt.twig')
                            ->context([
                                'contact' => $sanitizedContact,
                                'emailSubject' => $emailSubject,
                                'receivedAt' => $stored->getCreatedAt(),
                                'adminUrl' => $this->generateUrl('app_admin_messages', [], UrlGeneratorInterface::ABSOLUTE_URL),
                                'portfolioUrl' => $this->generateUrl('app_home', [], UrlGeneratorInterface::ABSOLUTE_URL),
                            ]);

                        try {
                            $mailer->send($email);
                        } catch (TransportExceptionInterface $exception) {
                            $logger->error('Échec d’envoi de l’e-mail de contact (message sauvegardé en base).', [
                                'exception' => $exception,
                                'message_id' => $stored->getId(),
                            ]);
                        }
                    },
                );

                if (!$processed) {
                    $this->addFlash(
                        'success',
                        'Votre message a déjà été envoyé il y a quelques instants. Merci de ne pas le soumettre à nouveau.'
                    );

                    return $this->redirectToRoute('app_contact');
                }

                $this->addFlash(
                    'success',
                    'Merci ' . $safeName . ', votre message a bien été enregistré et transmis. Je vous répondrai rapidement.'
                );

                return $this->redirectToRoute('app_contact');
            }

            $freshToken = $guard->createTimestampToken();
        }

        return $this->render('contact/index.html.twig', [
            'form' => $form,
            'freshToken' => $freshToken,
        ]);
    }
}
