<?php

namespace App\MessageHandler;

use App\Message\GenererCertificationMessage;
use App\Repository\InscriptionRepository;
use App\Service\CertificationService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Worker de génération des documents (rejoué 3 fois puis file « failed » en mode asynchrone).
 */
#[AsMessageHandler]
final class GenererCertificationHandler
{
    public function __construct(
        private readonly InscriptionRepository $inscriptions,
        private readonly CertificationService $certifications,
    ) {
    }

    public function __invoke(GenererCertificationMessage $message): void
    {
        $inscription = $this->inscriptions->find($message->inscriptionId);
        if (null !== $inscription) {
            $this->certifications->emettre($inscription);
        }
    }
}
