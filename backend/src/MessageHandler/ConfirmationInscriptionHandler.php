<?php

namespace App\MessageHandler;

use App\Message\ConfirmationInscriptionMessage;
use App\Repository\InscriptionRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

/**
 * Envoi du courriel récapitulatif d'inscription (MAILER_DSN=null://null en local : message journalisé).
 */
#[AsMessageHandler]
final class ConfirmationInscriptionHandler
{
    public function __construct(
        private readonly InscriptionRepository $inscriptions,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(ConfirmationInscriptionMessage $message): void
    {
        $inscription = $this->inscriptions->find($message->inscriptionId);
        if (null === $inscription) {
            return;
        }
        $session = $inscription->getSession();
        $apprenant = $inscription->getUtilisateur();

        $email = (new Email())
            ->from('ne-pas-repondre@formactiv.fr')
            ->to($apprenant->getEmail())
            ->subject('Confirmation de votre inscription — '.$session->getFormation()->getIntitule())
            ->text(sprintf(
                "Bonjour %s,\n\nVotre inscription à la session « %s » du %s au %s (%s) est confirmée.\n\nL'équipe FORMACTIV",
                $apprenant->getPrenom(),
                $session->getFormation()->getIntitule(),
                $session->getDateDebut()->format('d/m/Y'),
                $session->getDateFin()->format('d/m/Y'),
                $session->getLieu(),
            ));
        $this->mailer->send($email);
        $this->logger->info('Courriel de confirmation envoyé', ['inscription' => $inscription->getId(), 'destinataire' => $apprenant->getEmail()]);
    }
}
