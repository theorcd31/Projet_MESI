<?php

namespace App\Controller;

use App\Entity\Certification;
use App\Exception\ApiProblemException;
use App\Repository\CertificationRepository;
use App\Security\Voter\CertificationVoter;
use App\Service\AuditLogger;
use App\Service\CertificationService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Téléchargement des documents : l'utilisateur authentifié obtient une URL signée (15 min)
 * qui permet ensuite de récupérer le PDF sans en-tête Authorization (lien direct / nouvel onglet).
 */
#[Route('/api/v1/certifications')]
class CertificationController extends ApiController
{
    public function __construct(
        private readonly CertificationRepository $certifications,
        private readonly CertificationService $service,
        private readonly AuditLogger $audit,
    ) {
    }

    #[Route('/{id}/download-url', name: 'certifications_url', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function urlTelechargement(int $id): JsonResponse
    {
        $c = $this->trouver($id);
        $this->denyAccessUnlessGranted(CertificationVoter::TELECHARGER, $c, 'Vous n\'avez pas accès à ce document.');
        if (Certification::VALIDE !== $c->getStatut()) {
            throw ApiProblemException::introuvable('Ce document a été invalidé.');
        }

        return $this->json($this->service->urlSignee($c));
    }

    #[Route('/{id}/file', name: 'certifications_fichier', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function fichier(int $id, Request $request): BinaryFileResponse
    {
        if (!$this->service->signatureValide($id, $request->query->get('expires'), $request->query->get('signature'))) {
            throw ApiProblemException::interdit('Lien de téléchargement invalide ou expiré.');
        }
        $c = $this->trouver($id);
        $chemin = $this->service->fichier($c);
        $this->audit->log(AuditLogger::CERTIFICATION_TELECHARGEMENT, ['certification' => $c->getId()], $c->getInscription()->getUtilisateur());

        $reponse = new BinaryFileResponse($chemin, 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
        $reponse->setContentDisposition(
            $request->query->getBoolean('inline') ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            strtolower($c->getTypeDocument()).'-'.$c->getNumero().'.pdf',
        );

        return $reponse;
    }

    private function trouver(int $id): Certification
    {
        return $this->certifications->find($id) ?? throw ApiProblemException::introuvable('Document introuvable.');
    }
}
