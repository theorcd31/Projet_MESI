import { defineStore } from 'pinia'
import { api, configureAuth, refreshToken } from '@/api/client'
import type { Me, RoleCode } from '@/api/types'

const ROLES: RoleCode[] = ['ROLE_ADMIN', 'ROLE_RESPONSABLE', 'ROLE_FORMATEUR', 'ROLE_APPRENANT', 'ROLE_CLIENT']

/** Normalise la réponse de /me (role en chaîne, objet {code} ou tableau roles[]). */
export function normalizeMe(raw: unknown): Me {
  const r = (raw ?? {}) as Record<string, unknown>
  let role: unknown = r.role
  if (role && typeof role === 'object') role = (role as Record<string, unknown>).code
  if (!role && Array.isArray(r.roles)) role = (r.roles as string[]).find((x) => ROLES.includes(x as RoleCode))
  return {
    id: Number(r.id),
    nom: String(r.nom ?? ''),
    prenom: String(r.prenom ?? ''),
    email: String(r.email ?? ''),
    role: (ROLES.includes(role as RoleCode) ? role : 'ROLE_APPRENANT') as RoleCode,
    telephone: (r.telephone as string | null | undefined) ?? null,
    entreprise: (r.entreprise as Me['entreprise']) ?? null,
  }
}

interface State {
  /** Access token JWT : uniquement en mémoire (jamais localStorage — XSS). */
  token: string | null
  user: Me | null
  initialized: boolean
}

let initPromise: Promise<void> | null = null

export const useAuthStore = defineStore('auth', {
  state: (): State => ({ token: null, user: null, initialized: false }),
  getters: {
    isAuthenticated: (s) => !!s.token && !!s.user,
    role: (s): RoleCode | null => s.user?.role ?? null,
  },
  actions: {
    /** Branche le client HTTP sur ce store. `onExpired` est appelé quand le refresh échoue. */
    bind(onExpired: () => void) {
      configureAuth({
        getToken: () => this.token,
        setToken: (t) => {
          this.token = t
        },
        onSessionExpired: () => {
          this.user = null
          onExpired()
        },
      })
    },

    hasRole(...roles: RoleCode[]): boolean {
      return !!this.user && roles.includes(this.user.role)
    },

    async login(email: string, password: string): Promise<void> {
      const data = await api.post<{ token: string; user?: unknown }>(
        '/auth/login',
        { email, password },
        { skipRefresh: true },
      )
      this.token = data.token
      this.user = data.user && (data.user as Record<string, unknown>).role ? normalizeMe(data.user) : null
      if (!this.user) await this.fetchMe()
      this.initialized = true
    },

    async fetchMe(): Promise<void> {
      this.user = normalizeMe(await api.get('/me'))
    },

    /** Au chargement : tente de restaurer la session via le cookie refresh (une seule fois). */
    init(): Promise<void> {
      if (this.initialized) return Promise.resolve()
      if (!initPromise) {
        initPromise = (async () => {
          try {
            if (await refreshToken()) await this.fetchMe()
          } catch {
            this.token = null
            this.user = null
          } finally {
            this.initialized = true
            initPromise = null
          }
        })()
      }
      return initPromise
    },

    async logout(): Promise<void> {
      try {
        // Révocation côté serveur via le cookie refresh (fonctionne même avec un JWT expiré).
        await api.post('/auth/logout', {}, { skipRefresh: true, as: 'none' })
      } catch {
        /* déconnexion locale quoi qu'il arrive */
      }
      this.clear()
    },

    clear() {
      this.token = null
      this.user = null
    },
  },
})
