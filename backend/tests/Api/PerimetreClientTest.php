<?php

namespace App\Tests\Api;

use App\Entity\Utilisateur;
use App\Tests\ApiTestCase;

/**
 * RG07 / RG16 : le client entreprise est limité aux apprenants de SON entreprise.
 */
final class PerimetreClientTest extends ApiTestCase
{
    public function testSalariesLimitesALEntrepriseDuClient(): void
    {
        $client = $this->utilisateur('client@formactiv.fr');
        $idEntreprise = $client->getEntreprise()->getId();
        $token = $this->token('client@formactiv.fr');

        [$code, $corps] = $this->api('GET', '/entreprise/salaries', $token);
        self::assertSame(200, $code);
        self::assertGreaterThan(0, $corps['totalItems']);
        foreach ($corps['member'] as $salarie) {
            $u = $this->em()->find(Utilisateur::class, $salarie['id']);
            self::assertSame($idEntreprise, $u->getEntreprise()?->getId(), 'Fuite hors périmètre : '.$salarie['email']);
        }
    }

    public function testClientNePeutPasInscrireUnApprenantDUneAutreEntreprise(): void
    {
        $client = $this->utilisateur('client@formactiv.fr');
        $token = $this->token('client@formactiv.fr');
        $etranger = current(array_filter(
            $this->em()->getRepository(Utilisateur::class)->findAll(),
            fn (Utilisateur $u) => 'ROLE_APPRENANT' === $u->getRoleCode() && null !== $u->getEntreprise() && $u->getEntreprise()->getId() !== $client->getEntreprise()->getId(),
        ));
        $salarie = current(array_filter(
            $this->em()->getRepository(Utilisateur::class)->findAll(),
            fn (Utilisateur $u) => 'ROLE_APPRENANT' === $u->getRoleCode() && $u->getEntreprise()?->getId() === $client->getEntreprise()->getId() && 'apprenant@formactiv.fr' !== $u->getEmail(),
        ));
        $session = $this->sessionOuvertePour($salarie);

        [$code] = $this->api('POST', '/sessions/'.$session->getId().'/inscriptions', $token, ['idApprenant' => $etranger->getId()]);
        self::assertSame(403, $code);

        [$code] = $this->api('POST', '/sessions/'.$session->getId().'/inscriptions', $token, ['idApprenant' => $salarie->getId()]);
        self::assertSame(201, $code);
    }

    public function testClientNeVoitQueSonEntreprise(): void
    {
        $client = $this->utilisateur('client@formactiv.fr');
        $token = $this->token('client@formactiv.fr');

        [$code, $corps] = $this->api('GET', '/entreprises', $token);
        self::assertSame(200, $code);
        self::assertSame(1, $corps['totalItems']);
        self::assertSame($client->getEntreprise()->getId(), $corps['member'][0]['id']);
    }

    public function testExportCsvLimiteAuPerimetreEtTrace(): void
    {
        $client = $this->utilisateur('client@formactiv.fr');
        $token = $this->token('client@formactiv.fr');

        $this->client->request('GET', '/api/v1/exports/inscriptions?format=csv', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('text/csv', $this->client->getResponse()->headers->get('Content-Type'));
        $lignes = array_filter(explode("\n", trim(substr($this->client->getResponse()->getContent(), 3))));
        array_shift($lignes);
        self::assertNotEmpty($lignes);
        foreach ($lignes as $ligne) {
            self::assertStringContainsString($client->getEntreprise()->getRaisonSociale(), $ligne);
        }

        // RG16 : trace nominative de l'export.
        $trace = $this->em()->getRepository(\App\Entity\JournalAudit::class)->findOneBy(['action' => 'EXPORT'], ['id' => 'DESC']);
        self::assertSame($client->getId(), $trace->getUtilisateur()->getId());
    }

    public function testApprenantNePeutPasExporter(): void
    {
        [$code] = $this->api('GET', '/exports/inscriptions?format=csv', $this->token('apprenant@formactiv.fr'));
        self::assertSame(403, $code);
    }
}
