<?php

namespace App\Service;

use App\Entity\Certification;
use App\Entity\Evaluation;
use App\Entity\Inscription;
use App\Exception\ApiProblemException;
use App\Repository\CertificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;

/**
 * CU-04 : émission des certificats / attestations (RG05), génération PDF (dompdf),
 * stockage local (équivalent S3) et URL signées HMAC à durée limitée.
 */
class CertificationService
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ'; // base32 Crockford (sans I, L, O, U)

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CertificationRepository $certifications,
        private readonly Environment $twig,
        private readonly AuditLogger $audit,
        private readonly string $storageDir,
        private readonly int $signedUrlTtl,
        private readonly string $appSecret,
        private readonly string $projectDir,
    ) {
    }

    /**
     * RG05 : CERTIFICAT si toutes les compétences visées sont ACQUIS (évaluations validées),
     * sinon ATTESTATION de participation si l'apprenant était présent. Absent : aucun document.
     */
    public function typeAttendu(Inscription $inscription): ?string
    {
        if (Inscription::CONFIRMEE !== $inscription->getStatut() || false === $inscription->getPresence()) {
            return null;
        }
        $competences = $inscription->getSession()->getFormation()->getCompetences();
        $evaluees = 0;
        $toutesAcquises = $competences->count() > 0;
        foreach ($competences as $c) {
            $e = $inscription->getEvaluationPour($c);
            if (null === $e || !$e->isValidee()) {
                return null; // évaluations non validées : pas encore de document
            }
            if ($e->isAbsent()) {
                return null;
            }
            ++$evaluees;
            if (Evaluation::ACQUIS !== $e->getNiveauAcquis()) {
                $toutesAcquises = false;
            }
        }

        return 0 === $evaluees ? null : ($toutesAcquises ? Certification::CERTIFICAT : Certification::ATTESTATION);
    }

    /**
     * Émet (ou régénère) le document d'une inscription. L'ancien document est invalidé
     * et conservé si le résultat change (CU-04 A2).
     */
    public function emettre(Inscription $inscription, bool $genererPdf = true, bool $journaliser = true): ?Certification
    {
        $type = $this->typeAttendu($inscription);
        $actuelle = $inscription->getCertificationValide();

        if (null !== $actuelle && $actuelle->getTypeDocument() === $type) {
            if ($genererPdf) {
                $this->genererPdf($actuelle); // contenu (compétences) éventuellement corrigé
            }

            return $actuelle;
        }
        if (null !== $actuelle) {
            $actuelle->setStatut(Certification::INVALIDEE);
        }
        if (null === $type) {
            $this->em->flush();

            return null;
        }

        $certification = new Certification($inscription, $this->nouveauNumero(), $type);
        $certification->setDateObtention(min(new \DateTimeImmutable('today'), $inscription->getSession()->getDateFin()->modify('+1 day')));
        if (Certification::CERTIFICAT === $type) {
            $certification->setDateExpiration($certification->getDateObtention()->modify('+5 years'));
        }
        $certification->setDocumentUrl('certifications/'.bin2hex(random_bytes(16)).'.pdf');
        $this->em->persist($certification);

        // E2 : si le stockage échoue, la certification n'est pas enregistrée.
        if ($genererPdf) {
            $this->genererPdf($certification);
        }
        $this->em->flush();

        if ($journaliser) {
            $this->audit->log(AuditLogger::CERTIFICATION_EMISE, [
                'certification' => $certification->getId(),
                'numero' => $certification->getNumero(),
                'type' => $type,
                'inscription' => $inscription->getId(),
            ]);
        }

        return $certification;
    }

    /** Numéro unique et non séquentiel, ex. FA-2026-7K3QX9MZ. */
    public function nouveauNumero(): string
    {
        do {
            $aleatoire = '';
            for ($i = 0; $i < 8; ++$i) {
                $aleatoire .= self::ALPHABET[random_int(0, 31)];
            }
            $numero = 'FA-'.date('Y').'-'.$aleatoire;
        } while (null !== $this->certifications->findOneBy(['numero' => $numero]));

        return $numero;
    }

    /** Produit le PDF et l'écrit dans le stockage local. */
    public function genererPdf(Certification $c): string
    {
        $inscription = $c->getInscription();
        $session = $inscription->getSession();
        $formation = $session->getFormation();

        $competences = [];
        foreach ($formation->getCompetences() as $comp) {
            $e = $inscription->getEvaluationPour($comp);
            $competences[] = [
                'code' => $comp->getCode(),
                'libelle' => $comp->getLibelle(),
                'niveau' => $e?->getNiveauAcquis(),
                'note' => $e?->getNote(),
            ];
        }

        $html = $this->twig->render('pdf/certification.html.twig', [
            'c' => $c,
            'apprenant' => $inscription->getUtilisateur(),
            'session' => $session,
            'formation' => $formation,
            'competences' => $competences,
            'formateurs' => $session->getFormateurs(),
        ]);

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('chroot', $this->projectDir);
        $options->set('tempDir', sys_get_temp_dir());
        $dompdf = new Dompdf($options);
        $dompdf->addInfo('Title', ($c->getTypeDocument() === Certification::CERTIFICAT ? 'Certificat' : 'Attestation').' '.$c->getNumero());
        $dompdf->addInfo('Author', 'FORMACTIV');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $chemin = $this->cheminAbsolu($c);
        $fs = new Filesystem();
        try {
            $fs->mkdir(\dirname($chemin));
            $fs->dumpFile($chemin, $dompdf->output());
        } catch (\Throwable $e) {
            throw new ApiProblemException(503, 'Stockage des documents indisponible.', 'Service Unavailable');
        }

        return $chemin;
    }

    /** Chemin du PDF, régénéré à la volée s'il manque (fixtures, purge du stockage…). */
    public function fichier(Certification $c): string
    {
        $chemin = $this->cheminAbsolu($c);
        if (!is_file($chemin)) {
            $this->genererPdf($c);
        }

        return $chemin;
    }

    private function cheminAbsolu(Certification $c): string
    {
        $relatif = $c->getDocumentUrl();
        if ('' === $relatif || str_contains($relatif, '..')) {
            throw ApiProblemException::introuvable('Document introuvable.');
        }

        return rtrim($this->storageDir, '/\\').'/'.$relatif;
    }

    // --- URL signées ---------------------------------------------------------

    /** @return array{url: string, expiresAt: string} */
    public function urlSignee(Certification $c): array
    {
        $expire = time() + $this->signedUrlTtl;
        $signature = $this->signer($c->getId(), $expire);

        return [
            'url' => sprintf('/api/v1/certifications/%d/file?expires=%d&signature=%s', $c->getId(), $expire, $signature),
            'expiresAt' => (new \DateTimeImmutable('@'.$expire))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format(\DateTimeInterface::ATOM),
        ];
    }

    public function signatureValide(int $id, mixed $expire, mixed $signature): bool
    {
        if (!is_numeric($expire) || !\is_string($signature) || (int) $expire < time()) {
            return false;
        }

        return hash_equals($this->signer($id, (int) $expire), $signature);
    }

    private function signer(int $id, int $expire): string
    {
        return hash_hmac('sha256', 'certification|'.$id.'|'.$expire, $this->appSecret);
    }
}
