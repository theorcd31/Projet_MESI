<?php

namespace App\Service;

use App\Entity\Inscription;
use App\Entity\Role;
use App\Entity\Session;
use App\Entity\Utilisateur;
use App\Exception\ApiProblemException;
use App\Message\ConfirmationInscriptionMessage;
use App\Repository\InscriptionRepository;
use App\Repository\UtilisateurRepository;
use App\Security\Voter\PerimetreEntreprise;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * CU-02 : inscription à une session (RG03, RG07, RG08) et désistement.
 */
class InscriptionService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly InscriptionRepository $inscriptions,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly WorkflowInterface $sessionStateMachine,
        private readonly MessageBusInterface $bus,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Détermine l'apprenant concerné selon le rôle du demandeur :
     * apprenant → lui-même ; client → un salarié de son entreprise (RG07) ; gestion → n'importe quel apprenant.
     */
    public function resoudreApprenant(Utilisateur $demandeur, ?int $idApprenant): Utilisateur
    {
        if ($demandeur->hasRole(Role::APPRENANT)) {
            if (null !== $idApprenant && $idApprenant !== $demandeur->getId()) {
                throw ApiProblemException::interdit('Un apprenant ne peut inscrire que lui-même.');
            }

            return $demandeur;
        }

        if (!$demandeur->hasRole(Role::CLIENT) && !$demandeur->hasRole(Role::RESPONSABLE) && !$demandeur->hasRole(Role::ADMIN)) {
            throw ApiProblemException::interdit('Votre rôle ne permet pas d\'inscrire un apprenant.');
        }
        if (null === $idApprenant) {
            throw ApiProblemException::validation([['propertyPath' => 'idApprenant', 'message' => 'L\'apprenant à inscrire est obligatoire.']], 'L\'apprenant à inscrire est obligatoire.');
        }
        $apprenant = $this->utilisateurs->find($idApprenant);
        if (null === $apprenant || $apprenant->isAnonymise()) {
            // Pour un client, ne pas révéler l'existence d'un compte hors périmètre.
            throw $demandeur->hasRole(Role::CLIENT)
                ? ApiProblemException::interdit('Cet apprenant n\'appartient pas à votre entreprise (RG07).')
                : ApiProblemException::introuvable('Apprenant introuvable.');
        }
        if ($demandeur->hasRole(Role::CLIENT) && !PerimetreEntreprise::couvre($demandeur, $apprenant)) {
            throw ApiProblemException::interdit('Cet apprenant n\'appartient pas à votre entreprise (RG07).');
        }
        if (!$apprenant->hasRole(Role::APPRENANT) || !$apprenant->isActif()) {
            throw ApiProblemException::validation([['propertyPath' => 'idApprenant', 'message' => 'Seul un apprenant actif peut être inscrit.']], 'Seul un apprenant actif peut être inscrit.');
        }

        return $apprenant;
    }

    /**
     * RG03 : transaction + verrou pessimiste sur la session, contrôle des places,
     * passage automatique au statut COMPLETE à la dernière place.
     */
    public function inscrire(int $sessionId, Utilisateur $apprenant, Utilisateur $demandeur): Inscription
    {
        try {
            $inscription = $this->transaction(fn (EntityManagerInterface $em) => $this->inscrireDansTransaction($em, $sessionId, $apprenant));
        } catch (ApiProblemException $e) {
            // Post-condition d'échec : aucune écriture métier, mais la tentative est journalisée.
            $this->audit->log(AuditLogger::INSCRIPTION_REFUSEE, ['session' => $sessionId, 'apprenant' => $apprenant->getId(), 'motif' => $e->getMessage()], $demandeur);
            throw $e;
        }

        $this->audit->log(AuditLogger::INSCRIPTION, [
            'inscription' => $inscription->getId(),
            'session' => $sessionId,
            'apprenant' => $apprenant->getId(),
        ], $demandeur);

        // Publication du courriel de confirmation APRÈS validation de la transaction.
        $this->bus->dispatch(new ConfirmationInscriptionMessage($inscription->getId()));

        return $inscription;
    }

    private function inscrireDansTransaction(EntityManagerInterface $em, int $sessionId, Utilisateur $apprenant): Inscription
    {
        $session = $em->find(Session::class, $sessionId, LockMode::PESSIMISTIC_WRITE);
        if (null === $session) {
            throw ApiProblemException::introuvable('Session introuvable.');
        }

        // RG08 : une seule inscription (active) par apprenant et par session.
        $existante = $this->inscriptions->findOneBy(['utilisateur' => $apprenant, 'session' => $session]);
        if (null !== $existante && Inscription::ANNULEE !== $existante->getStatut()) {
            throw new ApiProblemException(409, 'Cet apprenant est déjà inscrit à cette session (RG08).', 'Inscription existante', [], ['X-Inscription-Id' => (string) $existante->getId()]);
        }

        if (Session::COMPLETE === $session->getStatut()) {
            throw ApiProblemException::conflit('Session complète : plus aucune place disponible.');
        }
        if (Session::OUVERTE !== $session->getStatut() || $session->getDateDebut() <= new \DateTimeImmutable('today')) {
            throw ApiProblemException::interdit('Cette session n\'est pas ouverte aux inscriptions.');
        }

        // RG03 : comptage en base après verrouillage.
        $occupees = $this->inscriptions->compterPlacesOccupees($session);
        if ($occupees >= $session->getCapacite()) {
            throw ApiProblemException::conflit('Session complète : plus aucune place disponible.');
        }

        if (null !== $existante) {
            // Réinscription après désistement : la ligne existante est réactivée (index unique RG08).
            $inscription = $existante->setStatut(Inscription::CONFIRMEE)->setDateInscription(new \DateTimeImmutable());
        } else {
            $inscription = new Inscription($apprenant, $session);
            $em->persist($inscription);
        }
        $em->flush();

        // A1 : dernière place → COMPLETE.
        if ($occupees + 1 >= $session->getCapacite() && $this->sessionStateMachine->can($session, 'completer')) {
            $this->sessionStateMachine->apply($session, 'completer');
            $em->flush();
        }

        return $inscription;
    }

    /** Désistement : statut ANNULEE, la session repasse OUVERTE si elle était complète. */
    public function desister(Inscription $inscription, Utilisateur $demandeur): void
    {
        if (Inscription::ANNULEE === $inscription->getStatut()) {
            throw ApiProblemException::conflit('Cette inscription est déjà annulée.');
        }
        $session = $inscription->getSession();
        if (!\in_array($session->getStatut(), [Session::OUVERTE, Session::COMPLETE, Session::BROUILLON], true)
            || $session->getDateDebut() <= new \DateTimeImmutable('today')) {
            throw ApiProblemException::interdit('Désistement impossible : la session a déjà commencé ou est terminée.');
        }

        $this->transaction(function () use ($inscription, $session): void {
            $inscription->setStatut(Inscription::ANNULEE);
            $this->em->flush();
            if (Session::COMPLETE === $session->getStatut() && $this->sessionStateMachine->can($session, 'rouvrir')) {
                $this->sessionStateMachine->apply($session, 'rouvrir');
                $this->em->flush();
            }
        });

        $this->audit->log(AuditLogger::DESISTEMENT, ['inscription' => $inscription->getId(), 'session' => $session->getId()], $demandeur);
    }

    /**
     * Transaction explicite (wrapInTransaction fermerait l'EntityManager en cas d'erreur
     * et empêcherait de journaliser l'échec).
     */
    private function transaction(callable $travail): mixed
    {
        $connexion = $this->em->getConnection();
        $connexion->beginTransaction();
        try {
            $resultat = $travail($this->em);
            $connexion->commit();

            return $resultat;
        } catch (\Throwable $e) {
            $connexion->rollBack();
            throw $e;
        }
    }
}
