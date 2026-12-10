<?php

namespace App\Service;

use App\Entity\JournalAudit;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * RG15 : journalisation des actions sensibles (auteur, horodatage, IP, détails).
 */
class AuditLogger
{
    public const LOGIN_SUCCES = 'LOGIN_SUCCES';
    public const LOGIN_ECHEC = 'LOGIN_ECHEC';
    public const COMPTE_VERROUILLE = 'COMPTE_VERROUILLE';
    public const LOGOUT = 'LOGOUT';
    public const INSCRIPTION = 'INSCRIPTION';
    public const INSCRIPTION_REFUSEE = 'INSCRIPTION_REFUSEE';
    public const DESISTEMENT = 'DESISTEMENT';
    public const EVALUATION_BROUILLON = 'EVALUATION_BROUILLON';
    public const EVALUATION_VALIDATION = 'EVALUATION_VALIDATION';
    public const EVALUATION_MODIFICATION = 'EVALUATION_MODIFICATION';
    public const CERTIFICATION_EMISE = 'CERTIFICATION_EMISE';
    public const CERTIFICATION_TELECHARGEMENT = 'CERTIFICATION_TELECHARGEMENT';
    public const EXPORT = 'EXPORT';
    public const EXPORT_DONNEES_PERSONNELLES = 'EXPORT_DONNEES_PERSONNELLES';
    public const RECTIFICATION = 'RECTIFICATION';
    public const CONSENTEMENT = 'CONSENTEMENT';
    public const DEMANDE_RGPD = 'DEMANDE_RGPD';
    public const ANONYMISATION = 'ANONYMISATION';
    public const UTILISATEUR_CREATION = 'UTILISATEUR_CREATION';
    public const UTILISATEUR_MODIFICATION = 'UTILISATEUR_MODIFICATION';
    public const CHANGEMENT_ROLE = 'CHANGEMENT_ROLE';
    public const TRANSITION_SESSION = 'TRANSITION_SESSION';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RequestStack $requestStack,
        private readonly Security $security,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Enregistre immédiatement l'entrée (flush) : une trace d'échec doit survivre à l'annulation
     * de la transaction métier.
     */
    public function log(string $action, array $details = [], ?Utilisateur $auteur = null): void
    {
        $auteur ??= ($u = $this->security->getUser()) instanceof Utilisateur ? $u : null;
        $ip = $this->requestStack->getMainRequest()?->getClientIp();

        $entree = new JournalAudit($auteur, $action, $details, $ip);
        $this->em->persist($entree);
        $this->em->flush();

        $this->logger->info('[audit] '.$action, ['utilisateur' => $auteur?->getId(), 'ip' => $ip] + $details);
    }
}
