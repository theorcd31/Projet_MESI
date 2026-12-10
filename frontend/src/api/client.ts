/**
 * Client HTTP minimal basé sur fetch.
 * - en-tête Authorization: Bearer (token en mémoire, jamais en localStorage)
 * - credentials: 'include' (cookie refresh_token HttpOnly)
 * - sur 401 : un seul rafraîchissement (mutualisé entre requêtes concurrentes) puis rejeu ; sinon déconnexion
 * - erreurs converties en ApiError (problem+json)
 */
import { ApiError } from './problem'

export const API_BASE: string = import.meta.env.VITE_API_BASE || '/api/v1'

type FetchLike = (input: string, init?: RequestInit) => Promise<Response>

interface AuthHooks {
  getToken: () => string | null
  setToken: (token: string | null) => void
  onSessionExpired: () => void
}

let fetchImpl: FetchLike = (input, init) => globalThis.fetch(input, init)
let hooks: AuthHooks = {
  getToken: () => null,
  setToken: () => {},
  onSessionExpired: () => {},
}
let refreshing: Promise<boolean> | null = null

export function setFetch(f: FetchLike): void {
  fetchImpl = f
}

export function configureAuth(h: AuthHooks): void {
  hooks = h
}

export interface RequestOptions {
  method?: string
  body?: unknown
  query?: string
  /** true : pas de tentative de refresh sur 401 (login, refresh). */
  skipRefresh?: boolean
  /** Type de réponse attendu. */
  as?: 'json' | 'blob' | 'text' | 'none'
  headers?: Record<string, string>
  signal?: AbortSignal
}

function buildInit(opts: RequestOptions): RequestInit {
  const method = (opts.method || 'GET').toUpperCase()
  const headers: Record<string, string> = {
    Accept: opts.as === 'blob' ? '*/*' : 'application/ld+json, application/json;q=0.9, application/problem+json;q=0.8',
    ...opts.headers,
  }
  const token = hooks.getToken()
  if (token) headers.Authorization = `Bearer ${token}`
  let body: BodyInit | undefined
  if (opts.body !== undefined) {
    body = JSON.stringify(opts.body)
    if (!headers['Content-Type']) {
      headers['Content-Type'] = method === 'PATCH' ? 'application/merge-patch+json' : 'application/json'
    }
  }
  return { method, headers, body, credentials: 'include', signal: opts.signal }
}

async function parseBody(res: Response): Promise<unknown> {
  if (res.status === 204) return null
  const text = await res.text()
  if (!text) return null
  try {
    return JSON.parse(text)
  } catch {
    return text
  }
}

/** Rafraîchit l'access token via le cookie ; une seule requête en vol à la fois. */
export function refreshToken(): Promise<boolean> {
  if (!refreshing) {
    refreshing = (async () => {
      try {
        const res = await fetchImpl(`${API_BASE}/auth/refresh`, {
          method: 'POST',
          credentials: 'include',
          headers: { Accept: 'application/json' },
        })
        if (!res.ok) return false
        const data = (await parseBody(res)) as { token?: string } | null
        if (!data?.token) return false
        hooks.setToken(data.token)
        return true
      } catch {
        return false
      } finally {
        // libère après la fin de la micro-tâche courante
        setTimeout(() => (refreshing = null), 0)
      }
    })()
  }
  return refreshing
}

export async function request<T = unknown>(path: string, opts: RequestOptions = {}): Promise<T> {
  const url = `${API_BASE}${path}${opts.query ?? ''}`
  let res: Response
  try {
    res = await fetchImpl(url, buildInit(opts))
  } catch (e) {
    if ((e as Error)?.name === 'AbortError') throw e
    throw new ApiError(0, null)
  }

  if (res.status === 401 && !opts.skipRefresh) {
    const ok = await refreshToken()
    if (ok) {
      try {
        res = await fetchImpl(url, buildInit(opts))
      } catch {
        throw new ApiError(0, null)
      }
    }
    if (!ok || res.status === 401) {
      hooks.setToken(null)
      hooks.onSessionExpired()
      throw new ApiError(401, { title: 'Votre session a expiré. Veuillez vous reconnecter.' })
    }
  }

  if (!res.ok) {
    throw new ApiError(res.status, await parseBody(res))
  }
  switch (opts.as) {
    case 'blob':
      return (await res.blob()) as T
    case 'text':
      return (await res.text()) as T
    case 'none':
      return undefined as T
    default:
      return (await parseBody(res)) as T
  }
}

export const api = {
  get: <T = unknown>(path: string, query = '', opts: RequestOptions = {}) =>
    request<T>(path, { ...opts, query }),
  post: <T = unknown>(path: string, body?: unknown, opts: RequestOptions = {}) =>
    request<T>(path, { ...opts, method: 'POST', body: body ?? {} }),
  put: <T = unknown>(path: string, body?: unknown) => request<T>(path, { method: 'PUT', body: body ?? {} }),
  patch: <T = unknown>(path: string, body?: unknown) => request<T>(path, { method: 'PATCH', body: body ?? {} }),
  delete: <T = unknown>(path: string) => request<T>(path, { method: 'DELETE' }),
}

/** Déclenche le téléchargement d'un Blob côté navigateur. */
export function saveBlob(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = filename
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
