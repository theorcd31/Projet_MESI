<?php

namespace App\EventSubscriber;

use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTExpiredEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTInvalidEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTNotFoundEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Harmonise les erreurs d'authentification JWT au format problem+json (401).
 */
final class JwtProblemSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            Events::JWT_NOT_FOUND => 'onNotFound',
            Events::JWT_INVALID => 'onInvalid',
            Events::JWT_EXPIRED => 'onExpired',
            Events::AUTHENTICATION_FAILURE => 'onFailure',
        ];
    }

    public function onNotFound(JWTNotFoundEvent $event): void
    {
        $event->setResponse($this->probleme('Authentification requise.'));
    }

    public function onInvalid(JWTInvalidEvent $event): void
    {
        $event->setResponse($this->probleme('Jeton d\'authentification invalide.'));
    }

    public function onExpired(JWTExpiredEvent $event): void
    {
        $event->setResponse($this->probleme('Jeton d\'authentification expiré.'));
    }

    public function onFailure(AuthenticationFailureEvent $event): void
    {
        $event->setResponse($this->probleme('Authentification refusée.'));
    }

    private function probleme(string $detail): JsonResponse
    {
        $reponse = new JsonResponse(null, 401, ['Content-Type' => 'application/problem+json', 'WWW-Authenticate' => 'Bearer']);
        $reponse->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $reponse->setData([
            'type' => 'https://tools.ietf.org/html/rfc9110#section-15.5.2',
            'title' => 'Unauthorized',
            'status' => 401,
            'detail' => $detail,
        ]);
    }
}
