import type { Certification, Formation, Personne, RoleCode, Session } from '@/api/types'
import { ROLE_LABELS } from '@/api/types'

const dateFmt = new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: 'long', year: 'numeric' })
const shortFmt = new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' })
const dateTimeFmt = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'short', timeStyle: 'short' })

function toDate(v: string | Date | null | undefined): Date | null {
  if (!v) return null
  const d = v instanceof Date ? v : new Date(v)
  return Number.isNaN(d.getTime()) ? null : d
}

export function formatDate(v: string | Date | null | undefined, short = false): string {
  const d = toDate(v)
  if (!d) return '—'
  return (short ? shortFmt : dateFmt).format(d)
}

export function formatDateTime(v: string | Date | null | undefined): string {
  const d = toDate(v)
  return d ? dateTimeFmt.format(d) : '—'
}

export function formatPeriod(debut?: string, fin?: string): string {
  if (!debut) return '—'
  if (!fin || formatDate(debut) === formatDate(fin)) return formatDate(debut)
  return `du ${formatDate(debut)} au ${formatDate(fin)}`
}

/** Accepte 0.75 ou 75 → « 75 % ». */
export function formatPercent(v: number | null | undefined): string {
  if (v == null || Number.isNaN(Number(v))) return '—'
  const n = Number(v)
  const pct = n <= 1 && n > 0 && !Number.isInteger(n) ? n * 100 : n
  return `${Math.round(pct)} %`
}

export function percentValue(v: number | null | undefined): number {
  if (v == null) return 0
  const n = Number(v)
  const pct = n <= 1 && n > 0 && !Number.isInteger(n) ? n * 100 : n
  return Math.max(0, Math.min(100, pct))
}

export function formatPrice(v: number | string | null | undefined): string {
  if (v == null || v === '') return '—'
  return new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(Number(v)) + ' HT'
}

export function fullName(p?: Partial<Personne> | null): string {
  if (!p) return '—'
  return [p.prenom, p.nom].filter(Boolean).join(' ') || p.email || '—'
}

export function initials(p?: Partial<Personne> | null): string {
  if (!p) return '?'
  const a = (p.prenom ?? '').trim().charAt(0)
  const b = (p.nom ?? '').trim().charAt(0)
  return (a + b).toUpperCase() || '?'
}

export function roleLabel(role?: string | null): string {
  return (role && ROLE_LABELS[role as RoleCode]) || role || '—'
}

export const MODALITE_LABELS: Record<string, string> = {
  PRESENTIEL: 'Présentiel',
  DISTANCIEL: 'Distanciel',
  HYBRIDE: 'Hybride',
}

export function modaliteLabel(m?: string | null): string {
  return (m && MODALITE_LABELS[m]) || m || '—'
}

export const SESSION_STATUT_LABELS: Record<string, string> = {
  BROUILLON: 'Brouillon',
  OUVERTE: 'Ouverte',
  COMPLETE: 'Complète',
  EN_COURS: 'En cours',
  CLOTUREE: 'Clôturée',
  ARCHIVEE: 'Archivée',
  ANNULEE: 'Annulée',
}

export const INSCRIPTION_STATUT_LABELS: Record<string, string> = {
  CONFIRMEE: 'Confirmée',
  EN_ATTENTE_VALIDATION: 'En attente de validation',
  ANNULEE: 'Annulée',
}

export const NIVEAU_LABELS: Record<string, string> = {
  NON_ACQUIS: 'Non acquis',
  EN_COURS: "En cours d'acquisition",
  ACQUIS: 'Acquis',
}

export const TRANSITION_LABELS: Record<string, string> = {
  ouvrir: 'Ouvrir',
  completer: 'Marquer complète',
  rouvrir: 'Rouvrir',
  demarrer: 'Démarrer',
  cloturer: 'Clôturer',
  archiver: 'Archiver',
  annuler: 'Annuler',
}

/** Transitions proposées par statut (workflow § 4). Le serveur reste juge (409). */
export const TRANSITIONS_BY_STATUT: Record<string, string[]> = {
  BROUILLON: ['ouvrir', 'annuler'],
  OUVERTE: ['completer', 'demarrer', 'annuler'],
  COMPLETE: ['rouvrir', 'demarrer'],
  EN_COURS: ['cloturer'],
  CLOTUREE: ['archiver'],
  ARCHIVEE: [],
  ANNULEE: [],
}

export function formationOf(s?: Session | null): Formation | null {
  if (!s) return null
  return typeof s.formation === 'object' && s.formation ? s.formation : null
}

export function sessionTitle(s?: Session | null): string {
  const f = formationOf(s)
  const x = s as unknown as Record<string, unknown> | null
  return f?.intitule || (typeof x?.intitule === 'string' ? x.intitule : '') || (s ? `Session n° ${s.id}` : '—')
}

export function certificationTitle(c: Certification): string {
  if (c.intitule) return c.intitule
  if (typeof c.formation === 'object' && c.formation?.intitule) return c.formation.intitule
  if (typeof c.formation === 'string') return c.formation
  const s = c.inscription?.session
  return s ? sessionTitle(s) : `Document ${c.numero}`
}

/** Places restantes en texte (jamais la couleur seule). */
export function placesLabel(places?: number | null, statut?: string | null): string {
  if (statut === 'COMPLETE' || places === 0) return 'Complet'
  if (places == null) return 'Places : non communiqué'
  return places === 1 ? '1 place restante' : `${places} places restantes`
}

export function isPast(v?: string | null): boolean {
  const d = toDate(v)
  return !!d && d.getTime() < Date.now()
}
