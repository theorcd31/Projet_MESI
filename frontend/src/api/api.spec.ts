import { beforeEach, describe, expect, it, vi } from 'vitest'
import { configureAuth, request, setFetch } from './client'
import { buildQuery, idOf, readCollection } from './collection'
import { ApiError, parseGridPath, violationsByField } from './problem'

const res = (status: number, body?: unknown, type = 'application/json') =>
  new Response(body === undefined ? null : JSON.stringify(body), { status, headers: { 'Content-Type': type } })

describe('readCollection', () => {
  it('lit le format JSON-LD compact (member/totalItems)', () => {
    expect(readCollection({ member: [1, 2], totalItems: 10 })).toEqual({ items: [1, 2], total: 10 })
  })
  it('lit le format Hydra préfixé', () => {
    expect(readCollection({ 'hydra:member': [{ id: 1 }], 'hydra:totalItems': 1 })).toEqual({ items: [{ id: 1 }], total: 1 })
  })
  it('accepte un tableau brut et une valeur absente', () => {
    expect(readCollection([1, 2, 3]).total).toBe(3)
    expect(readCollection(null)).toEqual({ items: [], total: 0 })
  })
})

describe('utilitaires', () => {
  it('idOf gère nombre, IRI et objet', () => {
    expect(idOf(4)).toBe(4)
    expect(idOf('/api/v1/sessions/12')).toBe(12)
    expect(idOf({ id: 7 })).toBe(7)
    expect(idOf({ '@id': '/api/v1/formations/3' })).toBe(3)
  })
  it('buildQuery ignore les valeurs vides', () => {
    expect(buildQuery({ page: 1, q: '', statut: undefined, mine: 1 })).toBe('?page=1&mine=1')
    expect(buildQuery({})).toBe('')
  })
})

describe('ApiError / problem+json', () => {
  it('lit detail, title et violations', () => {
    const e = new ApiError(422, {
      title: 'Données invalides',
      detail: 'nom: vide',
      violations: [
        { propertyPath: 'nom', message: 'Obligatoire.' },
        { propertyPath: 'nom', message: 'Trop court.' },
      ],
    })
    expect(e.userMessage).toBe('nom: vide')
    expect(violationsByField(e)).toEqual({ nom: 'Obligatoire. Trop court.' })
  })
  it('fournit un titre par défaut', () => {
    expect(new ApiError(409, null).userMessage).toMatch(/impossible/)
  })
  it('parseGridPath accepte plusieurs notations', () => {
    expect(parseGridPath('lignes[1].evaluations[2].note')).toEqual({ ligne: 1, evaluation: 2, champ: 'note' })
    expect(parseGridPath('lignes.0.evaluations.0.niveauAcquis')).toEqual({ ligne: 0, evaluation: 0, champ: 'niveauAcquis' })
    expect(parseGridPath('lignes[3].absent')).toEqual({ ligne: 3, evaluation: null, champ: 'absent' })
    expect(parseGridPath('brouillon')).toBeNull()
  })
})

describe('client HTTP', () => {
  let token: string | null
  let expired: ReturnType<typeof vi.fn>

  beforeEach(() => {
    token = 'old'
    expired = vi.fn()
    configureAuth({ getToken: () => token, setToken: (t) => (token = t), onSessionExpired: expired as () => void })
  })

  it('envoie le Bearer et credentials: include', async () => {
    const f = vi.fn(async (_u: string, _i?: RequestInit) => res(200, { ok: true }))
    setFetch(f)
    await request('/me')
    const init = f.mock.calls[0][1] as RequestInit
    expect((init.headers as Record<string, string>).Authorization).toBe('Bearer old')
    expect(init.credentials).toBe('include')
  })

  it('sur 401 : un seul refresh puis rejeu avec le nouveau token', async () => {
    const f = vi.fn(async (url: string, init?: RequestInit) => {
      if (url.endsWith('/auth/refresh')) return res(200, { token: 'new' })
      const auth = (init?.headers as Record<string, string>).Authorization
      return auth === 'Bearer new' ? res(200, { id: 1 }) : res(401, { title: 'Expired' })
    })
    setFetch(f)
    const [a, b] = await Promise.all([request<{ id: number }>('/me'), request<{ id: number }>('/dashboard')])
    expect(a.id).toBe(1)
    expect(b.id).toBe(1)
    expect(f.mock.calls.filter((c) => String(c[0]).endsWith('/auth/refresh'))).toHaveLength(1)
    expect(token).toBe('new')
    expect(expired).not.toHaveBeenCalled()
  })

  it('refresh en échec : déconnexion', async () => {
    setFetch(async (url) => (url.endsWith('/auth/refresh') ? res(401, {}) : res(401, {})))
    await expect(request('/me')).rejects.toMatchObject({ status: 401 })
    expect(expired).toHaveBeenCalledOnce()
    expect(token).toBeNull()
  })

  it('convertit une erreur problem+json en ApiError', async () => {
    setFetch(async () => res(409, { title: 'Conflit', detail: 'Session complète.' }, 'application/problem+json'))
    await expect(request('/sessions/1/inscriptions', { method: 'POST', body: {} })).rejects.toMatchObject({
      status: 409,
      detail: 'Session complète.',
    })
  })

  it('PATCH utilise application/merge-patch+json', async () => {
    const f = vi.fn(async (_u: string, _i?: RequestInit) => res(200, {}))
    setFetch(f)
    await request('/me', { method: 'PATCH', body: { nom: 'X' } })
    expect((f.mock.calls[0][1]!.headers as Record<string, string>)['Content-Type']).toBe('application/merge-patch+json')
  })
})
