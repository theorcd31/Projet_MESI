<?php

namespace App\Tests;

use App\Entity\Inscription;
use App\Entity\Session;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Outils communs aux tests fonctionnels de l'API (connexion JWT, requêtes JSON, accès aux fixtures).
 */
abstract class ApiTestCase extends WebTestCase
{
    public const MOT_DE_PASSE = 'Formactiv2026!';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function token(string $email): string
    {
        $this->client->request('POST', '/api/v1/auth/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => self::MOT_DE_PASSE]));
        self::assertResponseIsSuccessful('Connexion impossible pour '.$email);

        return json_decode($this->client->getResponse()->getContent(), true)['token'];
    }

    /** @return array{0: int, 1: array|null} code HTTP et corps décodé */
    protected function api(string $methode, string $uri, ?string $token = null, ?array $corps = null): array
    {
        $serveur = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($token) {
            $serveur['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        $this->client->request($methode, '/api/v1'.$uri, server: $serveur, content: null === $corps ? null : json_encode($corps));
        $reponse = $this->client->getResponse();

        return [$reponse->getStatusCode(), json_decode((string) $reponse->getContent(), true)];
    }

    protected function utilisateur(string $email): Utilisateur
    {
        return $this->em()->getRepository(Utilisateur::class)->findOneBy(['email' => $email]);
    }

    /** Première session correspondant au filtre. */
    protected function session(callable $filtre): Session
    {
        foreach ($this->em()->getRepository(Session::class)->findBy([], ['id' => 'ASC']) as $s) {
            if ($filtre($s)) {
                return $s;
            }
        }
        self::fail('Aucune session ne correspond au filtre dans les fixtures.');
    }

    /** Session ouverte, à venir, avec au moins 2 places, où l'utilisateur n'est pas inscrit. */
    protected function sessionOuvertePour(Utilisateur $u): Session
    {
        return $this->session(fn (Session $s) => Session::OUVERTE === $s->getStatut()
            && $s->getPlacesRestantes() >= 2
            && $s->getDateDebut() > new \DateTimeImmutable('today')
            && $s->getInscriptions()->filter(fn (Inscription $i) => $i->getUtilisateur()->getId() === $u->getId())->isEmpty());
    }
}
