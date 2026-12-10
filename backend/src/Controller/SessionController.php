<?php

namespace App\Controller;

use App\Entity\Role;
use App\Entity\Session;
use App\Exception\ApiProblemException;
use App\Http\Pagination;
use App\Http\Presenter;
use App\Repository\InscriptionRepository;
use App\Repository\SessionRepository;
use App\Security\Voter\EvaluationVoter;
use App\Security\Voter\SessionVoter;
use App\Service\CatalogueService;
use App\Service\EvaluationService;
use App\Service\InscriptionService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/sessions')]
class SessionController extends ApiController
{
    public function __construct(
        private readonly SessionRepository $sessions,
        private readonly InscriptionRepository $inscriptions,
        private readonly CatalogueService $catalogue,
        private readonly InscriptionService $inscriptionService,
        private readonly EvaluationService $evaluationService,
        private readonly Presenter $presenter,
    ) {
    }

    /**
     * Liste filtrée par rôle : gestion = tout ; formateur = ses sessions ; apprenant/client = hors brouillons.
     * Filtres : ?statut=OUVERTE[,COMPLETE] &formation=ID &mine=1 &aVenir=1 &order=asc|desc
     */
    #[Route('', name: 'sessions_liste', methods: ['GET'])]
    public function liste(Request $request): JsonResponse
    {
        $u = $this->utilisateur();
        $p = Pagination::depuis($request);
        $ordre = $request->query->all()['order'] ?? 'asc';
        $criteres = [
            'formation' => (int) $request->query->get('formation') ?: null,
            'ordre' => strtolower((string) (\is_array($ordre) ? ($ordre['dateDebut'] ?? 'asc') : $ordre)),
            'aVenir' => $request->query->getBoolean('aVenir'),
        ];
        if ($statut = $request->query->get('statut')) {
            $criteres['statuts'] = array_values(array_intersect(Session::STATUTS, explode(',', strtoupper((string) $statut))));
            if (!$criteres['statuts']) {
                return $this->collection([], 0, $p);
            }
        }
        $gestion = $u->hasRole(Role::ADMIN) || $u->hasRole(Role::RESPONSABLE);
        if ($request->query->getBoolean('mine') || $u->hasRole(Role::FORMATEUR)) {
            $criteres['formateur'] = $u;
        } elseif (!$gestion) {
            $criteres['exclureBrouillons'] = true;
        }

        [$liste, $total] = $this->sessions->rechercher($criteres, $p->offset(), $p->itemsPerPage);

        // La gestion reçoit aussi les transitions possibles de chaque session (écran « Gestion des sessions »).
        return $this->collection(array_map(
            fn (Session $s) => $this->presenter->sessionResume($s) + ($gestion ? ['transitionsDisponibles' => $this->presenter->transitions($s)] : []),
            $liste,
        ), $total, $p);
    }

    #[Route('/{id}', name: 'sessions_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function detail(int $id): JsonResponse
    {
        $s = $this->trouver($id);
        $this->denyAccessUnlessGranted(SessionVoter::VOIR, $s);

        return $this->json($this->presenter->sessionDetail($s));
    }

    #[Route('', name: 'sessions_creer', methods: ['POST'])]
    public function creer(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(SessionVoter::GERER);
        $s = $this->catalogue->enregistrerSession(new Session(), $this->corps($request), true);

        return $this->json($this->presenter->sessionDetail($s), 201, ['Location' => '/api/v1/sessions/'.$s->getId()]);
    }

    #[Route('/{id}', name: 'sessions_modifier', requirements: ['id' => '\d+'], methods: ['PATCH', 'PUT'])]
    public function modifier(int $id, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(SessionVoter::GERER);
        $s = $this->catalogue->enregistrerSession($this->trouver($id), $this->corps($request), false);

        return $this->json($this->presenter->sessionDetail($s));
    }

    #[Route('/{id}/transitions/{transition}', name: 'sessions_transition', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function transition(int $id, string $transition): JsonResponse
    {
        $this->denyAccessUnlessGranted(SessionVoter::GERER);
        $s = $this->catalogue->appliquerTransition($this->trouver($id), $transition);

        return $this->json($this->presenter->sessionDetail($s));
    }

    /** Liste des inscrits (gestion, formateur affecté). */
    #[Route('/{id}/inscriptions', name: 'sessions_inscrits', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function inscrits(int $id): JsonResponse
    {
        $s = $this->trouver($id);
        $this->denyAccessUnlessGranted(EvaluationVoter::CONSULTER, $s, 'Seuls la gestion et les formateurs affectés consultent la liste des inscrits.');
        $liste = $s->getInscriptions()->toArray();

        return $this->collection(array_map(fn ($i) => $this->presenter->inscription($i), $liste), \count($liste));
    }

    /** CU-02 : inscription (apprenant pour lui-même, client pour un salarié, responsable pour tout apprenant). */
    #[Route('/{id}/inscriptions', name: 'sessions_inscrire', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function inscrire(int $id, Request $request): JsonResponse
    {
        $u = $this->utilisateur();
        $this->denyAccessUnlessGranted(SessionVoter::INSCRIRE, null, 'Votre rôle ne permet pas de réaliser une inscription.');
        $s = $this->trouver($id);
        $data = $this->corps($request);
        $idApprenant = isset($data['idApprenant']) ? self::idDepuis($data['idApprenant']) : null;

        $apprenant = $this->inscriptionService->resoudreApprenant($u, $idApprenant);
        $inscription = $this->inscriptionService->inscrire($s->getId(), $apprenant, $u);

        return $this->json($this->presenter->inscription($inscription), 201, ['Location' => '/api/v1/inscriptions/'.$inscription->getId()]);
    }

    /** CU-03 : grille (apprenants en lignes, compétences visées en colonnes). */
    #[Route('/{id}/grille-evaluation', name: 'sessions_grille', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function grille(int $id): JsonResponse
    {
        $s = $this->trouver($id);
        $this->denyAccessUnlessGranted(EvaluationVoter::CONSULTER, $s, 'Vous n\'êtes pas affecté(e) à cette session (RG12).');
        if ($this->isGranted(EvaluationVoter::AFFECTE, $s)) {
            $this->denyAccessUnlessGranted(EvaluationVoter::SAISIR, $s, 'L\'évaluation n\'est possible qu\'après la date de fin de la session (RG04).');
        }
        $grille = $this->evaluationService->grille($s);
        $grille['lectureSeule'] = !$this->isGranted(EvaluationVoter::SAISIR, $s);

        return $this->json($grille);
    }

    /** CU-03 : enregistrement brouillon / validation. */
    #[Route('/{id}/evaluations', name: 'sessions_evaluations', requirements: ['id' => '\d+'], methods: ['PUT', 'POST'])]
    public function evaluer(int $id, Request $request): JsonResponse
    {
        $s = $this->trouver($id);
        // RG12 puis RG04 : messages distincts pour aider l'utilisateur.
        $this->denyAccessUnlessGranted(EvaluationVoter::AFFECTE, $s, 'Seul un formateur affecté à cette session peut saisir des évaluations (RG12).');
        $this->denyAccessUnlessGranted(EvaluationVoter::SAISIR, $s, 'L\'évaluation n\'est possible qu\'après la date de fin de la session (RG04).');

        $grille = $this->evaluationService->enregistrer($s, $this->utilisateur(), $this->corps($request));
        $grille['lectureSeule'] = false;

        return $this->json($grille);
    }

    private function trouver(int $id): Session
    {
        return $this->sessions->find($id) ?? throw ApiProblemException::introuvable('Session introuvable.');
    }
}
