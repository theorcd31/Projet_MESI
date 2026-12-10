/**
 * API simulée conforme au contrat PROJET.md § 6 — activée uniquement si VITE_USE_MOCKS=true
 * (`npm run dev:mocks`). Importée dynamiquement : absente du bundle de production par défaut.
 */
import { data, type MockUser } from './data'

const PASSWORD = 'Formactiv2026!'
const REFRESH_KEY = 'formactiv-mock-refresh'
let failures = 0

function json(body: unknown, status = 200, type = 'application/ld+json'): Response {
  return new Response(body == null ? null : JSON.stringify(body), { status, headers: { 'Content-Type': type } })
}
function problem(status: number, title: string, detail = '', violations?: { propertyPath: string; message: string }[]): Response {
  return json({ type: 'about:blank', title, detail, status, violations }, status, 'application/problem+json')
}
function collection<T>(items: T[], url: URL): Response {
  const page = Number(url.searchParams.get('page') ?? 1)
  const per = Number(url.searchParams.get('itemsPerPage') ?? 30)
  return json({ member: items.slice((page - 1) * per, page * per), totalItems: items.length })
}
const today = () => new Date()
const past = (iso: string) => new Date(iso).getTime() < Date.now()

function userFromToken(init?: RequestInit): MockUser | null {
  const h = (init?.headers ?? {}) as Record<string, string>
  const m = /^Bearer mock\.(\d+)\./.exec(h.Authorization ?? '')
  if (!m) return null
  return data.users.find((u) => u.id === Number(m[1])) ?? null
}
function token(u: MockUser) {
  return `mock.${u.id}.${Date.now()}`
}
function me(u: MockUser) {
  const e = data.entreprises.find((x) => x.id === u.entrepriseId)
  return { id: u.id, nom: u.nom, prenom: u.prenom, email: u.email, role: u.role, telephone: u.telephone ?? null, entreprise: e ?? null }
}
function sessionOut(s: (typeof data.sessions)[number]) {
  const f = data.formations.find((x) => x.id === s.formationId)!
  const inscrits = data.inscriptions.filter((i) => i.sessionId === s.id && i.statut !== 'ANNULEE').length
  return {
    id: s.id,
    dateDebut: s.dateDebut,
    dateFin: s.dateFin,
    capacite: s.capacite,
    lieu: s.lieu,
    modalite: s.modalite,
    statut: s.statut,
    placesRestantes: Math.max(0, s.capacite - inscrits),
    formation: { id: f.id, intitule: f.intitule, categorie: f.categorie, dureeHeures: f.dureeHeures },
    formateurs: s.formateurIds.map((id) => {
      const u = data.users.find((x) => x.id === id)!
      return { id: u.id, nom: u.nom, prenom: u.prenom }
    }),
  }
}
function formationOut(f: (typeof data.formations)[number], full = false) {
  const sessions = data.sessions.filter((s) => s.formationId === f.id && s.statut === 'OUVERTE').sort((a, b) => a.dateDebut.localeCompare(b.dateDebut))
  const next = data.sessions
    .filter((s) => s.formationId === f.id && ['OUVERTE', 'COMPLETE'].includes(s.statut))
    .sort((a, b) => a.dateDebut.localeCompare(b.dateDebut))[0]
  const base = { ...f, competences: data.competences.filter((c) => f.competenceIds.includes(c.id)), prochaineSession: next ? sessionOut(next) : null }
  return full ? { ...base, sessions: sessions.map(sessionOut) } : base
}
function inscriptionOut(i: (typeof data.inscriptions)[number]) {
  const s = data.sessions.find((x) => x.id === i.sessionId)!
  const sat = data.satisfactions.find((x) => x.inscriptionId === i.id)
  return { id: i.id, statut: i.statut, dateInscription: i.dateInscription, tauxCompletion: i.tauxCompletion, presence: i.presence, session: sessionOut(s), satisfaction: sat ?? null }
}

async function readBody(init?: RequestInit): Promise<Record<string, unknown>> {
  try {
    return init?.body ? JSON.parse(String(init.body)) : {}
  } catch {
    return {}
  }
}

export async function mockFetch(input: string, init?: RequestInit): Promise<Response> {
  await new Promise((r) => setTimeout(r, 120))
  const url = new URL(input, window.location.origin)
  const path = url.pathname.replace(/^\/api\/v1/, '')
  const method = (init?.method ?? 'GET').toUpperCase()
  const body = await readBody(init)
  const route = (m: string, re: RegExp) => (method === m ? re.exec(path) : null)
  let r: RegExpExecArray | null

  // ---------- Auth ----------
  if (route('POST', /^\/auth\/login$/)) {
    const u = data.users.find((x) => x.email === String(body.email).toLowerCase())
    if (failures >= 5) return problem(429, 'Trop de tentatives')
    if (!u || body.password !== PASSWORD) {
      failures++
      return problem(401, 'Identifiants invalides.')
    }
    failures = 0
    sessionStorage.setItem(REFRESH_KEY, String(u.id))
    return json({ token: token(u), user: me(u) }, 200, 'application/json')
  }
  if (route('POST', /^\/auth\/refresh$/)) {
    const id = Number(sessionStorage.getItem(REFRESH_KEY))
    const u = data.users.find((x) => x.id === id)
    return u ? json({ token: token(u) }, 200, 'application/json') : problem(401, 'Refresh token absent ou expiré.')
  }

  const user = userFromToken(init)
  if (!user) return problem(401, 'JWT absent ou expiré.')

  if (route('POST', /^\/auth\/logout$/)) {
    sessionStorage.removeItem(REFRESH_KEY)
    return new Response(null, { status: 204 })
  }
  if (route('GET', /^\/me$/)) return json(me(user))
  if (route('PATCH', /^\/me$/)) {
    if (!String(body.nom ?? '').trim()) return problem(422, 'Données invalides', 'nom: Cette valeur ne doit pas être vide.', [{ propertyPath: 'nom', message: 'Cette valeur ne doit pas être vide.' }])
    Object.assign(user, { nom: body.nom, prenom: body.prenom, telephone: body.telephone })
    return json(me(user))
  }

  // ---------- Catalogue ----------
  if (route('GET', /^\/formations$/)) {
    const q = (url.searchParams.get('q') ?? '').toLowerCase()
    const cat = url.searchParams.get('categorie')
    const mod = url.searchParams.get('modalite')
    const list = data.formations
      .filter((f) => !q || `${f.intitule} ${f.description}`.toLowerCase().includes(q))
      .filter((f) => !cat || f.categorie === cat)
      .filter((f) => !mod || f.modalite === mod)
    return collection(list.map((f) => formationOut(f)), url)
  }
  if ((r = route('GET', /^\/formations\/(\d+)$/))) {
    const f = data.formations.find((x) => x.id === Number(r![1]))
    return f ? json(formationOut(f, true)) : problem(404, 'Formation introuvable')
  }
  if (route('GET', /^\/sessions$/)) {
    let list = data.sessions
    const st = url.searchParams.get('statut')
    if (st) list = list.filter((s) => s.statut === st)
    if (url.searchParams.get('mine') === '1') list = list.filter((s) => s.formateurIds.includes(user.id))
    return collection([...list].sort((a, b) => b.dateDebut.localeCompare(a.dateDebut)).map(sessionOut), url)
  }
  if ((r = route('GET', /^\/sessions\/(\d+)$/))) {
    const s = data.sessions.find((x) => x.id === Number(r![1]))
    return s ? json(sessionOut(s)) : problem(404, 'Session introuvable')
  }
  if ((r = route('POST', /^\/sessions\/(\d+)\/transitions\/(\w+)$/))) {
    if (!['ROLE_ADMIN', 'ROLE_RESPONSABLE'].includes(user.role)) return problem(403, 'Accès refusé')
    const s = data.sessions.find((x) => x.id === Number(r![1]))
    if (!s) return problem(404, 'Session introuvable')
    const T: Record<string, [string[], string]> = {
      ouvrir: [['BROUILLON'], 'OUVERTE'],
      completer: [['OUVERTE'], 'COMPLETE'],
      rouvrir: [['COMPLETE'], 'OUVERTE'],
      demarrer: [['OUVERTE', 'COMPLETE'], 'EN_COURS'],
      cloturer: [['EN_COURS'], 'CLOTUREE'],
      archiver: [['CLOTUREE'], 'ARCHIVEE'],
      annuler: [['BROUILLON', 'OUVERTE'], 'ANNULEE'],
    }
    const t = T[r[2]]
    if (!t || !t[0].includes(s.statut)) return problem(409, 'Transition impossible', `La transition « ${r[2]} » n'est pas applicable au statut ${s.statut}.`)
    if (r[2] === 'cloturer' && !past(s.dateFin)) return problem(409, 'Transition impossible', 'La date de fin de session n’est pas dépassée.')
    s.statut = t[1] as typeof s.statut
    return json(sessionOut(s))
  }
  if ((r = route('POST', /^\/sessions\/(\d+)\/inscriptions$/))) {
    const s = data.sessions.find((x) => x.id === Number(r![1]))
    if (!s) return problem(404, 'Session introuvable')
    if (s.statut !== 'OUVERTE') return problem(403, 'Accès refusé', 'La session n’est pas ouverte aux inscriptions.')
    const uid = user.role === 'ROLE_APPRENANT' ? user.id : Number(body.idApprenant)
    if (data.inscriptions.some((i) => i.sessionId === s.id && i.utilisateurId === uid && i.statut !== 'ANNULEE'))
      return problem(409, 'Conflit', 'Cet apprenant est déjà inscrit à cette session.')
    if (sessionOut(s).placesRestantes <= 0) return problem(409, 'Conflit', 'La session est complète.')
    const i = { id: data.nextId++, utilisateurId: uid, sessionId: s.id, statut: user.role === 'ROLE_CLIENT' ? 'EN_ATTENTE_VALIDATION' : 'CONFIRMEE', dateInscription: today().toISOString(), tauxCompletion: 0, presence: null } as (typeof data.inscriptions)[number]
    data.inscriptions.push(i)
    if (sessionOut(s).placesRestantes === 0) s.statut = 'COMPLETE'
    return json(inscriptionOut(i), 201)
  }
  if (route('GET', /^\/me\/inscriptions$/)) {
    return collection(data.inscriptions.filter((i) => i.utilisateurId === user.id).map(inscriptionOut), url)
  }
  if ((r = route('DELETE', /^\/inscriptions\/(\d+)$/))) {
    const i = data.inscriptions.find((x) => x.id === Number(r![1]))
    if (!i) return problem(404, 'Inscription introuvable')
    if (user.role === 'ROLE_APPRENANT' && i.utilisateurId !== user.id) return problem(403, 'Accès refusé')
    i.statut = 'ANNULEE'
    const s = data.sessions.find((x) => x.id === i.sessionId)!
    if (s.statut === 'COMPLETE') s.statut = 'OUVERTE'
    return new Response(null, { status: 204 })
  }
  if ((r = route('POST', /^\/inscriptions\/(\d+)\/satisfaction$/))) {
    const id = Number(r[1])
    if (data.satisfactions.some((x) => x.inscriptionId === id)) return problem(409, 'Conflit', 'Vous avez déjà répondu à ce questionnaire.')
    const note = Number(body.note)
    if (!(note >= 1 && note <= 5)) return problem(422, 'Données invalides', '', [{ propertyPath: 'note', message: 'La note doit être comprise entre 1 et 5.' }])
    const sat = { inscriptionId: id, note, commentaire: String(body.commentaire ?? ''), dateReponse: today().toISOString() }
    data.satisfactions.push(sat)
    return json(sat, 201)
  }

  // ---------- Évaluations ----------
  if ((r = route('GET', /^\/sessions\/(\d+)\/grille-evaluation$/)) || (r = route('PUT', /^\/sessions\/(\d+)\/evaluations$/))) {
    const s = data.sessions.find((x) => x.id === Number(r![1]))
    if (!s) return problem(404, 'Session introuvable')
    if (user.role !== 'ROLE_FORMATEUR' || !s.formateurIds.includes(user.id)) return problem(403, 'Accès refusé', 'Vous n’êtes pas affecté(e) à cette session (RG12).')
    if (!past(s.dateFin)) return problem(403, 'Accès refusé', 'La saisie n’est possible qu’après la date de fin de session (RG04).')
    const f = data.formations.find((x) => x.id === s.formationId)!
    const comps = data.competences.filter((c) => f.competenceIds.includes(c.id))
    const inscs = data.inscriptions.filter((i) => i.sessionId === s.id && i.statut !== 'ANNULEE')
    if (method === 'PUT') {
      if (data.grilles[s.id]?.validee && body.brouillon)
        return problem(409, 'Conflit', 'Les évaluations de cette session sont déjà validées : une correction doit être enregistrée avec brouillon=false.')
      const lignes = (body.lignes ?? []) as { inscriptionId: number; absent: boolean; evaluations: { competenceId: number; note: number | null; niveauAcquis: string | null; commentaire: string }[] }[]
      const violations: { propertyPath: string; message: string }[] = []
      lignes.forEach((l, li) =>
        l.evaluations.forEach((e, ei) => {
          if (e.note != null && (e.note < 0 || e.note > 20)) violations.push({ propertyPath: `lignes[${li}].evaluations[${ei}].note`, message: 'La note doit être comprise entre 0 et 20.' })
          if (!body.brouillon && e.note == null) violations.push({ propertyPath: `lignes[${li}].evaluations[${ei}].note`, message: 'Cette valeur ne doit pas être nulle.' })
          if (!body.brouillon && !e.niveauAcquis) violations.push({ propertyPath: `lignes[${li}].evaluations[${ei}].niveauAcquis`, message: 'Le niveau est obligatoire.' })
        }),
      )
      if (violations.length) return problem(422, 'Données invalides', violations.map((v) => `${v.propertyPath}: ${v.message}`).join('\n'), violations)
      data.grilles[s.id] = { validee: !body.brouillon, lignes }
      return json({ ok: true, validee: !body.brouillon })
    }
    const saved = data.grilles[s.id]
    return json({
      session: sessionOut(s),
      competences: comps,
      validee: !!saved?.validee,
      modifiableJusqua: saved?.validee ? new Date(Date.now() + 30 * 86_400_000).toISOString() : null,
      lignes: inscs.map((i) => {
        const u = data.users.find((x) => x.id === i.utilisateurId)!
        const l = saved?.lignes.find((x) => x.inscriptionId === i.id)
        return { inscription: i.id, apprenant: { id: u.id, nom: u.nom, prenom: u.prenom }, absent: l?.absent ?? false, evaluations: (l?.evaluations ?? []).map((e) => ({ ...e, validee: !!saved?.validee })) }
      }),
    })
  }

  // ---------- Certifications ----------
  if (route('GET', /^\/me\/certifications$/)) {
    return collection(
      data.certifications.filter((c) => data.inscriptions.find((i) => i.id === c.inscriptionId)?.utilisateurId === user.id).map((c) => {
        const i = data.inscriptions.find((x) => x.id === c.inscriptionId)!
        return { ...c, inscription: inscriptionOut(i) }
      }),
      url,
    )
  }
  if ((r = route('GET', /^\/certifications\/(\d+)\/download-url$/))) {
    const pdf = new Blob(['%PDF-1.4\n% Document de démonstration FORMACTIV\n'], { type: 'application/pdf' })
    return json({ url: URL.createObjectURL(pdf), expiresAt: new Date(Date.now() + 15 * 60_000).toISOString() }, 200, 'application/json')
  }

  // ---------- Tableaux de bord ----------
  if (route('GET', /^\/dashboard$/)) {
    const mine = data.inscriptions.filter((i) => i.utilisateurId === user.id)
    switch (user.role) {
      case 'ROLE_APPRENANT':
        return json({
          formationsSuivies: mine.filter((i) => i.statut !== 'ANNULEE').length,
          tauxCompletion: 72,
          competencesAcquises: 7,
          competencesTotal: 11,
          attestations: data.certifications.length,
          progression: [
            { competence: 'Analyse des risques cyber', pourcentage: 100 },
            { competence: 'Méthodes agiles (Scrum)', pourcentage: 80 },
            { competence: 'Tableaux croisés dynamiques', pourcentage: 55 },
            { competence: 'Communication écrite', pourcentage: 30 },
          ],
          prochainesSessions: mine.filter((i) => i.statut !== 'ANNULEE' && !past(data.sessions.find((s) => s.id === i.sessionId)!.dateDebut)).map((i) => inscriptionOut(i).session),
        })
      case 'ROLE_FORMATEUR':
        return json({
          sessionsAVenir: data.sessions.filter((s) => s.formateurIds.includes(user.id) && !past(s.dateDebut)).map(sessionOut),
          sessionsAEvaluer: data.sessions.filter((s) => s.formateurIds.includes(user.id) && past(s.dateFin) && !data.grilles[s.id]?.validee && s.statut === 'CLOTUREE').map(sessionOut),
          nbApprenants: 23,
        })
      case 'ROLE_CLIENT':
        return json({ salaries: data.salaries.length, tauxCompletion: 64, competencesValidees: 18, inscriptionsEnCours: 6 })
      default:
        return json({
          tauxReussite: 78.5,
          tauxCompletion: 83,
          satisfactionMoyenne: 4.3,
          sessionsEnCours: data.sessions.filter((s) => s.statut === 'EN_COURS').length,
          inscriptionsParMois: data.inscriptionsParMois,
          sessionsAVenir: data.sessions.filter((s) => ['OUVERTE', 'COMPLETE', 'BROUILLON'].includes(s.statut)).map(sessionOut),
        })
    }
  }

  // ---------- Client ----------
  if (route('GET', /^\/entreprise\/salaries$/)) {
    if (user.role !== 'ROLE_CLIENT') return problem(403, 'Accès refusé')
    return collection(data.salaries, url)
  }
  if ((r = route('GET', /^\/exports\/(inscriptions|salaries)$/))) {
    const csv = r[1] === 'salaries'
      ? 'nom;prenom;email;tauxCompletion\n' + data.salaries.map((s) => `${s.nom};${s.prenom};${s.email};${s.tauxCompletion}`).join('\n')
      : 'id;session;apprenant;statut\n' + data.inscriptions.map((i) => `${i.id};${i.sessionId};${i.utilisateurId};${i.statut}`).join('\n')
    return new Response(csv, { status: 200, headers: { 'Content-Type': 'text/csv; charset=utf-8' } })
  }

  // ---------- RGPD ----------
  if (route('GET', /^\/me\/donnees-personnelles$/)) {
    return json({ utilisateur: me(user), inscriptions: data.inscriptions.filter((i) => i.utilisateurId === user.id).map(inscriptionOut), consentements: data.consentements, demandesRgpd: data.demandes }, 200, 'application/json')
  }
  if (route('GET', /^\/me\/consentements$/)) return json(data.consentements, 200, 'application/json')
  if ((r = route('PUT', /^\/me\/consentements\/(\w+)$/))) {
    const c = data.consentements.find((x) => x.finalite === r![1])
    if (!c) return problem(404, 'Finalité inconnue')
    Object.assign(c, { accorde: !!body.accorde, dateAction: today().toISOString() })
    return json(c, 200, 'application/json')
  }
  if (route('GET', /^\/me\/demandes-rgpd$/)) return collection(data.demandes, url)
  if (route('POST', /^\/me\/demandes-rgpd$/)) {
    if (data.demandes.some((d) => d.type === body.type && d.statut === 'OUVERTE')) return problem(409, 'Conflit', 'Une demande identique est déjà en cours de traitement.')
    const now = today()
    const ech = new Date(now)
    ech.setMonth(ech.getMonth() + 1)
    const d = { id: data.nextId++, type: body.type as 'ACCES', statut: 'OUVERTE' as const, dateDemande: now.toISOString(), dateEcheance: ech.toISOString(), reponse: null }
    data.demandes.unshift(d)
    return json(d, 201)
  }

  // ---------- Admin ----------
  if (route('GET', /^\/admin\/utilisateurs$/)) {
    if (user.role !== 'ROLE_ADMIN') return problem(403, 'Accès refusé')
    const q = (url.searchParams.get('q') ?? '').toLowerCase()
    const role = url.searchParams.get('role')
    return collection(
      data.users
        .filter((u) => !q || `${u.nom} ${u.prenom} ${u.email}`.toLowerCase().includes(q))
        .filter((u) => !role || u.role === role)
        .map((u) => ({ ...me(u), actif: u.actif, anonymise: false, dateDerniereConnexion: u.derniereConnexion })),
      url,
    )
  }
  if (route('POST', /^\/admin\/utilisateurs$/)) {
    if (data.users.some((u) => u.email === body.email)) return problem(422, 'Données invalides', '', [{ propertyPath: 'email', message: 'Cette adresse e-mail est déjà utilisée.' }])
    const u: MockUser = { id: data.nextId++, nom: String(body.nom), prenom: String(body.prenom), email: String(body.email), role: body.role as MockUser['role'], actif: true, derniereConnexion: null }
    data.users.push(u)
    return json(me(u), 201)
  }
  if ((r = route('PATCH', /^\/admin\/utilisateurs\/(\d+)$/))) {
    const u = data.users.find((x) => x.id === Number(r![1]))
    if (!u) return problem(404, 'Utilisateur introuvable')
    if (body.role) u.role = body.role as MockUser['role']
    if (body.actif !== undefined) u.actif = !!body.actif
    return json({ ...me(u), actif: u.actif, anonymise: false, dateDerniereConnexion: u.derniereConnexion })
  }
  if (route('GET', /^\/admin\/audit$/)) {
    const a = url.searchParams.get('action')
    return collection(data.audit.filter((e) => !a || e.action === a), url)
  }

  return problem(404, 'Route non simulée', `${method} ${path}`)
}
