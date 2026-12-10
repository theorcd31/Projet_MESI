<?php

namespace App\Controller;

use App\Entity\Certification;
use App\Entity\Inscription;
use App\Http\Pagination;
use App\Http\Presenter;
use App\Repository\InscriptionRepository;
use App\Service\AuditLogger;
use App\Service\RgpdService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Espace personnel de l'utilisateur connecté : profil, inscriptions, documents, droits RGPD.
 */
#[Route('/api/v1/me')]
class MeController extends ApiController
{
    public function __construct(
        private readonly InscriptionRepository $inscriptions,
        private readonly RgpdService $rgpd,
        private readonly EntityManagerInterface $em,
        private readonly Presenter $presenter,
        private readonly AuditLogger $audit,
    ) {
    }

    #[Route('', name: 'me', methods: ['GET'])]
    public function me(): JsonResponse
    {
        return $this->json($this->presenter->utilisateur($this->utilisateur()));
    }

    /** Droit de rectification (effet immédiat, tracé). */
    #[Route('', name: 'me_modifier', methods: ['PATCH', 'PUT'])]
    public function modifier(Request $request): JsonResponse
    {
        $u = $this->utilisateur();
        $data = $this->corps($request);
        $modifies = [];
        foreach (['nom', 'prenom', 'telephone'] as $champ) {
            if (\array_key_exists($champ, $data)) {
                $valeur = \is_string($data[$champ]) ? trim($data[$champ]) : null;
                if ('telephone' === $champ) {
                    $u->setTelephone('' === $valeur ? null : $valeur);
                } else {
                    $u->{'set'.ucfirst($champ)}($valeur ?? '');
                }
                $modifies[] = $champ;
            }
        }
        $this->valider($u);
        $this->em->flush();
        $this->audit->log(AuditLogger::RECTIFICATION, ['champs' => $modifies], $u);

        return $this->json($this->presenter->utilisateur($u));
    }

    /** Inscriptions de l'apprenant (avec session et formation). ?statut=CONFIRMEE,ANNULEE */
    #[Route('/inscriptions', name: 'me_inscriptions', methods: ['GET'])]
    public function inscriptions(Request $request): JsonResponse
    {
        $liste = $this->inscriptions->pourApprenant($this->utilisateur());
        if ($statut = $request->query->get('statut')) {
            $statuts = explode(',', strtoupper((string) $statut));
            $liste = array_filter($liste, fn (Inscription $i) => \in_array($i->getStatut(), $statuts, true));
        }
        $p = Pagination::depuis($request, 100);

        return $this->collection(array_map($this->presenter->inscription(...), $p->decouper($liste)), \count($liste), $p);
    }

    /** Documents valides de l'apprenant. ?typeDocument=CERTIFICAT|ATTESTATION */
    #[Route('/certifications', name: 'me_certifications', methods: ['GET'])]
    public function certifications(Request $request): JsonResponse
    {
        $liste = [];
        foreach ($this->inscriptions->pourApprenant($this->utilisateur()) as $i) {
            foreach ($i->getCertifications() as $c) {
                if (Certification::VALIDE === $c->getStatut()) {
                    $liste[] = $c;
                }
            }
        }
        if ($type = $request->query->get('typeDocument')) {
            $liste = array_filter($liste, fn (Certification $c) => $c->getTypeDocument() === strtoupper((string) $type));
        }
        usort($liste, fn (Certification $a, Certification $b) => $b->getDateObtention() <=> $a->getDateObtention());
        $p = Pagination::depuis($request, 100);

        return $this->collection(array_map($this->presenter->certification(...), $p->decouper($liste)), \count($liste), $p);
    }

    /** Droit d'accès / portabilité : export JSON de toutes les données de la personne. */
    #[Route('/donnees-personnelles', name: 'me_donnees', methods: ['GET'])]
    public function donneesPersonnelles(): JsonResponse
    {
        $reponse = $this->json($this->rgpd->exportDonnees($this->utilisateur()));
        $reponse->headers->set('Content-Disposition', 'inline; filename="mes-donnees-formactiv.json"');

        return $reponse;
    }

    #[Route('/consentements', name: 'me_consentements', methods: ['GET'])]
    public function consentements(): JsonResponse
    {
        $liste = $this->rgpd->consentements($this->utilisateur());

        return $this->collection($liste, \count($liste));
    }

    #[Route('/consentements/{finalite}', name: 'me_consentement', methods: ['PUT', 'PATCH'])]
    public function consentement(string $finalite, Request $request): JsonResponse
    {
        $data = $this->corps($request);

        return $this->json($this->rgpd->definirConsentement($this->utilisateur(), strtoupper($finalite), $data['accorde'] ?? null));
    }

    #[Route('/demandes-rgpd', name: 'me_demandes', methods: ['GET'])]
    public function demandes(): JsonResponse
    {
        $liste = $this->rgpd->demandes($this->utilisateur());

        return $this->collection($liste, \count($liste));
    }

    #[Route('/demandes-rgpd', name: 'me_demande_creer', methods: ['POST'])]
    public function creerDemande(Request $request): JsonResponse
    {
        $data = $this->corps($request);
        $demande = $this->rgpd->creerDemande($this->utilisateur(), isset($data['type']) && \is_string($data['type']) ? strtoupper($data['type']) : null);

        return $this->json($this->rgpd->demande($demande), 201);
    }
}
