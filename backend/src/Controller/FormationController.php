<?php

namespace App\Controller;

use App\Entity\Formation;
use App\Entity\Role;
use App\Exception\ApiProblemException;
use App\Http\Pagination;
use App\Http\Presenter;
use App\Repository\FormationRepository;
use App\Security\Voter\SessionVoter;
use App\Service\CatalogueService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/formations')]
class FormationController extends ApiController
{
    public function __construct(
        private readonly FormationRepository $formations,
        private readonly CatalogueService $catalogue,
        private readonly Presenter $presenter,
    ) {
    }

    /** Catalogue paginé : ?categorie=&modalite=&q=&page=&itemsPerPage= */
    #[Route('', name: 'formations_liste', methods: ['GET'])]
    public function liste(Request $request): JsonResponse
    {
        $p = Pagination::depuis($request);
        $filtres = [
            'categorie' => $request->query->get('categorie') ?: null,
            'modalite' => $request->query->get('modalite') ? strtoupper((string) $request->query->get('modalite')) : null,
            'q' => $request->query->get('q') ?: null,
            // Les formations non publiées ne sont visibles que par la gestion.
            'statuts' => $this->estGestion() ? ($request->query->get('statut') ? [strtoupper((string) $request->query->get('statut'))] : []) : ['PUBLIEE'],
        ];
        [$liste, $total] = $this->formations->rechercher($filtres, $p->offset(), $p->itemsPerPage);

        return $this->collection(array_map($this->presenter->formationCatalogue(...), $liste), $total, $p);
    }

    /** Valeurs disponibles pour les filtres du catalogue. */
    #[Route('/categories', name: 'formations_categories', methods: ['GET'])]
    public function categories(): JsonResponse
    {
        $categories = $this->formations->categories();

        return $this->json(['member' => $categories, 'totalItems' => \count($categories), 'modalites' => Formation::MODALITES]);
    }

    #[Route('/{id}', name: 'formations_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function detail(int $id): JsonResponse
    {
        $f = $this->trouver($id);
        if ('PUBLIEE' !== $f->getStatut() && !$this->estGestion()) {
            throw ApiProblemException::introuvable('Formation introuvable.');
        }

        return $this->json($this->presenter->formationDetail($f));
    }

    #[Route('', name: 'formations_creer', methods: ['POST'])]
    public function creer(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(SessionVoter::GERER);
        $f = $this->catalogue->enregistrerFormation(new Formation(), $this->corps($request), true);

        return $this->json($this->presenter->formationDetail($f), 201, ['Location' => '/api/v1/formations/'.$f->getId()]);
    }

    #[Route('/{id}', name: 'formations_modifier', requirements: ['id' => '\d+'], methods: ['PATCH', 'PUT'])]
    public function modifier(int $id, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(SessionVoter::GERER);
        $f = $this->catalogue->enregistrerFormation($this->trouver($id), $this->corps($request), false);

        return $this->json($this->presenter->formationDetail($f));
    }

    private function estGestion(): bool
    {
        return $this->isGranted(Role::ADMIN) || $this->isGranted(Role::RESPONSABLE);
    }

    private function trouver(int $id): Formation
    {
        return $this->formations->find($id) ?? throw ApiProblemException::introuvable('Formation introuvable.');
    }
}
