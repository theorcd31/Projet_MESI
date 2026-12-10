import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { setFetch } from '@/api/client'
import { normalizeMe, useAuthStore } from './auth'

const json = (status: number, body?: unknown) =>
  new Response(body === undefined ? null : JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })

const ME = { id: 4, nom: 'Martin', prenom: 'Claire', email: 'apprenant@formactiv.fr', role: 'ROLE_APPRENANT' }

describe('store auth', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
  })

  it('normalise /me (role chaîne, objet ou roles[])', () => {
    expect(normalizeMe({ ...ME }).role).toBe('ROLE_APPRENANT')
    expect(normalizeMe({ ...ME, role: { code: 'ROLE_CLIENT' } }).role).toBe('ROLE_CLIENT')
    expect(normalizeMe({ ...ME, role: undefined, roles: ['ROLE_USER', 'ROLE_FORMATEUR'] }).role).toBe('ROLE_FORMATEUR')
  })

  it('login : token en mémoire uniquement, utilisateur chargé', async () => {
    const f = vi.fn(async (url: string) => (url.endsWith('/auth/login') ? json(200, { token: 'jwt', user: ME }) : json(404)))
    setFetch(f)
    const auth = useAuthStore()
    auth.bind(() => {})
    await auth.login('apprenant@formactiv.fr', 'Formactiv2026!')
    expect(auth.token).toBe('jwt')
    expect(auth.isAuthenticated).toBe(true)
    expect(auth.hasRole('ROLE_APPRENANT')).toBe(true)
    expect(auth.hasRole('ROLE_ADMIN')).toBe(false)
    expect(localStorage.length).toBe(0)
    expect(sessionStorage.getItem('token')).toBeNull()
  })

  it('login sans user dans la réponse : appel de /me', async () => {
    setFetch(async (url) => (url.endsWith('/auth/login') ? json(200, { token: 'jwt' }) : json(200, { ...ME, role: 'ROLE_CLIENT' })))
    const auth = useAuthStore()
    auth.bind(() => {})
    await auth.login('client@formactiv.fr', 'x')
    expect(auth.role).toBe('ROLE_CLIENT')
  })

  it('login refusé : erreur 401 propagée, pas de session', async () => {
    setFetch(async () => json(401, { title: 'Invalid credentials.' }))
    const auth = useAuthStore()
    auth.bind(() => {})
    await expect(auth.login('x@y.fr', 'bad')).rejects.toMatchObject({ status: 401 })
    expect(auth.isAuthenticated).toBe(false)
  })

  it('init restaure la session via le cookie refresh', async () => {
    setFetch(async (url) => (url.endsWith('/auth/refresh') ? json(200, { token: 'fresh' }) : json(200, ME)))
    const auth = useAuthStore()
    auth.bind(() => {})
    await auth.init()
    expect(auth.token).toBe('fresh')
    expect(auth.user?.prenom).toBe('Claire')
  })

  it('logout vide le store même si l’API échoue', async () => {
    setFetch(async (url) => (url.endsWith('/auth/login') ? json(200, { token: 'jwt', user: ME }) : json(500)))
    const auth = useAuthStore()
    auth.bind(() => {})
    await auth.login('a@b.fr', 'x')
    await auth.logout()
    expect(auth.token).toBeNull()
    expect(auth.user).toBeNull()
  })
})
