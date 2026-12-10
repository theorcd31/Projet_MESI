/** Lecture tolérante des collections API Platform (JSON-LD / Hydra ou JSON simple). */

export interface Page<T> {
  items: T[]
  total: number
}

export function readCollection<T>(data: unknown): Page<T> {
  if (Array.isArray(data)) return { items: data as T[], total: data.length }
  if (data && typeof data === 'object') {
    const d = data as Record<string, unknown>
    const items = (d.member ?? d['hydra:member'] ?? d.items ?? d.data ?? []) as T[]
    const list = Array.isArray(items) ? items : []
    const rawTotal = d.totalItems ?? d['hydra:totalItems'] ?? d.total
    const total = typeof rawTotal === 'number' ? rawTotal : list.length
    return { items: list, total }
  }
  return { items: [], total: 0 }
}

/** Liste sans pagination (tableau ou collection). */
export function readList<T>(data: unknown): T[] {
  return readCollection<T>(data).items
}

/** Extrait un id depuis un nombre, une IRI (`/api/v1/sessions/12`) ou un objet `{id}`. */
export function idOf(v: unknown): number | string | null {
  if (v == null) return null
  if (typeof v === 'number') return v
  if (typeof v === 'string') {
    const m = v.match(/\/([^/]+)$/)
    const raw = m ? m[1] : v
    return /^\d+$/.test(raw) ? Number(raw) : raw
  }
  if (typeof v === 'object') {
    const o = v as Record<string, unknown>
    if (o.id != null) return o.id as number | string
    if (typeof o['@id'] === 'string') return idOf(o['@id'])
  }
  return null
}

export function buildQuery(params: Record<string, string | number | boolean | undefined | null>): string {
  const q = new URLSearchParams()
  for (const [k, v] of Object.entries(params)) {
    if (v === undefined || v === null || v === '') continue
    q.set(k, String(v))
  }
  const s = q.toString()
  return s ? `?${s}` : ''
}
