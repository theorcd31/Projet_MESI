/** Logique pure de la grille d'évaluation (testable sans DOM). */
import { idOf } from '@/api/collection'
import { parseGridPath, type Violation } from '@/api/problem'
import type { Competence, GrilleEvaluation, NiveauAcquis, Personne } from '@/api/types'

export interface Cell {
  note: string
  niveauAcquis: NiveauAcquis | ''
  commentaire: string
}

export interface Row {
  inscriptionId: number
  apprenant: Personne
  absent: boolean
  cells: Record<number, Cell>
}

export interface EvaluationsPayload {
  brouillon: boolean
  lignes: {
    inscriptionId: number
    absent: boolean
    evaluations: { competenceId: number; note: number | null; niveauAcquis: NiveauAcquis | null; commentaire: string }[]
  }[]
}

export function cellKey(inscriptionId: number, competenceId: number | 'absent' | 'row', champ = ''): string {
  return `${inscriptionId}:${competenceId}${champ ? ':' + champ : ''}`
}

export function buildRows(g: GrilleEvaluation): Row[] {
  return (g.lignes ?? []).map((l) => {
    const cells: Record<number, Cell> = {}
    for (const c of g.competences) cells[c.id] = { note: '', niveauAcquis: '', commentaire: '' }
    for (const e of l.evaluations ?? []) {
      const cid = Number(e.competenceId ?? idOf(e.competence))
      if (!cells[cid]) continue
      cells[cid] = {
        note: e.note == null ? '' : String(e.note),
        niveauAcquis: e.niveauAcquis ?? '',
        commentaire: e.commentaire ?? '',
      }
    }
    return {
      inscriptionId: Number(l.inscriptionId ?? idOf(l.inscription)),
      apprenant: l.apprenant,
      absent: !!l.absent,
      cells,
    }
  })
}

export function parseNote(v: string): number | null {
  const s = v.trim().replace(',', '.')
  if (s === '') return null
  const n = Number(s)
  return Number.isFinite(n) ? n : NaN
}

/** Charge utile PUT /sessions/{id}/evaluations — l'ordre des compétences est celui de la grille. */
export function toPayload(rows: Row[], competences: Competence[], brouillon: boolean): EvaluationsPayload {
  return {
    brouillon,
    lignes: rows.map((r) => ({
      inscriptionId: r.inscriptionId,
      absent: r.absent,
      evaluations: r.absent
        ? []
        : competences.map((c) => {
            const cell = r.cells[c.id]
            const n = parseNote(cell.note)
            return {
              competenceId: c.id,
              note: n == null || Number.isNaN(n) ? null : n,
              niveauAcquis: cell.niveauAcquis || null,
              commentaire: cell.commentaire.trim(),
            }
          }),
    })),
  }
}

/** Contrôles côté client (le serveur reste la référence, erreurs 422). */
export function validateRows(rows: Row[], competences: Competence[], final: boolean): Record<string, string> {
  const errors: Record<string, string> = {}
  for (const r of rows) {
    if (r.absent) continue
    for (const c of competences) {
      const cell = r.cells[c.id]
      const n = parseNote(cell.note)
      if (n != null && (Number.isNaN(n) || n < 0 || n > 20)) {
        errors[cellKey(r.inscriptionId, c.id, 'note')] = 'La note doit être comprise entre 0 et 20.'
      } else if (final && n == null) {
        errors[cellKey(r.inscriptionId, c.id, 'note')] = 'Note obligatoire pour valider.'
      }
      if (final && !cell.niveauAcquis) {
        errors[cellKey(r.inscriptionId, c.id, 'niveauAcquis')] = 'Niveau obligatoire pour valider.'
      }
    }
  }
  return errors
}

/** Rattache les violations 422 du serveur aux cellules de la grille. */
export function mapViolations(
  violations: Violation[],
  rows: Row[],
  competences: Competence[],
): { cells: Record<string, string>; global: string[] } {
  const cells: Record<string, string> = {}
  const global: string[] = []
  for (const v of violations) {
    // Forme par identifiants : lignes[inscription=12].evaluations[competence=3].note
    const byId = /^lignes\[inscription=(\d+)\](?:\.evaluations\[competence=(\d+)\])?\.?(\w*)$/.exec(v.propertyPath)
    if (byId) {
      const key = byId[2]
        ? cellKey(Number(byId[1]), Number(byId[2]), byId[3] || 'note')
        : cellKey(Number(byId[1]), byId[3] === 'absent' ? 'absent' : 'row')
      cells[key] = cells[key] ? `${cells[key]} ${v.message}` : v.message
      continue
    }
    const p = parseGridPath(v.propertyPath)
    const row = p ? rows[p.ligne] : undefined
    if (!p || !row) {
      global.push(v.message)
      continue
    }
    let key: string
    if (p.evaluation == null) {
      key = cellKey(row.inscriptionId, p.champ === 'absent' ? 'absent' : 'row')
    } else {
      const comp = competences[p.evaluation]
      key = comp ? cellKey(row.inscriptionId, comp.id, p.champ || 'note') : cellKey(row.inscriptionId, 'row')
    }
    cells[key] = cells[key] ? `${cells[key]} ${v.message}` : v.message
  }
  return { cells, global }
}
