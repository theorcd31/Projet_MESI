<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import type { RoleCode } from '@/api/types'
import { useAuthStore } from '@/stores/auth'
import { fullName, initials, roleLabel } from '@/utils/format'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()
const menuOpen = ref(false)

interface Item {
  to: string
  label: string
  icon: string
  roles: RoleCode[]
}

const ALL: RoleCode[] = ['ROLE_ADMIN', 'ROLE_RESPONSABLE', 'ROLE_FORMATEUR', 'ROLE_APPRENANT', 'ROLE_CLIENT']

const ITEMS: Item[] = [
  { to: '/tableau-de-bord', label: 'Tableau de bord', icon: '▦', roles: ALL },
  { to: '/catalogue', label: 'Catalogue', icon: '☰', roles: ALL },
  { to: '/mes-sessions', label: 'Mes sessions', icon: '◷', roles: ['ROLE_APPRENANT'] },
  { to: '/mes-attestations', label: 'Mes attestations', icon: '✦', roles: ['ROLE_APPRENANT'] },
  { to: '/formateur/sessions', label: 'Sessions animées', icon: '◷', roles: ['ROLE_FORMATEUR'] },
  { to: '/gestion/sessions', label: 'Gestion des sessions', icon: '⚙', roles: ['ROLE_ADMIN', 'ROLE_RESPONSABLE'] },
  { to: '/entreprise/salaries', label: 'Mes salariés', icon: '👥', roles: ['ROLE_CLIENT'] },
  { to: '/admin/utilisateurs', label: 'Utilisateurs', icon: '👤', roles: ['ROLE_ADMIN'] },
  { to: '/admin/audit', label: "Journal d'audit", icon: '⎙', roles: ['ROLE_ADMIN'] },
  { to: '/mes-donnees', label: 'Mes données personnelles', icon: '🔒', roles: ALL },
]

const items = computed(() => ITEMS.filter((i) => auth.role && i.roles.includes(auth.role)))

watch(
  () => route.fullPath,
  () => (menuOpen.value = false),
)

async function logout() {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <div class="shell">
    <header class="topbar">
      <button
        type="button"
        class="topbar__burger"
        :aria-expanded="menuOpen"
        aria-controls="menu-principal"
        @click="menuOpen = !menuOpen"
      >
        <span aria-hidden="true">☰</span><span class="sr-only">Menu</span>
      </button>
      <RouterLink to="/tableau-de-bord" class="brand brand--top">FORMACTIV</RouterLink>
      <div class="user">
        <span class="avatar" aria-hidden="true">{{ initials(auth.user) }}</span>
        <span class="user__text">
          <span class="user__name">{{ fullName(auth.user) }}</span>
          <span class="user__role">{{ roleLabel(auth.role) }}</span>
        </span>
        <button type="button" class="btn btn--secondary btn--small" @click="logout">Se déconnecter</button>
      </div>
    </header>

    <nav id="menu-principal" class="sidebar" :class="{ 'sidebar--open': menuOpen }" aria-label="Menu principal">
      <RouterLink to="/tableau-de-bord" class="brand">
        <span class="brand__logo" aria-hidden="true">F</span>
        FORMACTIV
      </RouterLink>
      <ul>
        <li v-for="i in items" :key="i.to">
          <RouterLink :to="i.to" class="nav-link" active-class="nav-link--active">
            <span class="nav-link__icon" aria-hidden="true">{{ i.icon }}</span>{{ i.label }}
          </RouterLink>
        </li>
      </ul>
    </nav>

    <main id="contenu" class="main">
      <RouterView />
    </main>
  </div>
</template>

<style scoped>
.shell {
  display: grid;
  grid-template-columns: 250px 1fr;
  grid-template-rows: auto 1fr;
  grid-template-areas:
    'side top'
    'side main';
  min-height: 100vh;
}
.topbar {
  grid-area: top;
  display: flex;
  align-items: center;
  gap: 1rem;
  background: #fff;
  border-bottom: 1px solid var(--border);
  padding: 0.6rem 1.5rem;
}
.topbar__burger,
.brand--top {
  display: none;
}
.user {
  margin-left: auto;
  display: flex;
  align-items: center;
  gap: 0.75rem;
}
.avatar {
  display: inline-grid;
  place-items: center;
  width: 2.4rem;
  height: 2.4rem;
  border-radius: 50%;
  background: var(--teal-strong);
  color: #fff;
  font-weight: 700;
  font-size: 0.9rem;
}
.user__text {
  display: flex;
  flex-direction: column;
  line-height: 1.2;
}
.user__name {
  font-weight: 600;
}
.user__role {
  font-size: 0.8rem;
  color: var(--muted);
}
.sidebar {
  grid-area: side;
  background: var(--navy);
  color: #fff;
  padding: 1.25rem 0.75rem;
}
.brand {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  color: #fff;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-decoration: none;
  padding: 0 0.5rem 1.25rem;
  font-size: 1.15rem;
}
.brand:hover {
  color: #fff;
}
.brand__logo {
  display: inline-grid;
  place-items: center;
  width: 2rem;
  height: 2rem;
  border-radius: 6px;
  background: var(--teal);
}
.sidebar ul {
  list-style: none;
  margin: 0;
  padding: 0;
}
.nav-link {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  padding: 0.6rem 0.75rem;
  margin-bottom: 0.2rem;
  border-radius: 6px;
  color: #d9e6ec;
  text-decoration: none;
  border-left: 4px solid transparent;
}
.nav-link:hover {
  background: var(--navy-2);
  color: #fff;
}
.nav-link--active {
  background: var(--navy-2);
  color: #fff;
  font-weight: 700;
  border-left-color: var(--teal);
}
.nav-link__icon {
  width: 1.25rem;
  text-align: center;
}
.sidebar :focus-visible {
  outline-color: var(--focus);
}
.main {
  grid-area: main;
  padding: 1.75rem 2rem 3rem;
  max-width: 1280px;
  width: 100%;
}
.main:focus {
  outline: none;
}

@media (max-width: 860px) {
  .shell {
    grid-template-columns: 1fr;
    grid-template-areas:
      'top'
      'main';
  }
  .topbar__burger {
    display: inline-block;
    font-size: 1.4rem;
    background: none;
    border: 1px solid var(--border);
    border-radius: 6px;
    padding: 0.2rem 0.6rem;
    cursor: pointer;
  }
  .brand--top {
    display: inline;
    color: var(--navy);
    padding: 0;
  }
  .user__text {
    display: none;
  }
  .sidebar {
    display: none;
    position: fixed;
    inset: 3.6rem 0 0 0;
    z-index: 50;
    overflow-y: auto;
  }
  .sidebar--open {
    display: block;
  }
  .main {
    padding: 1.25rem 1rem 3rem;
  }
}
</style>
