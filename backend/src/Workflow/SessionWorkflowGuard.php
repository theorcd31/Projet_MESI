<?php

namespace App\Workflow;

use App\Entity\Role;
use App\Entity\Session;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Gardes du cycle de vie d'une session (§ 1.8).
 */
final class SessionWorkflowGuard implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.session.guard.ouvrir' => 'gardeOuvrir',
            'workflow.session.guard.completer' => 'gardeCompleter',
            'workflow.session.guard.rouvrir' => 'gardeRouvrir',
            'workflow.session.guard.cloturer' => 'gardeCloturer',
        ];
    }

    /** RG02 : formation existante + au moins un formateur habilité sur une compétence visée. */
    public function gardeOuvrir(GuardEvent $event): void
    {
        /** @var Session $session */
        $session = $event->getSubject();
        $formation = $session->getFormation();
        if (null === $formation) {
            $event->addTransitionBlocker(new TransitionBlocker('La session doit être rattachée à une formation (RG02).', 'rg02_formation'));
            return;
        }
        $visees = array_map(fn ($c) => $c->getId(), $formation->getCompetences()->toArray());
        foreach ($session->getFormateurs() as $formateur) {
            if (!$formateur->hasRole(Role::FORMATEUR)) {
                continue;
            }
            foreach ($formateur->getHabilitations() as $competence) {
                if (\in_array($competence->getId(), $visees, true)) {
                    return;
                }
            }
        }
        $event->addTransitionBlocker(new TransitionBlocker(
            'Au moins un formateur habilité sur une compétence visée par la formation doit être affecté (RG02).',
            'rg02_formateur',
        ));
    }

    public function gardeCompleter(GuardEvent $event): void
    {
        if ($event->getSubject()->getPlacesRestantes() > 0) {
            $event->addTransitionBlocker(new TransitionBlocker('Il reste des places disponibles.', 'places_disponibles'));
        }
    }

    public function gardeRouvrir(GuardEvent $event): void
    {
        /** @var Session $session */
        $session = $event->getSubject();
        if ($session->getPlacesRestantes() <= 0) {
            $event->addTransitionBlocker(new TransitionBlocker('Aucune place disponible.', 'aucune_place'));
        }
    }

    /** Clôture possible uniquement une fois la date de fin dépassée. */
    public function gardeCloturer(GuardEvent $event): void
    {
        if (!$event->getSubject()->isTerminee()) {
            $event->addTransitionBlocker(new TransitionBlocker('La date de fin de la session n\'est pas encore dépassée.', 'date_fin'));
        }
    }
}
