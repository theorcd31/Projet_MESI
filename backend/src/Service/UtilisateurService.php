<?php

namespace App\Service;

use App\Entity\Role;
use App\Entity\Utilisateur;
use App\Exception\ApiProblemException;
use App\Repository\EntrepriseRepository;
use App\Repository\RoleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Administration des comptes et des rôles (RG01, RG15 : changement de rôle tracé).
 */
class UtilisateurService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RoleRepository $roles,
        private readonly EntrepriseRepository $entreprises,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ValidatorInterface $validator,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return array{0: Utilisateur, 1: ?string} utilisateur et mot de passe temporaire éventuel */
    public function creer(array $data): array
    {
        $u = new Utilisateur();
        $temporaire = null;
        if (empty($data['password'])) {
            $temporaire = 'Fa-'.bin2hex(random_bytes(5)).'!';
            $data['password'] = $temporaire;
        }
        $this->hydrater($u, $data, true);
        $this->em->persist($u);
        $this->em->flush();
        $this->audit->log(AuditLogger::UTILISATEUR_CREATION, ['utilisateur' => $u->getId(), 'role' => $u->getRoleCode()]);

        return [$u, $temporaire];
    }

    public function modifier(Utilisateur $u, array $data, Utilisateur $admin): Utilisateur
    {
        if ($u->getId() === $admin->getId() && ((isset($data['role']) && $data['role'] !== $u->getRoleCode()) || (\array_key_exists('actif', $data) && !$data['actif']))) {
            throw ApiProblemException::conflit('Vous ne pouvez pas modifier votre propre rôle ni désactiver votre propre compte.');
        }
        if ($u->isAnonymise()) {
            throw ApiProblemException::conflit('Un compte anonymisé n\'est plus modifiable.');
        }
        $ancienRole = $u->getRoleCode();
        $this->hydrater($u, $data, false);
        $this->em->flush();

        if ($ancienRole !== $u->getRoleCode()) {
            $this->audit->log(AuditLogger::CHANGEMENT_ROLE, ['utilisateur' => $u->getId(), 'de' => $ancienRole, 'vers' => $u->getRoleCode()]);
        }
        $this->audit->log(AuditLogger::UTILISATEUR_MODIFICATION, ['utilisateur' => $u->getId(), 'champs' => array_keys($data)]);

        return $u;
    }

    private function hydrater(Utilisateur $u, array $data, bool $creation): void
    {
        $violations = [];
        foreach (['nom', 'prenom', 'email', 'telephone'] as $champ) {
            if (\array_key_exists($champ, $data)) {
                $v = \is_string($data[$champ]) ? trim($data[$champ]) : null;
                'telephone' === $champ ? $u->setTelephone($v ?: null) : $u->{'set'.ucfirst($champ)}($v ?? '');
            }
        }
        if (\array_key_exists('role', $data) || $creation) {
            $role = \is_string($data['role'] ?? null) ? $this->roles->findOneBy(['code' => $data['role']]) : null;
            $role ? $u->setRole($role) : $violations[] = ['propertyPath' => 'role', 'message' => 'Rôle obligatoire parmi : '.implode(', ', Role::TOUS).' (RG01).'];
        }
        if (\array_key_exists('entreprise', $data)) {
            $ref = $data['entreprise'];
            $id = \is_array($ref) ? ($ref['id'] ?? null) : (\is_string($ref) && preg_match('#(\d+)$#', $ref, $m) ? (int) $m[1] : $ref);
            if (null === $id) {
                $u->setEntreprise(null);
            } else {
                $e = $this->entreprises->find((int) $id);
                $e ? $u->setEntreprise($e) : $violations[] = ['propertyPath' => 'entreprise', 'message' => 'Entreprise inconnue.'];
            }
        }
        if (\array_key_exists('actif', $data)) {
            $u->setActif((bool) $data['actif']);
        }
        if (!empty($data['deverrouiller'])) {
            $u->setVerrouilleJusqua(null)->setTentativesEchouees(0);
        }
        if (!empty($data['password'])) {
            if (!\is_string($data['password']) || mb_strlen($data['password']) < 12) {
                $violations[] = ['propertyPath' => 'password', 'message' => 'Le mot de passe doit contenir au moins 12 caractères.'];
            } else {
                $u->setMotDePasseHash($this->hasher->hashPassword($u, $data['password']));
            }
        }
        if ($u->hasRole(Role::CLIENT) && null === $u->getEntreprise()) {
            $violations[] = ['propertyPath' => 'entreprise', 'message' => 'Un client entreprise doit être rattaché à une entreprise.'];
        }
        foreach ($this->validator->validate($u) as $v) {
            $violations[] = ['propertyPath' => $v->getPropertyPath(), 'message' => (string) $v->getMessage()];
        }
        if ($violations) {
            $this->em->clear();
            throw ApiProblemException::validation($violations, implode("\n", array_map(fn ($v) => $v['propertyPath'].': '.$v['message'], $violations)));
        }
    }
}
