<?php

namespace App\Controller;

use App\Entity\JournalAudit;
use App\Entity\Role;
use App\Entity\Utilisateur;
use App\Exception\ApiProblemException;
use App\Http\Pagination;
use App\Http\Presenter;
use App\Repository\JournalAuditRepository;
use App\Repository\RoleRepository;
use App\Repository\UtilisateurRepository;
use App\Service\UtilisateurService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Administration : comptes, rôles et journal d'audit. La lecture des comptes est ouverte au
 * responsable formation (matrice § 1.9 : apprenants et formateurs), l'écriture à l'administrateur.
 */
#[Route('/api/v1')]
class AdminController extends ApiController
{
    public function __construct(
        private readonly UtilisateurRepository $utilisateurs,
        private readonly RoleRepository $roles,
        private readonly JournalAuditRepository $journal,
        private readonly UtilisateurService $service,
        private readonly Presenter $presenter,
    ) {
    }

    #[Route('/admin/utilisateurs', name: 'admin_utilisateurs', methods: ['GET'])]
    public function liste(Request $request): JsonResponse
    {
        $admin = $this->isGranted(Role::ADMIN);
        if (!$admin && !$this->isGranted(Role::RESPONSABLE)) {
            throw ApiProblemException::interdit('Réservé à l\'administration.');
        }
        $role = $request->query->get('role') ? strtoupper((string) $request->query->get('role')) : null;
        if (!$admin && !\in_array($role, [Role::APPRENANT, Role::FORMATEUR], true)) {
            throw ApiProblemException::interdit('Le responsable formation ne consulte que les apprenants et les formateurs (?role=ROLE_APPRENANT|ROLE_FORMATEUR).');
        }
        $p = Pagination::depuis($request);
        [$liste, $total] = $this->utilisateurs->rechercher($request->query->get('q'), $role, (int) $request->query->get('entreprise') ?: null, $p->offset(), $p->itemsPerPage);

        return $this->collection(array_map($admin ? $this->presenter->utilisateurAdmin(...) : $this->presenter->utilisateur(...), $liste), $total, $p);
    }

    #[Route('/admin/utilisateurs/{id}', name: 'admin_utilisateur', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function detail(int $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(Role::ADMIN);

        return $this->json($this->presenter->utilisateurAdmin($this->trouver($id)));
    }

    #[Route('/admin/utilisateurs', name: 'admin_utilisateur_creer', methods: ['POST'])]
    public function creer(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(Role::ADMIN);
        [$u, $temporaire] = $this->service->creer($this->corps($request));
        $data = $this->presenter->utilisateurAdmin($u);
        if ($temporaire) {
            $data['motDePasseTemporaire'] = $temporaire;
        }

        return $this->json($data, 201, ['Location' => '/api/v1/admin/utilisateurs/'.$u->getId()]);
    }

    #[Route('/admin/utilisateurs/{id}', name: 'admin_utilisateur_modifier', requirements: ['id' => '\d+'], methods: ['PATCH', 'PUT'])]
    public function modifier(int $id, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(Role::ADMIN);
        $u = $this->service->modifier($this->trouver($id), $this->corps($request), $this->utilisateur());

        return $this->json($this->presenter->utilisateurAdmin($u));
    }

    #[Route('/admin/roles', name: 'admin_roles', methods: ['GET'])]
    public function roles(): JsonResponse
    {
        $this->denyAccessUnlessGranted(Role::ADMIN);
        $liste = array_map(fn (Role $r) => ['id' => $r->getId(), 'code' => $r->getCode(), 'libelle' => $r->getLibelle(), 'description' => $r->getDescription()], $this->roles->findAll());

        return $this->collection($liste, \count($liste));
    }

    /** Journal d'audit paginé (RG15), du plus récent au plus ancien. ?action=LOGIN_ECHEC&utilisateur=ID */
    #[Route('/admin/audit', name: 'admin_audit', methods: ['GET'])]
    public function audit(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(Role::ADMIN);
        $p = Pagination::depuis($request, 50);
        $criteres = [];
        if ($action = $request->query->get('action')) {
            $criteres['action'] = strtoupper((string) $action);
        }
        if ($uid = (int) $request->query->get('utilisateur')) {
            $criteres['utilisateur'] = $uid;
        }
        $liste = $this->journal->findBy($criteres, ['horodatage' => 'DESC', 'id' => 'DESC'], $p->itemsPerPage, $p->offset());
        $total = $this->journal->count($criteres);

        return $this->collection(array_map(fn (JournalAudit $j) => [
            'id' => $j->getId(),
            'action' => $j->getAction(),
            'horodatage' => Presenter::dateHeure($j->getHorodatage()),
            'adresseIp' => $j->getAdresseIp(),
            'utilisateur' => $j->getUtilisateur() ? $this->presenter->utilisateurResume($j->getUtilisateur()) + ['role' => $j->getUtilisateur()->getRoleCode()] : null,
            'details' => $j->getDetails(),
        ], $liste), $total, $p);
    }

    /** Formateurs (pour l'affectation aux sessions) — admin et responsable. */
    #[Route('/formateurs', name: 'formateurs', methods: ['GET'])]
    public function formateurs(): JsonResponse
    {
        if (!$this->isGranted(Role::ADMIN) && !$this->isGranted(Role::RESPONSABLE)) {
            throw ApiProblemException::interdit('Réservé à la gestion.');
        }
        [$liste, $total] = $this->utilisateurs->rechercher(null, Role::FORMATEUR, null, 0, 100);

        return $this->collection(array_map(fn (Utilisateur $u) => $this->presenter->utilisateurResume($u) + [
            'habilitations' => array_values(array_map($this->presenter->competence(...), $u->getHabilitations()->toArray())),
        ], $liste), $total);
    }

    private function trouver(int $id): Utilisateur
    {
        return $this->utilisateurs->find($id) ?? throw ApiProblemException::introuvable('Utilisateur introuvable.');
    }
}
