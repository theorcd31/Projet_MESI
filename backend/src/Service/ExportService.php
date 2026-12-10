<?php

namespace App\Service;

use App\Entity\Evaluation;
use App\Entity\Inscription;
use App\Entity\Role;
use App\Entity\Utilisateur;
use App\Exception\ApiProblemException;
use App\Repository\InscriptionRepository;
use App\Repository\UtilisateurRepository;

/**
 * RG16 : exports CSV limités au périmètre du rôle demandeur, tracés nominativement (RG15).
 */
class ExportService
{
    public const TYPES = ['inscriptions', 'salaries'];

    public function __construct(
        private readonly InscriptionRepository $inscriptions,
        private readonly UtilisateurRepository $utilisateurs,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return array{0: string, 1: int} contenu CSV et nombre de lignes */
    public function exporter(string $type, Utilisateur $demandeur): array
    {
        $lignes = match ($type) {
            'inscriptions' => $this->lignesInscriptions($demandeur),
            'salaries' => $this->lignesSalaries($demandeur),
            default => throw ApiProblemException::introuvable('Type d\'export inconnu.'),
        };

        $this->audit->log(AuditLogger::EXPORT, [
            'type' => $type,
            'format' => 'csv',
            'lignes' => \count($lignes) - 1,
            'perimetre' => $demandeur->hasRole(Role::CLIENT) ? 'entreprise:'.$demandeur->getEntreprise()?->getId() : $demandeur->getRoleCode(),
        ], $demandeur);

        return [$this->csv($lignes), \count($lignes) - 1];
    }

    /** @return list<list<scalar|null>> */
    private function lignesInscriptions(Utilisateur $u): array
    {
        $inscriptions = match (true) {
            $u->hasRole(Role::ADMIN), $u->hasRole(Role::RESPONSABLE) => $this->inscriptions->toutes(),
            $u->hasRole(Role::FORMATEUR) => $this->inscriptions->pourFormateur($u),
            $u->hasRole(Role::CLIENT) => $this->inscriptions->pourEntreprise($u->getEntreprise()),
            default => [],
        };

        $lignes = [['id_inscription', 'nom', 'prenom', 'email', 'entreprise', 'formation', 'date_debut', 'date_fin', 'statut_session', 'statut_inscription', 'taux_completion', 'presence', 'document', 'numero_document']];
        foreach ($inscriptions as $i) {
            $a = $i->getUtilisateur();
            $s = $i->getSession();
            $c = $i->getCertificationValide();
            $lignes[] = [
                $i->getId(), $a->getNom(), $a->getPrenom(), $a->getEmail(), $a->getEntreprise()?->getRaisonSociale(),
                $s->getFormation()->getIntitule(), $s->getDateDebut()->format('Y-m-d'), $s->getDateFin()->format('Y-m-d'),
                $s->getStatut(), $i->getStatut(), $i->getTauxCompletion(),
                null === $i->getPresence() ? '' : ($i->getPresence() ? 'present' : 'absent'),
                $c?->getTypeDocument(), $c?->getNumero(),
            ];
        }

        return $lignes;
    }

    /** @return list<list<scalar|null>> */
    private function lignesSalaries(Utilisateur $u): array
    {
        $salaries = $u->hasRole(Role::CLIENT) ? $this->utilisateurs->salaries($u->getEntreprise()) : $this->utilisateurs->apprenants();

        $lignes = [['id', 'nom', 'prenom', 'email', 'entreprise', 'inscriptions', 'taux_completion_moyen', 'competences_validees', 'documents']];
        foreach ($salaries as $s) {
            $inscriptions = array_filter($this->inscriptions->pourApprenant($s), fn (Inscription $i) => Inscription::ANNULEE !== $i->getStatut());
            $taux = $inscriptions ? round(array_sum(array_map(fn (Inscription $i) => $i->getTauxCompletion(), $inscriptions)) / \count($inscriptions), 1) : 0;
            $competences = 0;
            $documents = 0;
            foreach ($inscriptions as $i) {
                foreach ($i->getEvaluations() as $e) {
                    if ($e->isValidee() && Evaluation::ACQUIS === $e->getNiveauAcquis()) {
                        ++$competences;
                    }
                }
                if ($i->getCertificationValide()) {
                    ++$documents;
                }
            }
            $lignes[] = [$s->getId(), $s->getNom(), $s->getPrenom(), $s->getEmail(), $s->getEntreprise()?->getRaisonSociale(), \count($inscriptions), $taux, $competences, $documents];
        }

        return $lignes;
    }

    /** CSV « Excel FR » : UTF-8 avec BOM, séparateur point-virgule. */
    private function csv(array $lignes): string
    {
        $flux = fopen('php://temp', 'r+');
        fwrite($flux, "\xEF\xBB\xBF");
        foreach ($lignes as $ligne) {
            fputcsv($flux, array_map(fn ($v) => null === $v ? '' : (string) $v, $ligne), ';', '"', '');
        }
        rewind($flux);
        $contenu = stream_get_contents($flux);
        fclose($flux);

        return $contenu;
    }
}
