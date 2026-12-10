<?php

namespace App\Tests\Api;

use App\Entity\Session;
use App\Tests\ApiTestCase;

/**
 * CU-03 : RG04 (après la date de fin), RG12 (formateur affecté), admin sans droit de saisie, 422 par champ.
 */
final class EvaluationTest extends ApiTestCase
{
    private function sessionAEvaluerDuFormateurDemo(): Session
    {
        $formateur = $this->utilisateur('formateur@formactiv.fr');

        return $this->session(fn (Session $s) => Session::CLOTUREE === $s->getStatut() && $s->isAnimeePar($formateur)
            && $s->getInscriptions()->forAll(fn ($k, $i) => $i->getEvaluations()->forAll(fn ($k2, $e) => !$e->isValidee())));
    }

    public function testFormateurAffecteConsulteEtValideLaGrille(): void
    {
        $token = $this->token('formateur@formactiv.fr');
        $session = $this->sessionAEvaluerDuFormateurDemo();

        [$code, $grille] = $this->api('GET', '/sessions/'.$session->getId().'/grille-evaluation', $token);
        self::assertSame(200, $code);
        self::assertNotEmpty($grille['competences']);
        self::assertNotEmpty($grille['lignes']);
        self::assertFalse($grille['validee']);

        $lignes = [];
        foreach ($grille['lignes'] as $ligne) {
            $lignes[] = [
                'inscriptionId' => $ligne['inscription']['id'],
                'absent' => false,
                'evaluations' => array_map(fn ($c) => ['competenceId' => $c['id'], 'note' => 15, 'niveauAcquis' => 'ACQUIS', 'commentaire' => null], $grille['competences']),
            ];
        }
        [$code, $resultat] = $this->api('PUT', '/sessions/'.$session->getId().'/evaluations', $token, ['brouillon' => false, 'lignes' => $lignes]);
        self::assertSame(200, $code);
        self::assertTrue($resultat['validee']);
        // RG05 : tout est ACQUIS → certificat généré pour chaque apprenant.
        foreach ($resultat['lignes'] as $ligne) {
            self::assertSame('CERTIFICAT', $ligne['certification']['typeDocument'] ?? null);
        }
    }

    public function testNoteHorsBornesRenvoie422DetailleParChamp(): void
    {
        $token = $this->token('formateur@formactiv.fr');
        $session = $this->sessionAEvaluerDuFormateurDemo();
        [, $grille] = $this->api('GET', '/sessions/'.$session->getId().'/grille-evaluation', $token);

        [$code, $corps] = $this->api('PUT', '/sessions/'.$session->getId().'/evaluations', $token, ['brouillon' => true, 'lignes' => [[
            'inscriptionId' => $grille['lignes'][0]['inscription']['id'],
            'absent' => false,
            'evaluations' => [['competenceId' => $grille['competences'][0]['id'], 'note' => 27, 'niveauAcquis' => 'EXPERT']],
        ]]]);
        self::assertSame(422, $code);
        $chemins = array_column($corps['violations'], 'propertyPath');
        self::assertContains('lignes[0].evaluations[0].note', $chemins);
        self::assertContains('lignes[0].evaluations[0].niveauAcquis', $chemins);
    }

    public function testRg12FormateurNonAffecteRenvoie403(): void
    {
        $formateur = $this->utilisateur('formateur@formactiv.fr');
        $autre = $this->session(fn (Session $s) => Session::CLOTUREE === $s->getStatut() && !$s->isAnimeePar($formateur));

        [$code, $corps] = $this->api('PUT', '/sessions/'.$autre->getId().'/evaluations', $this->token('formateur@formactiv.fr'), ['brouillon' => true, 'lignes' => []]);
        self::assertSame(403, $code);
        self::assertStringContainsString('RG12', $corps['detail']);
    }

    public function testRg04SessionNonTermineeRenvoie403(): void
    {
        $formateur = $this->utilisateur('formateur@formactiv.fr');
        $future = $this->session(fn (Session $s) => $s->isAnimeePar($formateur) && !$s->isTerminee());

        [$code, $corps] = $this->api('PUT', '/sessions/'.$future->getId().'/evaluations', $this->token('formateur@formactiv.fr'), ['brouillon' => true, 'lignes' => []]);
        self::assertSame(403, $code);
        self::assertStringContainsString('RG04', $corps['detail']);
    }

    public function testAdministrateurNePeutPasSaisirDEvaluation(): void
    {
        $session = $this->sessionAEvaluerDuFormateurDemo();
        [$code] = $this->api('PUT', '/sessions/'.$session->getId().'/evaluations', $this->token('admin@formactiv.fr'), ['brouillon' => true, 'lignes' => []]);
        self::assertSame(403, $code);
    }
}
