<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Exception\ApiProblemException;
use App\Http\Pagination;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Outils communs aux contrôleurs de l'API (lecture du corps JSON, collections, validation).
 */
abstract class ApiController extends AbstractController
{
    public static function getSubscribedServices(): array
    {
        return parent::getSubscribedServices() + ['validator' => ValidatorInterface::class];
    }

    protected function utilisateur(): Utilisateur
    {
        $u = $this->getUser();
        if (!$u instanceof Utilisateur) {
            throw new ApiProblemException(401, 'Authentification requise.', 'Unauthorized');
        }

        return $u;
    }

    /** Réponse JSON lisible (UTF-8 non échappé). */
    protected function json(mixed $data, int $status = 200, array $headers = [], array $context = []): JsonResponse
    {
        $reponse = new JsonResponse(null, $status, $headers);
        $reponse->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $reponse->setData($data);
    }

    /** Décode le corps JSON (400 si invalide). */
    protected function corps(Request $request): array
    {
        $contenu = trim($request->getContent());
        if ('' === $contenu) {
            return [];
        }
        try {
            $data = json_decode($contenu, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ApiProblemException::requeteInvalide('Le corps de la requête n\'est pas un JSON valide.');
        }
        if (!\is_array($data)) {
            throw ApiProblemException::requeteInvalide('Le corps de la requête doit être un objet JSON.');
        }

        return $data;
    }

    /** Réponse de collection paginée au format du contrat : {member, totalItems}. */
    protected function collection(array $membres, int $total, ?Pagination $pagination = null): JsonResponse
    {
        $data = ['member' => array_values($membres), 'totalItems' => $total];
        if ($pagination) {
            $data['page'] = $pagination->page;
            $data['itemsPerPage'] = $pagination->itemsPerPage;
        }

        return $this->json($data);
    }

    /** Valide une entité, lève une 422 détaillée par champ en cas d'erreur. */
    protected function valider(object $entite, ?array $groupes = null): void
    {
        $violations = $this->container->get('validator')->validate($entite, null, $groupes);
        if (\count($violations) > 0) {
            throw ApiProblemException::depuisViolations($violations);
        }
    }

    /** Convertit une valeur en date (Y-m-d), 422 si le format est invalide. */
    protected function dateDepuis(mixed $valeur, string $champ): ?\DateTimeImmutable
    {
        if (null === $valeur || '' === $valeur) {
            return null;
        }
        $d = \is_string($valeur) ? \DateTimeImmutable::createFromFormat('!Y-m-d', substr($valeur, 0, 10)) : false;
        if (false === $d) {
            throw ApiProblemException::validation([['propertyPath' => $champ, 'message' => 'Date invalide (format attendu AAAA-MM-JJ).']]);
        }

        return $d;
    }

    /** Extrait un identifiant depuis un entier ou un IRI (/api/v1/xxx/12). */
    protected static function idDepuis(mixed $valeur): ?int
    {
        if (\is_int($valeur)) {
            return $valeur;
        }
        if (\is_array($valeur) && isset($valeur['id'])) {
            return (int) $valeur['id'];
        }
        if (\is_string($valeur) && preg_match('#(\d+)$#', $valeur, $m)) {
            return (int) $m[1];
        }

        return null;
    }
}
