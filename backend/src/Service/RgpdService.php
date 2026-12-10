<?php

namespace App\Service;

use App\Entity\Consentement;
use App\Entity\DemandeRgpd;
use App\Entity\JournalAudit;
use App\Entity\Utilisateur;
use App\Exception\ApiProblemException;
use App\Http\Presenter;
use App\Repository\ConsentementRepository;
use App\Repository\DemandeRgpdRepository;
use App\Repository\InscriptionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * CU-05 : droits des personnes (accès/portabilité, rectification, consentements RG14, demandes).
 */
class RgpdService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ConsentementRepository $consentements,
        private readonly DemandeRgpdRepository $demandes,
        private readonly InscriptionRepository $inscriptions,
        private readonly Presenter $presenter,
        private readonly AuditLogger $audit,
    ) {
    }

    /** État courant de chaque finalité (dernière action enregistrée). */
    public function consentements(Utilisateur $u): array
    {
        $historique = $this->consentements->findBy(['utilisateur' => $u], ['dateAction' => 'ASC', 'id' => 'ASC']);
        $etat = [];
        foreach (Consentement::FINALITES as $code => $libelle) {
            $etat[$code] = ['finalite' => $code, 'libelle' => $libelle, 'accorde' => false, 'dateAction' => null, 'versionTexte' => Consentement::VERSION_TEXTE];
        }
        foreach ($historique as $c) {
            if (isset($etat[$c->getFinalite()])) {
                $etat[$c->getFinalite()] = array_merge($etat[$c->getFinalite()], [
                    'accorde' => $c->isAccorde(),
                    'dateAction' => Presenter::dateHeure($c->getDateAction()),
                    'versionTexte' => $c->getVersionTexte(),
                ]);
            }
        }

        return array_values($etat);
    }

    /** RG14 : chaque changement crée une nouvelle ligne horodatée (preuve). */
    public function definirConsentement(Utilisateur $u, string $finalite, mixed $accorde): array
    {
        if (!isset(Consentement::FINALITES[$finalite])) {
            throw ApiProblemException::introuvable('Finalité inconnue.');
        }
        if (!\is_bool($accorde)) {
            throw ApiProblemException::validation([['propertyPath' => 'accorde', 'message' => 'Le champ « accorde » doit être un booléen.']]);
        }
        $this->em->persist(new Consentement($u, $finalite, $accorde));
        $this->em->flush();
        $this->audit->log(AuditLogger::CONSENTEMENT, ['finalite' => $finalite, 'accorde' => $accorde], $u);

        foreach ($this->consentements($u) as $c) {
            if ($c['finalite'] === $finalite) {
                return $c;
            }
        }

        return [];
    }

    public function demande(DemandeRgpd $d): array
    {
        return [
            'id' => $d->getId(),
            'type' => $d->getType(),
            'statut' => $d->getStatut(),
            'dateDemande' => Presenter::dateHeure($d->getDateDemande()),
            'dateEcheance' => Presenter::date($d->getDateEcheance()),
            'reponse' => $d->getReponse(),
        ];
    }

    /** @return list<array> */
    public function demandes(Utilisateur $u): array
    {
        return array_map($this->demande(...), $this->demandes->findBy(['utilisateur' => $u], ['dateDemande' => 'DESC']));
    }

    public function creerDemande(Utilisateur $u, mixed $type): DemandeRgpd
    {
        if (!\is_string($type) || !\in_array($type, DemandeRgpd::TYPES, true)) {
            throw ApiProblemException::validation([['propertyPath' => 'type', 'message' => 'Type de demande inconnu (ACCES, EFFACEMENT, LIMITATION ou PORTABILITE).']]);
        }
        $existante = $this->demandes->findOneBy(['utilisateur' => $u, 'type' => $type, 'statut' => DemandeRgpd::OUVERTE]);
        if (null !== $existante) {
            throw ApiProblemException::conflit(sprintf('Une demande identique est déjà en cours (échéance le %s).', $existante->getDateEcheance()->format('d/m/Y')));
        }
        $demande = new DemandeRgpd($u, $type);
        $this->em->persist($demande);
        $this->em->flush();
        $this->audit->log(AuditLogger::DEMANDE_RGPD, ['demande' => $demande->getId(), 'type' => $type], $u);

        return $demande;
    }

    /** Droit d'accès / portabilité : export structuré de toutes les données de la personne. */
    public function exportDonnees(Utilisateur $u): array
    {
        $inscriptions = [];
        foreach ($this->inscriptions->pourApprenant($u) as $i) {
            $inscriptions[] = $this->presenter->inscription($i) + [
                'evaluations' => array_values(array_map(fn ($e) => $this->presenter->evaluation($e) + ['competence' => $e->getCompetence()->getLibelle()], $i->getEvaluations()->toArray())),
                'certifications' => array_values(array_map($this->presenter->certificationResume(...), $i->getCertifications()->toArray())),
            ];
        }
        $journal = $this->em->getRepository(JournalAudit::class)->findBy(['utilisateur' => $u], ['horodatage' => 'DESC'], 200);

        $this->audit->log(AuditLogger::EXPORT_DONNEES_PERSONNELLES, [], $u);

        return [
            'genereLe' => Presenter::dateHeure(new \DateTimeImmutable()),
            'responsableTraitement' => 'FORMACTIV — dpo@formactiv.fr',
            'profil' => $this->presenter->utilisateur($u) + [
                'dateCreation' => Presenter::dateHeure($u->getDateCreation()),
                'dateDerniereConnexion' => Presenter::dateHeure($u->getDateDerniereConnexion()),
            ],
            'inscriptions' => $inscriptions,
            'consentements' => $this->consentements($u),
            'historiqueConsentements' => array_map(fn (Consentement $c) => [
                'finalite' => $c->getFinalite(), 'accorde' => $c->isAccorde(),
                'dateAction' => Presenter::dateHeure($c->getDateAction()), 'versionTexte' => $c->getVersionTexte(),
            ], $this->consentements->findBy(['utilisateur' => $u], ['dateAction' => 'ASC'])),
            'demandesRgpd' => $this->demandes($u),
            'journalConnexions' => array_map(fn (JournalAudit $j) => [
                'action' => $j->getAction(), 'horodatage' => Presenter::dateHeure($j->getHorodatage()), 'adresseIp' => $j->getAdresseIp(),
            ], $journal),
            'finalitesEtConservation' => [
                ['categorie' => 'Identité et contact', 'finalite' => 'Gestion du compte et des inscriptions', 'conservation' => '3 ans après la dernière activité'],
                ['categorie' => 'Évaluations et certifications', 'finalite' => 'Preuve de formation', 'conservation' => '10 ans'],
                ['categorie' => 'Journal de connexion', 'finalite' => 'Sécurité', 'conservation' => '6 mois'],
            ],
        ];
    }
}
