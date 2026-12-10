<?php

namespace App\DataFixtures;

use App\Entity\Competence;
use App\Entity\Consentement;
use App\Entity\DemandeRgpd;
use App\Entity\Entreprise;
use App\Entity\Evaluation;
use App\Entity\Formation;
use App\Entity\Inscription;
use App\Entity\JournalAudit;
use App\Entity\Role;
use App\Entity\Satisfaction;
use App\Entity\Session;
use App\Entity\Utilisateur;
use App\Service\CertificationService;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Jeu de données fictif et cohérent, daté relativement à « aujourd'hui » (PROJET.md § 5).
 * Mot de passe commun des comptes : Formactiv2026!
 */
class AppFixtures extends Fixture
{
    public const MOT_DE_PASSE = 'Formactiv2026!';

    private Generator $faker;
    private \DateTimeImmutable $aujourdhui;
    private string $hash;
    /** @var array<string, Role> */
    private array $roles = [];
    /** @var array<string, Competence> */
    private array $competences = [];
    /** @var list<Utilisateur> */
    private array $apprenants = [];
    private ObjectManager $om;

    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
        private readonly CertificationService $certifications,
        private readonly string $storageDir,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->om = $manager;
        // Les PDF d'un chargement précédent ne correspondent plus à aucune certification.
        (new Filesystem())->remove($this->storageDir.'/certifications');
        $this->faker = Factory::create('fr_FR');
        $this->faker->seed(2026);
        mt_srand(2026);
        $this->aujourdhui = new \DateTimeImmutable('today');
        // Un seul calcul argon2id, réutilisé pour tous les comptes fictifs (même mot de passe).
        $this->hash = $this->hasher->hashPassword(new Utilisateur(), self::MOT_DE_PASSE);

        $this->creerRoles();
        $entreprises = $this->creerEntreprises();
        $this->creerCompetences();
        $formations = $this->creerFormations();
        [$formateurs, $claire, $client] = $this->creerUtilisateurs($entreprises);
        $this->habiliter($formateurs);
        $manager->flush();

        $sessions = $this->creerSessions($formations, $formateurs);
        $manager->flush();

        $this->inscrire($sessions, $claire);
        $manager->flush();

        $this->evaluer($sessions, $claire);
        $manager->flush();

        $this->emettreDocuments($sessions, $claire);
        $this->creerSatisfactions($sessions, $claire);
        $this->creerRgpd($claire);
        $this->creerJournal([$claire, $client, ...$formateurs]);
        $manager->flush();
    }

    // -------------------------------------------------------------------------

    private function creerRoles(): void
    {
        foreach ([
            Role::ADMIN => ['Administrateur', 'Gestion des comptes, des rôles et du paramétrage'],
            Role::RESPONSABLE => ['Responsable formation', 'Pilotage du catalogue, des sessions et des inscriptions'],
            Role::FORMATEUR => ['Formateur', 'Animation des sessions et évaluation des compétences'],
            Role::APPRENANT => ['Apprenant', 'Inscription aux sessions et suivi de son parcours'],
            Role::CLIENT => ['Client entreprise', 'Suivi des salariés de son entreprise'],
        ] as $code => [$libelle, $description]) {
            $this->roles[$code] = new Role($code, $libelle, $description);
            $this->om->persist($this->roles[$code]);
        }
    }

    /** @return list<Entreprise> */
    private function creerEntreprises(): array
    {
        $donnees = [
            ['Nexalis Industries', '41235678900021', '12 rue de la République', '69002', 'Lyon', 'rh@nexalis.fr', '04 72 10 20 30'],
            ['Batiplus Construction', '52348791200018', '4 boulevard Guist\'hau', '44000', 'Nantes', 'formation@batiplus.fr', '02 40 55 66 77'],
            ['Méditerranée Santé', '63451289700035', '87 avenue du Prado', '13008', 'Marseille', 'contact@medsante.fr', '04 91 22 33 44'],
            ['Orion Logistique', '74562310400012', '3 rue Nationale', '59000', 'Lille', 'rh@orion-logistique.fr', '03 20 11 22 33'],
            ['Cabinet Vauban Conseil', '85673421500027', '25 rue de Rivoli', '75004', 'Paris', 'contact@vauban-conseil.fr', '01 42 00 11 22'],
        ];
        $liste = [];
        foreach ($donnees as [$rs, $siret, $adresse, $cp, $ville, $mail, $tel]) {
            $e = (new Entreprise())->setRaisonSociale($rs)->setSiret($siret)->setAdresse($adresse)
                ->setCodePostal($cp)->setVille($ville)->setEmailContact($mail)->setTelephone($tel);
            $this->om->persist($e);
            $liste[] = $e;
        }

        return $liste;
    }

    private function creerCompetences(): void
    {
        $donnees = [
            ['CYB-01', 'Identifier les menaces et vulnérabilités courantes', 'RNCP'],
            ['CYB-02', 'Sécuriser un poste de travail et les accès', 'RNCP'],
            ['CYB-03', 'Réagir à un incident de sécurité', 'RNCP'],
            ['AGI-01', 'Appliquer le cadre Scrum', 'RNCP'],
            ['AGI-02', 'Piloter un flux de travail Kanban', 'INTERNE'],
            ['AGI-03', 'Animer les cérémonies agiles', 'INTERNE'],
            ['DEV-01', 'Intégrer une interface web accessible (HTML/CSS)', 'RNCP'],
            ['DEV-02', 'Développer une interface dynamique (JavaScript, Vue.js)', 'RNCP'],
            ['DEV-03', 'Développer une API REST sécurisée', 'RNCP'],
            ['DEV-04', 'Concevoir et exploiter une base de données relationnelle', 'RNCP'],
            ['XLS-01', 'Analyser des données avec les tableaux croisés dynamiques', 'INTERNE'],
            ['XLS-02', 'Maîtriser les fonctions avancées d\'Excel', 'INTERNE'],
            ['XLS-03', 'Automatiser des tâches avec les macros', 'INTERNE'],
            ['COM-01', 'Rédiger des écrits professionnels efficaces', 'INTERNE'],
            ['COM-02', 'Prendre la parole en public', 'INTERNE'],
            ['MAN-01', 'Conduire les entretiens professionnels', 'RNCP'],
            ['MAN-02', 'Déléguer et accompagner son équipe', 'RNCP'],
            ['RGP-01', 'Appliquer les principes du RGPD', 'RNCP'],
            ['RGP-02', 'Tenir le registre et mener une AIPD', 'RNCP'],
            ['DAT-01', 'Modéliser des données dans Power BI', 'INTERNE'],
            ['DAT-02', 'Construire des mesures DAX et des tableaux de bord', 'INTERNE'],
        ];
        foreach ($donnees as [$code, $libelle, $type]) {
            $c = (new Competence())->setCode($code)->setLibelle($libelle)->setTypeReferentiel($type)
                ->setDescription('Être capable de : '.mb_strtolower(mb_substr($libelle, 0, 1)).mb_substr($libelle, 1).'.');
            $this->om->persist($c);
            $this->competences[$code] = $c;
        }
    }

    /** @return list<Formation> */
    private function creerFormations(): array
    {
        $donnees = [
            ['Cybersécurité – Fondamentaux', 'Informatique', 21, 'HYBRIDE', 1450, ['CYB-01', 'CYB-02', 'CYB-03'],
                'Comprendre les principales menaces (hameçonnage, rançongiciels, ingénierie sociale), adopter les bons réflexes et savoir réagir face à un incident. Nombreux ateliers pratiques sur poste de travail.',
                'Utilisation courante d\'un ordinateur et d\'Internet.'],
            ['Gestion de projet agile', 'Management', 14, 'PRESENTIEL', 1200, ['AGI-01', 'AGI-02', 'AGI-03'],
                'Maîtriser les rôles, artefacts et cérémonies de Scrum, piloter un flux Kanban et faciliter l\'amélioration continue d\'une équipe projet.',
                'Avoir participé à au moins un projet en équipe.'],
            ['Développement Web Full Stack', 'Informatique', 70, 'HYBRIDE', 3900, ['DEV-01', 'DEV-02', 'DEV-03', 'DEV-04'],
                'Parcours intensif : intégration accessible, application Vue.js, API REST avec Symfony et base de données relationnelle. Réalisation d\'un projet fil rouge.',
                'Bases d\'algorithmique et d\'un langage de programmation.'],
            ['Excel avancé', 'Bureautique', 14, 'DISTANCIEL', 690, ['XLS-01', 'XLS-02', 'XLS-03'],
                'Exploiter pleinement Excel : tableaux croisés dynamiques, fonctions de recherche et conditionnelles avancées, automatisation par macros.',
                'Maîtrise des fonctions de base d\'Excel.'],
            ['Communication professionnelle', 'Communication', 14, 'PRESENTIEL', 850, ['COM-01', 'COM-02'],
                'Gagner en impact à l\'écrit comme à l\'oral : structurer ses messages, adapter son discours et gérer son trac lors des prises de parole.',
                null],
            ['Management d\'équipe – Prise de poste', 'Management', 21, 'PRESENTIEL', 1650, ['MAN-01', 'MAN-02', 'COM-02'],
                'Réussir sa prise de poste de manager : conduire les entretiens, fixer des objectifs, déléguer et accompagner la montée en compétences.',
                'Occuper ou prendre prochainement une fonction d\'encadrement.'],
            ['RGPD et protection des données', 'Juridique', 7, 'DISTANCIEL', 780, ['RGP-01', 'RGP-02'],
                'Connaître les obligations issues du RGPD, tenir le registre des traitements et savoir quand mener une analyse d\'impact (AIPD).',
                null],
            ['Analyse de données avec Power BI', 'Data', 21, 'HYBRIDE', 1390, ['DAT-01', 'DAT-02', 'XLS-01'],
                'Importer, modéliser et visualiser des données dans Power BI, créer des mesures DAX et publier des tableaux de bord interactifs.',
                'Bonne pratique d\'Excel (tableaux croisés dynamiques).'],
        ];
        $liste = [];
        foreach ($donnees as [$intitule, $categorie, $duree, $modalite, $prix, $codes, $description, $prerequis]) {
            $f = (new Formation())->setIntitule($intitule)->setCategorie($categorie)->setDureeHeures($duree)
                ->setModalite($modalite)->setPrixHt($prix)->setDescription($description)->setPrerequis($prerequis)
                ->setStatut('PUBLIEE')->setDateCreation($this->aujourdhui->modify('-'.mt_rand(300, 600).' days'));
            foreach ($codes as $code) {
                $f->addCompetence($this->competences[$code]);
            }
            $this->om->persist($f);
            $liste[] = $f;
        }

        return $liste;
    }

    /** @return array{0: list<Utilisateur>, 1: Utilisateur, 2: Utilisateur} */
    private function creerUtilisateurs(array $entreprises): array
    {
        $this->utilisateur('Lefèvre', 'Marc', 'admin@formactiv.fr', Role::ADMIN);
        $this->utilisateur('Bernard', 'Sophie', 'responsable@formactiv.fr', Role::RESPONSABLE);
        $this->utilisateur('Fontaine', 'Isabelle', 'isabelle.fontaine@formactiv.fr', Role::RESPONSABLE);

        $formateurs = [$this->utilisateur('Moreau', 'Julien', 'formateur@formactiv.fr', Role::FORMATEUR)];
        foreach ([['Dubois', 'Camille'], ['Laurent', 'Antoine'], ['Petit', 'Élodie'], ['Garnier', 'Nicolas'], ['Rousseau', 'Amandine']] as [$nom, $prenom]) {
            $formateurs[] = $this->utilisateur($nom, $prenom, $this->email($prenom, $nom, 'formactiv.fr'), Role::FORMATEUR);
        }

        $client = $this->utilisateur('Robert', 'Nathalie', 'client@formactiv.fr', Role::CLIENT, $entreprises[0]);
        $this->utilisateur('Chevalier', 'Laurent', 'laurent.chevalier@batiplus.fr', Role::CLIENT, $entreprises[1]);
        $this->utilisateur('Mercier', 'Sandrine', 'sandrine.mercier@medsante.fr', Role::CLIENT, $entreprises[2]);

        $claire = $this->utilisateur('Martin', 'Claire', 'apprenant@formactiv.fr', Role::APPRENANT, $entreprises[0]);
        $claire->setTelephone('06 12 34 56 78')->setDateNaissance(new \DateTimeImmutable('1994-03-17'))
            ->setDateCreation($this->aujourdhui->modify('-400 days'));

        $emails = [];
        for ($i = 0; $i < 59; ++$i) {
            $prenom = $this->faker->firstName();
            $nom = $this->faker->lastName();
            $entreprise = 0 === $i % 2 ? $entreprises[intdiv($i, 2) % \count($entreprises)] : null;
            $email = $this->email($prenom, $nom, $entreprise ? explode('@', $entreprise->getEmailContact())[1] : $this->faker->randomElement(['gmail.com', 'orange.fr', 'free.fr', 'outlook.fr', 'laposte.net']));
            while (isset($emails[$email])) {
                $email = preg_replace('/@/', mt_rand(1, 99).'@', $email, 1);
            }
            $emails[$email] = true;
            $u = $this->utilisateur($nom, $prenom, $email, Role::APPRENANT, $entreprise);
            $u->setTelephone($this->faker->boolean(70) ? $this->faker->mobileNumber() : null)
                ->setDateNaissance($this->faker->boolean(60) ? \DateTimeImmutable::createFromMutable($this->faker->dateTimeBetween('-58 years', '-20 years')) : null);
            $this->apprenants[] = $u;
        }

        // Compte inactif depuis plus de 3 ans : cible de la purge RG13 (app:rgpd:purge).
        $inactif = $this->utilisateur('Perrin', 'Gérard', 'gerard.perrin@wanadoo.fr', Role::APPRENANT);
        $inactif->setDateCreation($this->aujourdhui->modify('-5 years'))->setDateDerniereConnexion($this->aujourdhui->modify('-4 years'));

        return [$formateurs, $claire, $client];
    }

    private function utilisateur(string $nom, string $prenom, string $email, string $role, ?Entreprise $entreprise = null): Utilisateur
    {
        $u = (new Utilisateur())->setNom($nom)->setPrenom($prenom)->setEmail($email)
            ->setRole($this->roles[$role])->setEntreprise($entreprise)->setMotDePasseHash($this->hash)
            ->setDateCreation($this->aujourdhui->modify('-'.mt_rand(120, 900).' days'))
            ->setDateDerniereConnexion($this->aujourdhui->modify('-'.mt_rand(0, 60).' days')->setTime(mt_rand(8, 18), mt_rand(0, 59)));
        $this->om->persist($u);

        return $u;
    }

    private function email(string $prenom, string $nom, string $domaine): string
    {
        $t = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
        $normaliser = fn (string $s) => preg_replace('/[^a-z0-9]+/', '-', trim($t->transliterate($s)));

        return trim($normaliser($prenom), '-').'.'.trim($normaliser($nom), '-').'@'.$domaine;
    }

    /** @param list<Utilisateur> $formateurs */
    private function habiliter(array $formateurs): void
    {
        $habilitations = [
            ['CYB-01', 'CYB-02', 'CYB-03', 'RGP-01', 'RGP-02', 'DEV-03'], // Julien Moreau (compte de démo)
            ['AGI-01', 'AGI-02', 'AGI-03', 'DEV-02', 'DEV-04'],
            ['XLS-01', 'XLS-02', 'XLS-03', 'DAT-01'],
            ['COM-01', 'COM-02', 'MAN-01', 'MAN-02'],
            ['DEV-01', 'DEV-02', 'DEV-03', 'DEV-04'],
            ['DAT-01', 'DAT-02', 'XLS-01', 'XLS-02'],
        ];
        foreach ($formateurs as $i => $f) {
            foreach ($habilitations[$i] as $code) {
                $f->addHabilitation($this->competences[$code]);
            }
        }
    }

    /**
     * ~26 sessions couvrant tous les statuts. Clés : [formation, début (j), durée (j), statut, capacité, formateurs, lieu].
     *
     * @return array<string, Session>
     */
    private function creerSessions(array $formations, array $formateurs): array
    {
        [$cyber, $agile, $web, $excel, $com, $management, $rgpd, $powerbi] = $formations;
        $F = $formateurs;
        $plan = [
            'archivee_cyber' => [$cyber, -210, 2, Session::ARCHIVEE, 12, [$F[0]], 'Lyon – Part-Dieu'],
            'archivee_excel' => [$excel, -180, 1, Session::ARCHIVEE, 10, [$F[2]], 'Classe virtuelle'],
            'cloturee_web' => [$web, -120, 11, Session::CLOTUREE, 14, [$F[4], $F[1]], 'Nantes – Île de Nantes'],
            'cloturee_agile' => [$agile, -75, 1, Session::CLOTUREE, 12, [$F[1]], 'Paris – La Défense'],
            'cloturee_com' => [$com, -45, 1, Session::CLOTUREE, 10, [$F[3]], 'Lyon – Confluence'],
            'cloturee_rgpd' => [$rgpd, -30, 0, Session::CLOTUREE, 15, [$F[0]], 'Classe virtuelle'],
            // Sessions de Julien Moreau terminées et à évaluer (compte de démo formateur).
            'a_evaluer_cyber' => [$cyber, -12, 2, Session::CLOTUREE, 12, [$F[0]], 'Lyon – Part-Dieu'],
            'a_evaluer_rgpd' => [$rgpd, -6, 0, Session::CLOTUREE, 10, [$F[0]], 'Classe virtuelle'],
            // En cours, date de fin dépassée : à clôturer par le responsable (démonstration du workflow).
            'a_cloturer_excel' => [$excel, -8, 1, Session::EN_COURS, 10, [$F[2]], 'Classe virtuelle'],
            'en_cours_powerbi' => [$powerbi, -2, 3, Session::EN_COURS, 10, [$F[5]], 'Lille – Euralille'],
            'en_cours_cyber' => [$cyber, -1, 2, Session::EN_COURS, 12, [$F[0]], 'Marseille – Joliette'],
            'ouverte_cyber' => [$cyber, 14, 2, Session::OUVERTE, 12, [$F[0]], 'Lyon – Part-Dieu'],
            'ouverte_agile' => [$agile, 21, 1, Session::OUVERTE, 12, [$F[1]], 'Paris – La Défense'],
            'ouverte_web' => [$web, 35, 11, Session::OUVERTE, 14, [$F[4]], 'Nantes – Île de Nantes'],
            'ouverte_excel' => [$excel, 10, 1, Session::OUVERTE, 10, [$F[2]], 'Classe virtuelle'],
            'ouverte_com' => [$com, 28, 1, Session::OUVERTE, 10, [$F[3]], 'Marseille – Joliette'],
            'ouverte_management' => [$management, 42, 2, Session::OUVERTE, 8, [$F[3]], 'Paris – Bastille'],
            'ouverte_rgpd' => [$rgpd, 18, 0, Session::OUVERTE, 15, [$F[0]], 'Classe virtuelle'],
            'ouverte_powerbi' => [$powerbi, 49, 2, Session::OUVERTE, 10, [$F[5]], 'Lille – Euralille'],
            'ouverte_web_distanciel' => [$web, 70, 11, Session::OUVERTE, 14, [$F[1], $F[4]], 'Classe virtuelle'],
            'derniere_place_cyber' => [$cyber, 60, 2, Session::OUVERTE, 12, [$F[0]], 'Paris – Bastille'],
            'complete_management' => [$management, 20, 2, Session::COMPLETE, 8, [$F[3]], 'Lyon – Confluence'],
            'complete_com' => [$com, 12, 1, Session::COMPLETE, 6, [$F[3]], 'Nantes – Île de Nantes'],
            'brouillon_powerbi' => [$powerbi, 100, 2, Session::BROUILLON, 10, [$F[5]], 'Lille – Euralille'],
            'brouillon_agile_sans_formateur' => [$agile, 90, 1, Session::BROUILLON, 12, [], 'Paris – La Défense'],
            'annulee_excel' => [$excel, 25, 1, Session::ANNULEE, 10, [$F[2]], 'Classe virtuelle'],
        ];

        $sessions = [];
        foreach ($plan as $cle => [$formation, $debut, $duree, $statut, $capacite, $animateurs, $lieu]) {
            $s = (new Session())->setFormation($formation)
                ->setDateDebut($this->aujourdhui->modify(sprintf('%+d days', $debut)))
                ->setDateFin($this->aujourdhui->modify(sprintf('%+d days', $debut + max(1, $duree))))
                ->setCapacite($capacite)->setLieu($lieu)
                ->setModalite('Classe virtuelle' === $lieu ? 'DISTANCIEL' : ('HYBRIDE' === $formation->getModalite() ? 'HYBRIDE' : 'PRESENTIEL'))
                ->setStatut($statut);
            foreach ($animateurs as $a) {
                $s->addFormateur($a);
            }
            $this->om->persist($s);
            $sessions[$cle] = $s;
        }

        return $sessions;
    }

    /** @param array<string, Session> $sessions */
    private function inscrire(array $sessions, Utilisateur $claire): void
    {
        // Parcours de Claire Martin : passé certifié, passé attesté, à évaluer, en cours, à venir, complète, désistement.
        $parcoursClaire = [
            'cloturee_agile' => Inscription::CONFIRMEE,
            'cloturee_com' => Inscription::CONFIRMEE,
            'a_evaluer_cyber' => Inscription::CONFIRMEE,
            'en_cours_powerbi' => Inscription::CONFIRMEE,
            'ouverte_rgpd' => Inscription::CONFIRMEE,
            'complete_management' => Inscription::CONFIRMEE,
            'ouverte_agile' => Inscription::ANNULEE,
        ];
        $remplissage = [
            'ouverte_excel' => 8, 'derniere_place_cyber' => 11, 'complete_management' => 8, 'complete_com' => 6,
            'a_evaluer_cyber' => 8, 'a_evaluer_rgpd' => 6,
        ];

        foreach ($sessions as $cle => $s) {
            $inscrits = [];
            if (isset($parcoursClaire[$cle])) {
                $inscrits[] = [$claire, $parcoursClaire[$cle]];
            }
            $cible = $remplissage[$cle] ?? match ($s->getStatut()) {
                Session::BROUILLON => 0,
                Session::ANNULEE => 3,
                Session::OUVERTE => (int) round($s->getCapacite() * mt_rand(20, 65) / 100),
                default => (int) round($s->getCapacite() * mt_rand(65, 100) / 100),
            };
            $candidats = $this->faker->randomElements($this->apprenants, min(\count($this->apprenants), $cible + 2));
            foreach ($candidats as $a) {
                $actifs = \count(array_filter($inscrits, fn ($x) => Inscription::ANNULEE !== $x[1]));
                if ($actifs >= $cible) {
                    break;
                }
                $inscrits[] = [$a, Session::ANNULEE === $s->getStatut() ? Inscription::ANNULEE : (mt_rand(1, 100) <= 4 ? Inscription::EN_ATTENTE_VALIDATION : Inscription::CONFIRMEE)];
            }
            // Quelques désistements sur les sessions ouvertes.
            if (Session::OUVERTE === $s->getStatut() && !isset($remplissage[$cle]) && mt_rand(0, 1)) {
                $autre = $this->faker->randomElement($this->apprenants);
                if (!\in_array($autre, array_column($inscrits, 0), true)) {
                    $inscrits[] = [$autre, Inscription::ANNULEE];
                }
            }

            foreach ($inscrits as [$apprenant, $statut]) {
                $i = new Inscription($apprenant, $s);
                $date = $s->getDateDebut()->modify('-'.mt_rand(5, 45).' days')->setTime(mt_rand(8, 20), mt_rand(0, 59));
                $i->setStatut(Session::EN_COURS === $s->getStatut() || Session::CLOTUREE === $s->getStatut() || Session::ARCHIVEE === $s->getStatut()
                    ? (Inscription::ANNULEE === $statut ? $statut : Inscription::CONFIRMEE) : $statut)
                    ->setDateInscription(min($date, (new \DateTimeImmutable())->modify('-'.mt_rand(1, 60).' days')));
                if (Session::EN_COURS === $s->getStatut() && Inscription::CONFIRMEE === $i->getStatut()) {
                    $total = max(1, $s->getDateFin()->diff($s->getDateDebut())->days);
                    $ecoule = min($total, $this->aujourdhui->diff($s->getDateDebut())->days);
                    $i->setTauxCompletion((int) round($ecoule * 100 / $total))->setPresence(true);
                } elseif (\in_array($s->getStatut(), [Session::CLOTUREE, Session::ARCHIVEE], true) && Inscription::CONFIRMEE === $i->getStatut()) {
                    $i->setTauxCompletion(90);
                }
                $this->om->persist($i);
            }
        }
    }

    /** Évaluations validées sur les sessions clôturées/archivées (sauf celles laissées à évaluer). */
    private function evaluer(array $sessions, Utilisateur $claire): void
    {
        $aEvaluer = ['archivee_cyber', 'archivee_excel', 'cloturee_web', 'cloturee_agile', 'cloturee_com', 'cloturee_rgpd'];
        foreach ($aEvaluer as $cle) {
            $s = $sessions[$cle];
            $formateur = $s->getFormateurs()->first();
            foreach ($s->getInscriptions() as $i) {
                if (Inscription::CONFIRMEE !== $i->getStatut()) {
                    continue;
                }
                $estClaire = $i->getUtilisateur() === $claire;
                $absent = !$estClaire && mt_rand(1, 100) <= 8;
                $i->setPresence(!$absent)->setTauxCompletion($absent ? 0 : 100);
                $k = 0;
                foreach ($s->getFormation()->getCompetences() as $c) {
                    $e = new Evaluation($i, $c, $formateur);
                    $e->setValidee(true)->setAbsent($absent)
                        ->setDateEvaluation($s->getDateFin()->modify('+'.mt_rand(1, 3).' days')->setTime(mt_rand(9, 18), mt_rand(0, 59)));
                    if (!$absent) {
                        $niveau = $this->niveauAleatoire();
                        if ($estClaire) {
                            // Agile : tout acquis → CERTIFICAT ; Communication : une compétence en cours → ATTESTATION.
                            $niveau = ('cloturee_com' === $cle && 0 === $k) ? Evaluation::EN_COURS : Evaluation::ACQUIS;
                        }
                        $e->setNiveauAcquis($niveau)->setNote($this->noteCoherente($niveau));
                        if (mt_rand(1, 100) <= 30) {
                            $e->setCommentaire($this->faker->randomElement([
                                'Très bonne implication pendant les ateliers.',
                                'Doit consolider la pratique en situation réelle.',
                                'Excellente compréhension des notions clés.',
                                'Progression nette sur la deuxième journée.',
                                'Travail rigoureux et soigné.',
                            ]));
                        }
                    }
                    $this->om->persist($e);
                    ++$k;
                }
            }
        }

        // Brouillon partiel sur une session à évaluer (sauvegarde automatique du formateur).
        $s = $sessions['a_evaluer_rgpd'];
        $n = 0;
        foreach ($s->getInscriptions() as $i) {
            if (Inscription::CONFIRMEE !== $i->getStatut() || $n++ >= 2) {
                continue;
            }
            foreach ($s->getFormation()->getCompetences() as $c) {
                $niveau = $this->niveauAleatoire();
                $e = (new Evaluation($i, $c, $s->getFormateurs()->first()))->setNiveauAcquis($niveau)->setNote($this->noteCoherente($niveau))
                    ->setDateEvaluation($this->aujourdhui->modify('-1 day')->setTime(17, 30));
                $this->om->persist($e);
            }
        }
    }

    private function niveauAleatoire(): string
    {
        $r = mt_rand(1, 100);

        return $r <= 62 ? Evaluation::ACQUIS : ($r <= 87 ? Evaluation::EN_COURS : Evaluation::NON_ACQUIS);
    }

    private function noteCoherente(string $niveau): float
    {
        [$min, $max] = match ($niveau) {
            Evaluation::ACQUIS => [12, 19],
            Evaluation::EN_COURS => [9, 13],
            default => [3, 9],
        };

        return round(mt_rand($min * 2, $max * 2) / 2, 1);
    }

    /** RG05 : certificats / attestations des sessions évaluées. PDF réellement générés pour Claire. */
    private function emettreDocuments(array $sessions, Utilisateur $claire): void
    {
        foreach ($sessions as $s) {
            foreach ($s->getInscriptions() as $i) {
                if (Inscription::CONFIRMEE === $i->getStatut() && null !== $i->getPresence() && $i->getEvaluations()->count() > 0) {
                    $this->certifications->emettre($i, $i->getUtilisateur() === $claire, false);
                }
            }
        }
    }

    private function creerSatisfactions(array $sessions, Utilisateur $claire): void
    {
        $commentaires = [
            'Formation très concrète, formateur à l\'écoute.',
            'Bon rythme, supports clairs. Un peu dense sur la fin.',
            'Exercices pratiques très utiles pour mon poste.',
            'J\'aurais aimé plus de cas pratiques.',
            'Excellente formation, je recommande.',
            null,
        ];
        foreach ($sessions as $s) {
            if (!\in_array($s->getStatut(), [Session::CLOTUREE, Session::ARCHIVEE], true) || $s->getDateDebut() > $this->aujourdhui->modify('-20 days')) {
                continue;
            }
            foreach ($s->getInscriptions() as $i) {
                if (true !== $i->getPresence()) {
                    continue;
                }
                $estClaire = $i->getUtilisateur() === $claire;
                // Claire a répondu pour « Communication » mais pas encore pour « Gestion de projet agile ».
                if ($estClaire && 'Gestion de projet agile' === $s->getFormation()->getIntitule()) {
                    continue;
                }
                if (!$estClaire && mt_rand(1, 100) > 70) {
                    continue;
                }
                $sat = (new Satisfaction($i))->setNote($this->faker->randomElement([3, 4, 4, 4, 5, 5, 5, 2]))
                    ->setCommentaire($this->faker->randomElement($commentaires))
                    ->setDateReponse($s->getDateFin()->modify('+'.mt_rand(1, 6).' days')->setTime(mt_rand(8, 20), mt_rand(0, 59)));
                $this->om->persist($sat);
            }
        }
    }

    private function creerRgpd(Utilisateur $claire): void
    {
        $c = (new Consentement($claire, 'NEWSLETTER', true))->setDateAction($this->aujourdhui->modify('-380 days')->setTime(10, 12));
        $this->om->persist($c);
        $c = (new Consentement($claire, 'ENQUETES', true))->setDateAction($this->aujourdhui->modify('-380 days')->setTime(10, 12));
        $this->om->persist($c);
        $c = (new Consentement($claire, 'ENQUETES', false))->setDateAction($this->aujourdhui->modify('-40 days')->setTime(18, 3));
        $this->om->persist($c);

        foreach ($this->apprenants as $a) {
            foreach (array_keys(Consentement::FINALITES) as $finalite) {
                if (mt_rand(1, 100) <= 45) {
                    $c = (new Consentement($a, $finalite, mt_rand(1, 100) <= 75))
                        ->setDateAction($a->getDateCreation()->modify('+'.mt_rand(0, 30).' days')->setTime(mt_rand(8, 20), mt_rand(0, 59)));
                    $this->om->persist($c);
                }
            }
        }

        $d = new DemandeRgpd($this->apprenants[3], 'ACCES', $this->aujourdhui->modify('-6 days')->setTime(9, 45));
        $this->om->persist($d);
        $d = (new DemandeRgpd($this->apprenants[7], 'PORTABILITE', $this->aujourdhui->modify('-50 days')->setTime(14, 20)))
            ->setStatut(DemandeRgpd::TRAITEE)->setReponse('Export JSON transmis via un lien expirant sous 72 heures.');
        $this->om->persist($d);
        $d = new DemandeRgpd($this->apprenants[11], 'EFFACEMENT', $this->aujourdhui->modify('-3 days')->setTime(11, 5));
        $this->om->persist($d);
    }

    /** Quelques traces historiques pour alimenter l'écran « Journal d'audit ». */
    private function creerJournal(array $utilisateurs): void
    {
        foreach ($utilisateurs as $u) {
            for ($k = 0; $k < 3; ++$k) {
                $j = (new JournalAudit($u, 'LOGIN_SUCCES', ['email' => $u->getEmail()], $this->faker->ipv4()))
                    ->setHorodatage($this->aujourdhui->modify('-'.mt_rand(1, 30).' days')->setTime(mt_rand(8, 19), mt_rand(0, 59)));
                $this->om->persist($j);
            }
        }
        $j = (new JournalAudit($utilisateurs[0], 'LOGIN_ECHEC', ['email' => $utilisateurs[0]->getEmail(), 'motif' => 'mot_de_passe', 'tentatives' => 1], '2a01:cb00:1234:5600::42'))
            ->setHorodatage($this->aujourdhui->modify('-2 days')->setTime(8, 58));
        $this->om->persist($j);
        $j = (new JournalAudit($utilisateurs[1], 'EXPORT', ['type' => 'inscriptions', 'format' => 'csv', 'lignes' => 14, 'perimetre' => 'entreprise'], $this->faker->ipv4()))
            ->setHorodatage($this->aujourdhui->modify('-9 days')->setTime(15, 12));
        $this->om->persist($j);
    }
}
