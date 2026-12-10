<?php

namespace App\Service;

use App\Entity\RefreshToken;
use App\Entity\Utilisateur;
use App\Exception\ApiProblemException;
use App\Repository\RefreshTokenRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Authentification par e-mail / mot de passe, verrouillage après 5 échecs et gestion
 * des jetons de rafraîchissement (opaques, stockés hachés, rotation à chaque usage).
 */
class AuthService
{
    public const MAX_TENTATIVES = 5;
    public const DUREE_VERROU = '+15 minutes';
    public const DUREE_REFRESH = '+7 days';
    private const MESSAGE_GENERIQUE = 'Identifiants invalides.';

    public function __construct(
        private readonly UtilisateurRepository $utilisateurs,
        private readonly RefreshTokenRepository $refreshTokens,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly EntityManagerInterface $em,
        private readonly AuditLogger $audit,
    ) {
    }

    public function authentifier(string $email, string $motDePasse): Utilisateur
    {
        $email = mb_strtolower(trim($email));
        $u = '' !== $email ? $this->utilisateurs->findOneBy(['email' => $email]) : null;

        if (null === $u || $u->isAnonymise()) {
            // Hachage factice : temps de réponse comparable, sans révéler l'existence du compte.
            $this->hasher->hashPassword(new Utilisateur(), $motDePasse);
            $this->audit->log(AuditLogger::LOGIN_ECHEC, ['email' => $email, 'motif' => 'compte_inconnu']);
            throw new ApiProblemException(401, self::MESSAGE_GENERIQUE, 'Unauthorized');
        }

        if ($u->isVerrouille()) {
            $this->audit->log(AuditLogger::LOGIN_ECHEC, ['email' => $email, 'motif' => 'compte_verrouille'], $u);
            $attente = max(1, $u->getVerrouilleJusqua()->getTimestamp() - time());
            throw new ApiProblemException(423, 'Trop de tentatives infructueuses : compte temporairement verrouillé. Réessayez dans quelques minutes.', 'Locked', [], ['Retry-After' => (string) $attente]);
        }

        if (!$this->hasher->isPasswordValid($u, $motDePasse)) {
            $u->setTentativesEchouees($u->getTentativesEchouees() + 1);
            $details = ['email' => $email, 'motif' => 'mot_de_passe', 'tentatives' => $u->getTentativesEchouees()];
            if ($u->getTentativesEchouees() >= self::MAX_TENTATIVES) {
                $u->setVerrouilleJusqua(new \DateTimeImmutable(self::DUREE_VERROU));
                $u->setTentativesEchouees(0);
                $this->em->flush();
                $this->audit->log(AuditLogger::COMPTE_VERROUILLE, ['email' => $email], $u);
            }
            $this->em->flush();
            $this->audit->log(AuditLogger::LOGIN_ECHEC, $details, $u);
            throw new ApiProblemException(401, self::MESSAGE_GENERIQUE, 'Unauthorized');
        }

        if (!$u->isActif()) {
            $this->audit->log(AuditLogger::LOGIN_ECHEC, ['email' => $email, 'motif' => 'compte_inactif'], $u);
            throw new ApiProblemException(401, self::MESSAGE_GENERIQUE, 'Unauthorized');
        }

        $u->setTentativesEchouees(0)->setVerrouilleJusqua(null)->setDateDerniereConnexion(new \DateTimeImmutable());
        if ($this->hasher->needsRehash($u)) {
            $u->setMotDePasseHash($this->hasher->hashPassword($u, $motDePasse));
        }
        $this->em->flush();
        $this->audit->log(AuditLogger::LOGIN_SUCCES, ['email' => $email], $u);

        return $u;
    }

    /** Crée un jeton de rafraîchissement et renvoie sa valeur brute (à placer en cookie). */
    public function creerRefreshToken(Utilisateur $u): array
    {
        $brut = bin2hex(random_bytes(32));
        $expire = new \DateTimeImmutable(self::DUREE_REFRESH);
        $this->em->persist(new RefreshToken($u, hash('sha256', $brut), $expire));
        $this->em->flush();

        return [$brut, $expire];
    }

    /**
     * Consomme un jeton de rafraîchissement (rotation) : renvoie [utilisateur, nouveauJeton, expiration].
     */
    public function rafraichir(?string $brut): array
    {
        $jeton = $brut ? $this->refreshTokens->findOneBy(['empreinte' => hash('sha256', $brut)]) : null;
        if (null === $jeton || $jeton->isExpire()) {
            if ($jeton) {
                $this->em->remove($jeton);
                $this->em->flush();
            }
            throw new ApiProblemException(401, 'Session expirée, veuillez vous reconnecter.', 'Unauthorized');
        }
        $u = $jeton->getUtilisateur();
        $this->em->remove($jeton);
        $this->em->flush();
        if (!$u->isActif() || $u->isAnonymise() || $u->isVerrouille()) {
            throw new ApiProblemException(401, 'Session expirée, veuillez vous reconnecter.', 'Unauthorized');
        }
        [$nouveau, $expire] = $this->creerRefreshToken($u);

        return [$u, $nouveau, $expire];
    }

    public function revoquer(?string $brut): ?Utilisateur
    {
        if (!$brut) {
            return null;
        }
        $jeton = $this->refreshTokens->findOneBy(['empreinte' => hash('sha256', $brut)]);
        if (!$jeton) {
            return null;
        }
        $u = $jeton->getUtilisateur();
        $this->em->remove($jeton);
        $this->em->flush();

        return $u;
    }
}
