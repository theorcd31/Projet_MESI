<?php

namespace App\Tests\Api;

use App\Tests\ApiTestCase;

/**
 * Authentification JWT, message d'erreur générique, verrouillage (§ 2.2 flux 1, RG15).
 */
final class AuthTest extends ApiTestCase
{
    public function testLoginOkRenvoieJetonUtilisateurEtCookieRefresh(): void
    {
        [$code, $corps] = $this->api('POST', '/auth/login', null, ['email' => 'apprenant@formactiv.fr', 'password' => self::MOT_DE_PASSE]);

        self::assertSame(200, $code);
        self::assertNotEmpty($corps['token']);
        self::assertSame('ROLE_APPRENANT', $corps['user']['role']);
        self::assertSame('Claire', $corps['user']['prenom']);
        self::assertArrayNotHasKey('motDePasseHash', $corps['user']);

        $cookie = $this->client->getResponse()->headers->getCookies()[0] ?? null;
        self::assertNotNull($cookie);
        self::assertSame('refresh_token', $cookie->getName());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('strict', $cookie->getSameSite());
        self::assertSame('/api/v1/auth', $cookie->getPath());
    }

    public function testChaqueCompteDeDemoPeutSeConnecter(): void
    {
        foreach ([
            'admin@formactiv.fr' => 'ROLE_ADMIN',
            'responsable@formactiv.fr' => 'ROLE_RESPONSABLE',
            'formateur@formactiv.fr' => 'ROLE_FORMATEUR',
            'apprenant@formactiv.fr' => 'ROLE_APPRENANT',
            'client@formactiv.fr' => 'ROLE_CLIENT',
        ] as $email => $role) {
            [, $me] = $this->api('GET', '/me', $this->token($email));
            self::assertSame($role, $me['role'], $email);
        }
    }

    public function testLoginKoRenvoie401GeneriqueSansReveler(): void
    {
        [$code, $corps] = $this->api('POST', '/auth/login', null, ['email' => 'apprenant@formactiv.fr', 'password' => 'mauvais']);
        self::assertSame(401, $code);
        self::assertSame('application/problem+json', $this->client->getResponse()->headers->get('Content-Type'));
        $messageCompteExistant = $corps['detail'];

        [$code, $corps] = $this->api('POST', '/auth/login', null, ['email' => 'inconnu@nulle-part.fr', 'password' => 'mauvais']);
        self::assertSame(401, $code);
        self::assertSame($messageCompteExistant, $corps['detail'], 'Le message ne doit pas révéler l\'existence du compte.');
    }

    public function testVerrouillageApresCinqEchecs(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            [$code] = $this->api('POST', '/auth/login', null, ['email' => 'formateur@formactiv.fr', 'password' => 'faux-'.$i]);
            self::assertSame(401, $code);
        }
        // Même avec le bon mot de passe, le compte est verrouillé.
        [$code] = $this->api('POST', '/auth/login', null, ['email' => 'formateur@formactiv.fr', 'password' => self::MOT_DE_PASSE]);
        self::assertSame(423, $code);
    }

    public function testRouteProtegeeSansJeton(): void
    {
        [$code] = $this->api('GET', '/me');
        self::assertSame(401, $code);
    }

    public function testRefreshPuisLogout(): void
    {
        $this->api('POST', '/auth/login', null, ['email' => 'client@formactiv.fr', 'password' => self::MOT_DE_PASSE]);
        [$code, $corps] = $this->api('POST', '/auth/refresh');
        self::assertSame(200, $code);
        self::assertNotEmpty($corps['token']);

        [$code] = $this->api('POST', '/auth/logout');
        self::assertSame(204, $code);
        [$code] = $this->api('POST', '/auth/refresh');
        self::assertSame(401, $code);
    }
}
