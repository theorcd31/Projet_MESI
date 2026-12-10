<?php

namespace App\Exception;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Erreur métier convertie en réponse RFC 7807 (application/problem+json).
 *
 * `violations` suit le format d'API Platform : [{propertyPath, message}].
 */
class ApiProblemException extends HttpException
{
    /** @param list<array{propertyPath: string, message: string}> $violations */
    public function __construct(
        int $status,
        string $detail,
        private readonly ?string $titre = null,
        private readonly array $violations = [],
        array $headers = [],
    ) {
        parent::__construct($status, $detail, null, $headers);
    }

    public function getTitre(): ?string { return $this->titre; }

    public function getViolations(): array { return $this->violations; }

    public static function conflit(string $detail): self
    {
        return new self(409, $detail, 'Conflit');
    }

    public static function interdit(string $detail): self
    {
        return new self(403, $detail, 'Accès refusé');
    }

    public static function introuvable(string $detail = 'Ressource introuvable.'): self
    {
        return new self(404, $detail, 'Ressource introuvable');
    }

    public static function requeteInvalide(string $detail): self
    {
        return new self(400, $detail, 'Requête invalide');
    }

    /** @param list<array{propertyPath: string, message: string}> $violations */
    public static function validation(array $violations, string $detail = 'Les données envoyées sont invalides.'): self
    {
        return new self(422, $detail, 'Erreur de validation', $violations);
    }

    public static function depuisViolations(ConstraintViolationListInterface $liste, string $prefixe = ''): self
    {
        $violations = [];
        foreach ($liste as $v) {
            $chemin = $v->getPropertyPath();
            $violations[] = [
                'propertyPath' => $prefixe.($prefixe && $chemin ? '.' : '').$chemin,
                'message' => (string) $v->getMessage(),
            ];
        }
        $detail = implode("\n", array_map(fn ($v) => ($v['propertyPath'] ? $v['propertyPath'].': ' : '').$v['message'], $violations));

        return self::validation($violations, $detail);
    }
}
