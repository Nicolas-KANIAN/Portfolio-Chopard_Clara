<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\ContactMessagePurger;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

final class CronController extends AbstractController
{
    private const MIN_SECRET_LENGTH = 32;
    private const EXPECTED_BASIC_USER = 'cron';
    private const FORBIDDEN_QUERY_PARAMS = ['token', 'secret', 'key', 'password', 'cron_secret'];

    #[Route('/cron/contact-purge', name: 'app_cron_contact_purge', methods: ['GET', 'POST'])]
    public function contactPurge(
        Request $request,
        ContactMessagePurger $purger,
        LoggerInterface $logger,
        #[Autowire(service: 'limiter.cron_contact_purge')] RateLimiterFactory $cronPurgeLimiter,
        #[Autowire('%app.cron_secret%')] ?string $cronSecret,
    ): JsonResponse {
        $secret = trim((string) $cronSecret);
        if (strlen($secret) < self::MIN_SECRET_LENGTH) {
            return $this->jsonResponse(['status' => 'disabled'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $limiter = $cronPurgeLimiter->create($request->getClientIp() ?? 'unknown');
        $limit = $limiter->consume(1);
        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());
            $response = $this->jsonResponse(['status' => 'too_many_requests'], Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) $retryAfter);

            return $response;
        }

        // Refuse strictement tout secret passé dans l'URL pour éviter toute fuite dans les logs serveur
        foreach (self::FORBIDDEN_QUERY_PARAMS as $param) {
            if ($request->query->has($param)) {
                return $this->jsonResponse(['status' => 'forbidden'], Response::HTTP_FORBIDDEN);
            }
        }

        if (!$this->isAuthorized($request, $secret)) {
            $logger->warning('Tentative non autorisée sur l’endpoint CRON de purge RGPD.', [
                'ip' => $request->getClientIp() ?? 'unknown',
            ]);

            return $this->jsonResponse(['status' => 'forbidden'], Response::HTTP_FORBIDDEN);
        }

        $rawMonths = $request->query->get('months', $request->request->get('months', (string) ContactMessagePurger::DEFAULT_MONTHS));
        $months = is_numeric($rawMonths) ? (int) $rawMonths : ContactMessagePurger::DEFAULT_MONTHS;
        $months = max(ContactMessagePurger::MIN_MONTHS, min(ContactMessagePurger::MAX_MONTHS, $months));

        $rawDryRun = $request->query->get('dry_run', $request->request->get('dry_run', '0'));
        $dryRun = filter_var($rawDryRun, \FILTER_VALIDATE_BOOLEAN);

        $result = $purger->purge($months, $dryRun);

        $logger->info('Purge RGPD CRON exécutée.', [
            'dry_run' => $result['dry_run'],
            'months' => $result['months'],
            'cutoff' => $result['cutoff']->format('Y-m-d'),
            'count' => $result['count'],
        ]);

        return $this->jsonResponse([
            'status' => 'ok',
            'dry_run' => $result['dry_run'],
            'months' => $result['months'],
            'cutoff' => $result['cutoff']->format('Y-m-d'),
            'count' => $result['count'],
        ], Response::HTTP_OK);
    }

    private function isAuthorized(Request $request, string $expectedSecret): bool
    {
        $headerToken = (string) $request->headers->get('X-Cron-Token', '');
        if ($headerToken !== '' && hash_equals($expectedSecret, $headerToken)) {
            return true;
        }

        [$user, $password] = $this->extractBasicCredentials($request);
        if ($user === null || $password === null) {
            return false;
        }

        $userMatch = hash_equals(self::EXPECTED_BASIC_USER, $user);
        $passMatch = hash_equals($expectedSecret, $password);

        return $userMatch && $passMatch;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function extractBasicCredentials(Request $request): array
    {
        $user = $request->getUser();
        $password = $request->getPassword();
        if ($user !== null && $password !== null) {
            return [$user, $password];
        }

        $authHeader = (string) (
            $request->headers->get('Authorization')
            ?? $request->server->get('HTTP_AUTHORIZATION')
            ?? $request->server->get('REDIRECT_HTTP_AUTHORIZATION')
            ?? ''
        );

        if (!str_starts_with(strtolower($authHeader), 'basic ')) {
            return [null, null];
        }

        $decoded = base64_decode(trim(substr($authHeader, 6)), true);
        if ($decoded === false || !str_contains($decoded, ':')) {
            return [null, null];
        }

        [$decodedUser, $decodedPass] = explode(':', $decoded, 2);

        return [$decodedUser, $decodedPass];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function jsonResponse(array $payload, int $status): JsonResponse
    {
        return new JsonResponse($payload, $status, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
