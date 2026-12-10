<?php

namespace App\Controller;

use App\Entity\Evaluation;
use App\Entity\Inscription;
use App\Entity\Role;
use App\Entity\Utilisateur;
use App\Exception\ApiProblemException;
use App\Http\Pagination;
use App\Http\Presenter;
use App\Repository\InscriptionRepository;
use App\Repository\UtilisateurRepository;
use App\Security\Voter\ExportVoter;
use App\Service\DashboardService;
use App\Service\ExportService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Tableaux de bord, suivi des salariés (client entreprise) et exports CSV.
 */
#[Route('/api/v1')]
class PilotageController extends ApiController
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly ExportService $exports,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly InscriptionRepository $inscriptions,
        private readonly Presenter $presenter,
    ) {
    }

    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    public function dashboard(): JsonResponse
    {
        return $this->json($this->dashboard->pour($this->utilisateur()));
    }

    /** RG07 : salariés de l'entreprise du client connecté, avec leur progression. */
    #[Route('/entreprise/salaries', name: 'entreprise_salaries', methods: ['GET'])]
    public function salaries(Request $request): JsonResponse
    {
        $u = $this->utilisateur();
        if (!$u->hasRole(Role::CLIENT) || null === $u->getEntreprise()) {
            throw ApiProblemException::interdit('Réservé aux clients entreprise.');
        }
        $liste = $this->utilisateurs->salaries($u->getEntreprise());
        if ($q = mb_strtolower(trim((string) $request->query->get('q', '')))) {
            $liste = array_filter($liste, fn (Utilisateur $s) => str_contains(mb_strtolower($s->getNomComplet().' '.$s->getEmail()), $q));
        }
        $p = Pagination::depuis($request, 50);

        return $this->collection(array_map($this->salarie(...), $p->decouper($liste)), \count($liste), $p);
    }

    /** RG16 : export CSV limité au périmètre du rôle (le format PDF n'est pas proposé en local). */
    #[Route('/exports/{type}', name: 'exports', methods: ['GET'])]
    public function exporter(string $type, Request $request): Response
    {
        if (!\in_array($type, ExportService::TYPES, true)) {
            throw ApiProblemException::introuvable('Type d\'export inconnu (inscriptions, salaries).');
        }
        $format = strtolower((string) $request->query->get('format', 'csv'));
        if ('csv' !== $format) {
            throw ApiProblemException::requeteInvalide('Seul le format CSV est disponible.');
        }
        $this->denyAccessUnlessGranted(ExportVoter::EXPORTER, $type, 'Votre rôle ne permet pas cet export (RG16).');

        [$csv] = $this->exports->exporter($type, $this->utilisateur());
        $nom = sprintf('formactiv-%s-%s.csv', $type, date('Ymd-His'));

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$nom.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function salarie(Utilisateur $s): array
    {
        $inscriptions = array_values(array_filter($this->inscriptions->pourApprenant($s), fn (Inscription $i) => Inscription::ANNULEE !== $i->getStatut()));
        $competences = [];
        foreach ($inscriptions as $i) {
            foreach ($i->getEvaluations() as $e) {
                if ($e->isValidee() && Evaluation::ACQUIS === $e->getNiveauAcquis()) {
                    $competences[$e->getCompetence()->getId()] = $e->getCompetence()->getLibelle();
                }
            }
        }
        $taux = $inscriptions ? round(array_sum(array_map(fn (Inscription $i) => $i->getTauxCompletion(), $inscriptions)) / \count($inscriptions), 1) : 0;

        return $this->presenter->utilisateurResume($s) + [
            'nbInscriptions' => \count($inscriptions),
            'tauxCompletion' => $taux,
            'competencesValidees' => \count($competences),
            'competences' => array_values($competences),
            'inscriptions' => array_map(fn (Inscription $i) => [
                'id' => $i->getId(),
                'statut' => $i->getStatut(),
                'tauxCompletion' => $i->getTauxCompletion(),
                'presence' => $i->getPresence(),
                'session' => $this->presenter->sessionResume($i->getSession()),
                'certification' => $i->getCertificationValide() ? $this->presenter->certificationResume($i->getCertificationValide()) : null,
            ], $inscriptions),
        ];
    }
}
