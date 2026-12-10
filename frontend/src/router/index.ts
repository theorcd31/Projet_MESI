import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'
import type { RoleCode } from '@/api/types'
import { useAuthStore } from '@/stores/auth'
import { useNotifyStore } from '@/stores/notify'

declare module 'vue-router' {
  interface RouteMeta {
    title?: string
    public?: boolean
    roles?: RoleCode[]
  }
}

const ALL: RoleCode[] = ['ROLE_ADMIN', 'ROLE_RESPONSABLE', 'ROLE_FORMATEUR', 'ROLE_APPRENANT', 'ROLE_CLIENT']
const PILOTAGE: RoleCode[] = ['ROLE_ADMIN', 'ROLE_RESPONSABLE']

// Découpage par route : chaque écran est un chunk chargé à la demande (éco-conception).
const routes: RouteRecordRaw[] = [
  {
    path: '/connexion',
    name: 'login',
    component: () => import('@/views/LoginView.vue'),
    meta: { title: 'Connexion', public: true },
  },
  {
    path: '/',
    component: () => import('@/layouts/AppLayout.vue'),
    children: [
      { path: '', redirect: { name: 'dashboard' } },
      {
        path: 'tableau-de-bord',
        name: 'dashboard',
        component: () => import('@/views/DashboardView.vue'),
        meta: { title: 'Tableau de bord', roles: ALL },
      },
      {
        path: 'catalogue',
        name: 'catalogue',
        component: () => import('@/views/CatalogueView.vue'),
        meta: { title: 'Catalogue des formations', roles: ALL },
      },
      {
        path: 'formations/:id',
        name: 'formation',
        component: () => import('@/views/FormationView.vue'),
        meta: { title: 'Fiche formation', roles: ALL },
      },
      {
        path: 'sessions/:id',
        name: 'session',
        component: () => import('@/views/SessionView.vue'),
        meta: { title: 'Fiche session', roles: ALL },
      },
      {
        path: 'mes-sessions',
        name: 'my-sessions',
        component: () => import('@/views/MySessionsView.vue'),
        meta: { title: 'Mes sessions', roles: ['ROLE_APPRENANT'] },
      },
      {
        path: 'mes-attestations',
        name: 'my-certifications',
        component: () => import('@/views/MyCertificationsView.vue'),
        meta: { title: 'Mes attestations et certificats', roles: ['ROLE_APPRENANT'] },
      },
      {
        path: 'formateur/sessions',
        name: 'trainer-sessions',
        component: () => import('@/views/TrainerSessionsView.vue'),
        meta: { title: 'Mes sessions animées', roles: ['ROLE_FORMATEUR'] },
      },
      {
        path: 'formateur/sessions/:id/evaluations',
        name: 'evaluations',
        component: () => import('@/views/EvaluationGridView.vue'),
        meta: { title: 'Saisie des évaluations', roles: ['ROLE_FORMATEUR'] },
      },
      {
        path: 'mes-donnees',
        name: 'personal-data',
        component: () => import('@/views/PersonalDataView.vue'),
        meta: { title: 'Mes données personnelles', roles: ALL },
      },
      {
        path: 'gestion/sessions',
        name: 'manage-sessions',
        component: () => import('@/views/ManageSessionsView.vue'),
        meta: { title: 'Gestion des sessions', roles: PILOTAGE },
      },
      {
        path: 'entreprise/salaries',
        name: 'employees',
        component: () => import('@/views/EmployeesView.vue'),
        meta: { title: 'Suivi des salariés', roles: ['ROLE_CLIENT'] },
      },
      {
        path: 'admin/utilisateurs',
        name: 'admin-users',
        component: () => import('@/views/AdminUsersView.vue'),
        meta: { title: 'Utilisateurs', roles: ['ROLE_ADMIN'] },
      },
      {
        path: 'admin/audit',
        name: 'admin-audit',
        component: () => import('@/views/AdminAuditView.vue'),
        meta: { title: "Journal d'audit", roles: ['ROLE_ADMIN'] },
      },
      {
        path: 'acces-refuse',
        name: 'forbidden',
        component: () => import('@/views/NotFoundView.vue'),
        props: { forbidden: true },
        meta: { title: 'Accès refusé', roles: ALL },
      },
      {
        path: ':pathMatch(.*)*',
        name: 'not-found',
        component: () => import('@/views/NotFoundView.vue'),
        meta: { title: 'Page introuvable', roles: ALL },
      },
    ],
  },
]

export const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior: () => ({ top: 0 }),
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  await auth.init()
  if (to.meta.public) {
    return auth.isAuthenticated && to.name === 'login' ? { name: 'dashboard' } : true
  }
  if (!auth.isAuthenticated) {
    return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} }
  }
  if (to.meta.roles && !auth.hasRole(...to.meta.roles)) {
    return { name: 'forbidden' }
  }
  return true
})

// RGAA : titre de page mis à jour et focus déplacé sur le h1 à chaque navigation.
router.afterEach((to, from, failure) => {
  if (failure) return
  const title = to.meta.title ?? 'FORMACTIV'
  document.title = `${title} — FORMACTIV`
  if (from.matched.length === 0) return // premier affichage : focus naturel
  useNotifyStore().announce(`Page chargée : ${title}`)
  setTimeout(() => {
    const h1 = document.querySelector<HTMLElement>('main h1, h1')
    if (h1) {
      h1.setAttribute('tabindex', '-1')
      h1.focus({ preventScroll: true })
    }
  }, 120)
})
