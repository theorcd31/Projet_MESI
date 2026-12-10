/** Erreurs RFC 7807 (application/problem+json) renvoyées par l'API. */

export interface Violation {
  propertyPath: string
  message: string
}

export class ApiError extends Error {
  readonly status: number
  readonly title: string
  readonly detail: string
  readonly violations: Violation[]
  readonly body: unknown

  constructor(status: number, body: unknown) {
    const p = (body && typeof body === 'object' ? body : {}) as Record<string, unknown>
    const title = str(p.title) || str(p['hydra:title']) || defaultTitle(status)
    const detail = str(p.detail) || str(p['hydra:description']) || str(p.message) || ''
    super(detail || title)
    this.name = 'ApiError'
    this.status = status
    this.title = title
    this.detail = detail
    this.body = body
    this.violations = Array.isArray(p.violations)
      ? (p.violations as Record<string, unknown>[]).map((v) => ({
          propertyPath: str(v.propertyPath),
          message: str(v.message) || str(v.title),
        }))
      : []
  }

  /** Message lisible : detail > title. */
  get userMessage(): string {
    return this.detail || this.title
  }
}

function str(v: unknown): string {
  return typeof v === 'string' ? v : ''
}

export function defaultTitle(status: number): string {
  switch (status) {
    case 0:
      return 'Le serveur est injoignable. Vérifiez votre connexion.'
    case 400:
      return 'Requête invalide.'
    case 401:
      return 'Authentification requise.'
    case 403:
      return "Vous n'avez pas les droits nécessaires pour cette action."
    case 404:
      return 'Ressource introuvable.'
    case 409:
      return "L'action est impossible dans l'état actuel."
    case 422:
      return 'Certaines données sont invalides.'
    case 423:
    case 429:
      return 'Trop de tentatives. Réessayez dans quelques minutes.'
    default:
      return status >= 500 ? 'Erreur interne du serveur. Réessayez plus tard.' : 'Une erreur est survenue.'
  }
}

/** Violations indexées par chemin de propriété (pour aria-describedby par champ). */
export function violationsByField(err: unknown): Record<string, string> {
  const out: Record<string, string> = {}
  if (err instanceof ApiError) {
    for (const v of err.violations) {
      const key = v.propertyPath || '_global'
      out[key] = out[key] ? `${out[key]} ${v.message}` : v.message
    }
  }
  return out
}

export function errorMessage(err: unknown): string {
  if (err instanceof ApiError) return err.userMessage
  if (err instanceof Error) return err.message
  return 'Une erreur est survenue.'
}

/**
 * Normalise un propertyPath de la grille d'évaluation vers une clé de cellule.
 * Accepte `lignes[0].evaluations[2].note`, `lignes.0.evaluations.2.note`,
 * `lignes[0][evaluations][2][note]`. Retourne `{ligne, evaluation, champ}` ou null.
 */
export function parseGridPath(
  path: string,
): { ligne: number; evaluation: number | null; champ: string } | null {
  const parts = path
    .replace(/\[(\w+)\]/g, '.$1')
    .split('.')
    .filter(Boolean)
  if (parts[0] !== 'lignes' || !/^\d+$/.test(parts[1] ?? '')) return null
  const ligne = Number(parts[1])
  if (parts[2] === 'evaluations' && /^\d+$/.test(parts[3] ?? '')) {
    return { ligne, evaluation: Number(parts[3]), champ: parts[4] ?? '' }
  }
  return { ligne, evaluation: null, champ: parts[2] ?? '' }
}
