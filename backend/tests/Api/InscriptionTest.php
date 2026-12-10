<?php

namespace App\Tests\Api;

use App\Entity\Session;
use App\Tests\ApiTestCase;

/**
 * CU-02 : inscription (RG03, RG08) — 201, 409 doublon, 409 complète, 403 session non ouverte.
 */
final class InscriptionTest extends ApiTestCase
{
    public function testInscriptionPuisDoublon(): void
    {
        $token = $this->token('apprenant@formactiv.fr');
        $session = $this->sessionOuvertePour($this->utilisateur('apprenant@formactiv.fr'));
        $placesAvant = $session->getPlacesRestantes();

        [$code, $corps] = $this->api('POST', '/sessions/'.$session->getId().'/inscriptions', $token, []);
        self::assertSame(201, $code);
        self::assertSame('CONFIRMEE', $corps['statut']);
        self::assertSame($placesAvant - 1, $corps['session']['placesRestantes']);

        // RG08 : deuxième inscription à la même session.
        [$code, $corps] = $this->api('POST', '/sessions/'.$session->getId().'/inscriptions', $token, []);
        self::assertSame(409, $code);
        self::assertStringContainsString('RG08', $corps['detail']);
    }

    public function testSessionCompleteRenvoie409(): void
    {
        $token = $this->token('apprenant@formactiv.fr');
        $complete = $this->session(fn (Session $s) => Session::COMPLETE === $s->getStatut()
            && $s->getInscriptions()->filter(fn ($i) => 'apprenant@formactiv.fr' === $i->getUtilisateur()->getEmail())->isEmpty());

        [$code, $corps] = $this->api('POST', '/sessions/'.$complete->getId().'/inscriptions', $token, []);
        self::assertSame(409, $code);
        self::assertStringContainsString('complète', $corps['detail']);
    }

    public function testDernierePlacePassageAutomatiqueEnCompletePuis409(): void
    {
        $responsable = $this->token('responsable@formactiv.fr');
        $session = $this->session(fn (Session $s) => Session::OUVERTE === $s->getStatut() && 1 === $s->getPlacesRestantes());
        $inscrits = array_map(fn ($i) => $i->getUtilisateur()->getId(), $session->getInscriptions()->toArray());
        $candidats = array_values(array_filter(
            $this->em()->getRepository(\App\Entity\Utilisateur::class)->findAll(),
            fn ($u) => 'ROLE_APPRENANT' === $u->getRoleCode() && $u->isActif() && !\in_array($u->getId(), $inscrits, true),
        ));

        [$code, $corps] = $this->api('POST', '/sessions/'.$session->getId().'/inscriptions', $responsable, ['idApprenant' => $candidats[0]->getId()]);
        self::assertSame(201, $code);
        self::assertSame('COMPLETE', $corps['session']['statut'], 'A1 : la dernière place fait passer la session en COMPLETE.');

        [$code] = $this->api('POST', '/sessions/'.$session->getId().'/inscriptions', $responsable, ['idApprenant' => $candidats[1]->getId()]);
        self::assertSame(409, $code);
    }

    public function testSessionNonOuverteRenvoie403(): void
    {
        $token = $this->token('apprenant@formactiv.fr');
        $enCours = $this->session(fn (Session $s) => Session::EN_COURS === $s->getStatut());

        [$code] = $this->api('POST', '/sessions/'.$enCours->getId().'/inscriptions', $token, []);
        self::assertSame(403, $code);
    }

    public function testDesistementRouvreUneSessionComplete(): void
    {
        $token = $this->token('apprenant@formactiv.fr');
        [, $liste] = $this->api('GET', '/me/inscriptions', $token);
        $inscription = current(array_filter($liste['member'], fn ($i) => 'COMPLETE' === $i['session']['statut'] && 'CONFIRMEE' === $i['statut']));
        self::assertNotFalse($inscription, 'Claire doit être inscrite à une session complète (fixtures).');

        [$code] = $this->api('DELETE', '/inscriptions/'.$inscription['id'], $token);
        self::assertSame(204, $code);

        [, $session] = $this->api('GET', '/sessions/'.$inscription['session']['id'], $token);
        self::assertSame('OUVERTE', $session['statut']);
        self::assertSame(1, $session['placesRestantes']);
    }

    public function testFormateurNePeutPasInscrire(): void
    {
        $token = $this->token('formateur@formactiv.fr');
        $session = $this->sessionOuvertePour($this->utilisateur('apprenant@formactiv.fr'));
        [$code] = $this->api('POST', '/sessions/'.$session->getId().'/inscriptions', $token, ['idApprenant' => $this->utilisateur('apprenant@formactiv.fr')->getId()]);
        self::assertSame(403, $code);
    }
}
