<?php

namespace App\Controller;

use App\Entity\Inscription;
use App\Entity\Satisfaction;
use App\Exception\ApiProblemException;
use App\Http\Presenter;
use App\Repository\InscriptionRepository;
use App\Security\Voter\InscriptionVoter;
use App\Service\InscriptionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/inscriptions')]
class InscriptionController extends ApiController
{
    public function __construct(
        private readonly InscriptionRepository $inscriptions,
        private readonly InscriptionService $service,
        private readonly EntityManagerInterface $em,
        private readonly Presenter $presenter,
    ) {
    }

    #[Route('/{id}', name: 'inscriptions_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function detail(int $id): JsonResponse
    {
        $i = $this->trouver($id);
        $this->denyAccessUnlessGranted(InscriptionVoter::VOIR, $i);

        return $this->json($this->presenter->inscription($i));
    }

    /** Désistement : l'inscription passe ANNULEE (pas de suppression physique). */
    #[Route('/{id}', name: 'inscriptions_desister', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function desister(int $id): Response
    {
        $i = $this->trouver($id);
        $this->denyAccessUnlessGranted(InscriptionVoter::ANNULER, $i, 'Vous ne pouvez annuler que vos propres inscriptions.');
        $this->service->desister($i, $this->utilisateur());

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** RG10 : une seule réponse à l'enquête de satisfaction par inscription. */
    #[Route('/{id}/satisfaction', name: 'inscriptions_satisfaction', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function satisfaction(int $id, Request $request): JsonResponse
    {
        $i = $this->trouver($id);
        $this->denyAccessUnlessGranted(InscriptionVoter::REPONDRE_SATISFACTION, $i, 'Seul l\'apprenant concerné peut répondre à cette enquête.');
        if (null !== $i->getSatisfaction()) {
            throw ApiProblemException::conflit('Vous avez déjà répondu à l\'enquête de satisfaction pour cette inscription (RG10).');
        }
        if (Inscription::CONFIRMEE !== $i->getStatut() || !$i->getSession()->isTerminee()) {
            throw ApiProblemException::interdit('L\'enquête de satisfaction est disponible à l\'issue de la session.');
        }

        $data = $this->corps($request);
        $s = new Satisfaction($i);
        $note = $data['note'] ?? null;
        $s->setNote(is_numeric($note) && (int) $note == $note ? (int) $note : null);
        $s->setCommentaire(isset($data['commentaire']) && \is_string($data['commentaire']) && '' !== trim($data['commentaire']) ? trim($data['commentaire']) : null);
        $this->valider($s);

        $this->em->persist($s);
        $this->em->flush(); // l'index unique en base reste le garde-fou final (409 via le gestionnaire d'erreurs)

        return $this->json($this->presenter->satisfaction($s) + ['inscriptionId' => $i->getId()], 201);
    }

    private function trouver(int $id): Inscription
    {
        return $this->inscriptions->find($id) ?? throw ApiProblemException::introuvable('Inscription introuvable.');
    }
}
