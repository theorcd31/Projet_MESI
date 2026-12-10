import { describe, expect, it } from 'vitest'
import type { GrilleEvaluation } from '@/api/types'
import { formatPercent, initials, placesLabel, roleLabel } from './format'
import { buildRows, cellKey, mapViolations, toPayload, validateRows } from './grid'

describe('format', () => {
  it('formatPercent accepte ratio ou pourcentage', () => {
    expect(formatPercent(0.75)).toBe('75 %')
    expect(formatPercent(83)).toBe('83 %')
    expect(formatPercent(null)).toBe('—')
  })
  it('places restantes en texte (jamais la couleur seule)', () => {
    expect(placesLabel(0)).toBe('Complet')
    expect(placesLabel(1)).toBe('1 place restante')
    expect(placesLabel(5, 'OUVERTE')).toBe('5 places restantes')
    expect(placesLabel(3, 'COMPLETE')).toBe('Complet')
  })
  it('initiales et libellé de rôle', () => {
    expect(initials({ prenom: 'claire', nom: 'Martin' })).toBe('CM')
    expect(roleLabel('ROLE_FORMATEUR')).toBe('Formateur')
  })
})

const grille: GrilleEvaluation = {
  session: { id: 4, dateDebut: '2026-01-01', dateFin: '2026-01-02' },
  competences: [
    { id: 10, libelle: 'A' },
    { id: 20, libelle: 'B' },
  ],
  lignes: [
    {
      inscription: { id: 1 },
      apprenant: { id: 100, nom: 'Martin', prenom: 'Claire' },
      evaluations: [{ competence: { id: 20, libelle: 'B' }, note: 14, niveauAcquis: 'ACQUIS', commentaire: 'ok' }],
    },
    { inscription: '/api/v1/inscriptions/2', apprenant: { id: 101, nom: 'Roux', prenom: 'Emma' }, absent: true, evaluations: [] },
  ],
}

describe('grille d’évaluation', () => {
  it('construit les lignes depuis la grille (ids tolérants)', () => {
    const rows = buildRows(grille)
    expect(rows.map((r) => r.inscriptionId)).toEqual([1, 2])
    expect(rows[0].cells[20]).toEqual({ note: '14', niveauAcquis: 'ACQUIS', commentaire: 'ok' })
    expect(rows[0].cells[10].note).toBe('')
    expect(rows[1].absent).toBe(true)
  })

  it('produit la charge utile du contrat', () => {
    const rows = buildRows(grille)
    rows[0].cells[10].note = '12,5'
    const p = toPayload(rows, grille.competences, true)
    expect(p.brouillon).toBe(true)
    expect(p.lignes[0]).toEqual({
      inscriptionId: 1,
      absent: false,
      evaluations: [
        { competenceId: 10, note: 12.5, niveauAcquis: null, commentaire: '' },
        { competenceId: 20, note: 14, niveauAcquis: 'ACQUIS', commentaire: 'ok' },
      ],
    })
    expect(p.lignes[1]).toEqual({ inscriptionId: 2, absent: true, evaluations: [] })
  })

  it('valide les bornes et les champs obligatoires à la validation finale', () => {
    const rows = buildRows(grille)
    rows[0].cells[10].note = '25'
    expect(validateRows(rows, grille.competences, false)).toEqual({ [cellKey(1, 10, 'note')]: 'La note doit être comprise entre 0 et 20.' })
    rows[0].cells[10].note = '10'
    const final = validateRows(rows, grille.competences, true)
    expect(Object.keys(final)).toEqual([cellKey(1, 10, 'niveauAcquis')])
  })

  it('rattache les violations 422 aux cellules', () => {
    const rows = buildRows(grille)
    const { cells, global } = mapViolations(
      [
        { propertyPath: 'lignes[0].evaluations[1].note', message: 'Hors bornes.' },
        { propertyPath: 'lignes[1].absent', message: 'Invalide.' },
        { propertyPath: 'brouillon', message: 'Global.' },
        { propertyPath: 'lignes[inscription=1].evaluations[competence=10].niveauAcquis', message: 'Niveau manquant.' },
      ],
      rows,
      grille.competences,
    )
    expect(cells).toEqual({ '1:20:note': 'Hors bornes.', '2:absent': 'Invalide.', '1:10:niveauAcquis': 'Niveau manquant.' })
    expect(global).toEqual(['Global.'])
  })
})
