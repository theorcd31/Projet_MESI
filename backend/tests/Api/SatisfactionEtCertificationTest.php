<?php

namespace App\Tests\Api;

use App\Entity\Satisfaction;
use App\Tests\ApiTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * RG10 (une seule réponse à l'enquête) et téléchargement des documents par URL signée.
 */
final class SatisfactionEtCertificationTest extends ApiTestCase
{
    public function testRg10UneSeuleReponseParInscription(): void
    {
        $token = $this->token('apprenant@formactiv.fr');
        [, $liste] = $this->api('GET', '/me/inscriptions', $token);
        $cible = current(array_filter($liste['member'], fn ($i) => null === $i['satisfaction'] && 'CONFIRMEE' === $i['statut']
            && \in_array($i['session']['statut'], ['CLOTUREE', 'ARCHIVEE'], true)));
        self::assertNotFalse($cible, 'Les fixtures doivent laisser une enquête sans réponse à Claire.');

        [$code] = $this->api('POST', '/inscriptions/'.$cible['id'].'/satisfaction', $token, ['note' => 5, 'commentaire' => 'Très bien']);
        self::assertSame(201, $code);

        [$code, $corps] = $this->api('POST', '/inscriptions/'.$cible['id'].'/satisfaction', $token, ['note' => 4]);
        self::assertSame(409, $code);
        self::assertStringContainsString('RG10', $corps['detail']);
    }

    public function testRg10GarantiParLIndexUniqueEnBase(): void
    {
        $em = $this->em();
        $existante = $em->getRepository(Satisfaction::class)->findOneBy([]);
        $doublon = (new Satisfaction($existante->getInscription()))->setNote(3);
        $em->persist($doublon);

        $this->expectException(UniqueConstraintViolationException::class);
        $em->flush();
    }

    public function testTelechargementParUrlSigneeEtRefusPourUnTiers(): void
    {
        $token = $this->token('apprenant@formactiv.fr');
        [$code, $liste] = $this->api('GET', '/me/certifications', $token);
        self::assertSame(200, $code);
        self::assertGreaterThan(0, $liste['totalItems']);
        $idCertif = $liste['member'][0]['id'];

        [$code, $lien] = $this->api('GET', '/certifications/'.$idCertif.'/download-url', $token);
        self::assertSame(200, $code);
        self::assertStringContainsString('signature=', $lien['url']);

        $this->client->request('GET', $lien['url']);
        self::assertResponseIsSuccessful();
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));

        // Signature altérée → 403.
        $this->client->request('GET', $lien['url'].'0');
        self::assertResponseStatusCodeSame(403);

        // Un autre apprenant n'obtient pas d'URL.
        [$code] = $this->api('GET', '/certifications/'.$idCertif.'/download-url', $this->autreApprenant());
        self::assertSame(403, $code);
    }

    private function autreApprenant(): string
    {
        $autre = current(array_filter(
            $this->em()->getRepository(\App\Entity\Utilisateur::class)->findAll(),
            fn ($u) => 'ROLE_APPRENANT' === $u->getRoleCode() && null === $u->getEntreprise() && $u->isActif() && !$u->isAnonymise() && $u->getDateDerniereConnexion() > new \DateTimeImmutable('-1 year'),
        ));

        return $this->token($autre->getEmail());
    }
}
