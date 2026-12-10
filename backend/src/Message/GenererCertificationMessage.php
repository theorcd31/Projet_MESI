<?php

namespace App\Message;

/**
 * Demande de génération (ou régénération) du document d'une inscription (CU-04).
 */
final class GenererCertificationMessage
{
    public function __construct(public readonly int $inscriptionId)
    {
    }
}
