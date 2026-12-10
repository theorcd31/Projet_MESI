<?php

namespace App\EventSubscriber;

use App\Exception\ApiProblemException;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * Convertit toute exception levée sous /api/v1 en réponse RFC 7807 (application/problem+json).
 * Les opérations gérées par API Platform conservent leur propre format d'erreur (également RFC 7807).
 */
final class ProblemJsonSubscriber implements EventSubscriberInterface
{
    private const TYPES = [
        400 => 'https://tools.ietf.org/html/rfc9110#section-15.5.1',
        401 => 'https://tools.ietf.org/html/rfc9110#section-15.5.2',
        403 => 'https://tools.ietf.org/html/rfc9110#section-15.5.4',
        404 => 'https://tools.ietf.org/html/rfc9110#section-15.5.5',
        405 => 'https://tools.ietf.org/html/rfc9110#section-15.5.6',
        409 => 'https://tools.ietf.org/html/rfc9110#section-15.5.10',
        422 => 'https://tools.ietf.org/html/rfc9110#section-15.5.21',
        423 => 'https://tools.ietf.org/html/rfc4918#section-11.3',
        429 => 'https://tools.ietf.org/html/rfc6585#section-4',
        500 => 'https://tools.ietf.org/html/rfc9110#section-15.6.1',
        503 => 'https://tools.ietf.org/html/rfc9110#section-15.6.4',
    ];

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly string $projectDir,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Priorité < 1 : le pare-feu (priorité 1) a déjà transformé les AccessDenied en 401/403.
        return [KernelEvents::EXCEPTION => ['onException', -1]];
    }

    public function onException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api/') || $request->attributes->has('_api_resource_class')) {
            return;
        }

        $e = $event->getThrowable();
        $violations = [];
        $titre = null;
        $headers = [];

        if ($e instanceof ApiProblemException) {
            $status = $e->getStatusCode();
            $detail = $e->getMessage();
            $titre = $e->getTitre();
            $violations = $e->getViolations();
            $headers = $e->getHeaders();
        } elseif ($e instanceof UniqueConstraintViolationException) {
            // Filet de sécurité RG08/RG10 : la contrainte d'unicité en base a été violée (accès concurrent).
            $status = 409;
            $detail = 'La ressource existe déjà.';
        } elseif ($e instanceof ConnectionException) {
            $status = 503;
            $detail = 'Service momentanément indisponible.';
        } elseif ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $headers = $e->getHeaders();
            $detail = match ($status) {
                403 => $e->getMessage() && !str_starts_with($e->getMessage(), 'Access Denied') ? $e->getMessage() : 'Vous n\'avez pas les droits nécessaires pour cette action.',
                404 => str_contains($e->getMessage(), 'No route found') || str_contains($e->getMessage(), 'object not found') || '' === $e->getMessage() ? 'Ressource introuvable.' : $e->getMessage(),
                405 => 'Méthode non autorisée.',
                default => $e->getMessage() ?: Response::$statusTexts[$status] ?? 'Erreur',
            };
        } elseif ($e instanceof AccessDeniedException) {
            $status = 403;
            $detail = 'Vous n\'avez pas les droits nécessaires pour cette action.';
        } elseif ($e instanceof AuthenticationException) {
            $status = 401;
            $detail = 'Authentification requise.';
        } else {
            $status = 500;
            $detail = 'Une erreur interne est survenue.';
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }

        $corps = [
            'type' => self::TYPES[$status] ?? 'about:blank',
            'title' => $titre ?? (Response::$statusTexts[$status] ?? 'Erreur'),
            'status' => $status,
            'detail' => $detail,
        ];
        if ($violations) {
            $corps['violations'] = $violations;
        }
        if (500 === $status && ($_SERVER['APP_DEBUG'] ?? $_ENV['APP_DEBUG'] ?? false)) {
            $corps['debug'] = $e::class.': '.$e->getMessage().' @ '.str_replace($this->projectDir, '', $e->getFile()).':'.$e->getLine();
        }

        $reponse = new JsonResponse($corps, $status, $headers + ['Content-Type' => 'application/problem+json']);
        $reponse->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $event->setResponse($reponse);
        $event->allowCustomResponseCode();
    }
}
