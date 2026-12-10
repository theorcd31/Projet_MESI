<?php

namespace App\Message;

/**
 * Envoi du courriel de confirmation d'inscription, publié après validation de la transaction.
 */
final class ConfirmationInscriptionMessage
{
    public function __construct(public readonly int $inscriptionId)
    {
    }
}
