<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue'
import { api } from '@/api/client'
import { buildQuery, readCollection } from '@/api/collection'
import { errorMessage, violationsByField } from '@/api/problem'
import type { AdminUtilisateur, RoleCode } from '@/api/types'
import { ROLE_LABELS } from '@/api/types'
import PaginationNav from '@/components/PaginationNav.vue'
import ProblemAlert from '@/components/ProblemAlert.vue'
import { useAuthStore } from '@/stores/auth'
import { useNotifyStore } from '@/stores/notify'
import { formatDateTime, fullName } from '@/utils/format'

const PER_PAGE = 20
const auth = useAuthStore()
const notify = useNotifyStore()
const users = ref<AdminUtilisateur[]>([])
const total = ref(0)
const page = ref(1)
const q = ref('')
const role = ref('')
const loading = ref(true)
const error = ref<unknown>(null)
const busy = ref<number | null>(null)

function roleOf(u: AdminUtilisateur): RoleCode {
  return (typeof u.role === 'object' ? u.role.code : u.role) as RoleCode
}

async function load() {
  loading.value = true
  error.value = null
  try {
    const res = readCollection<AdminUtilisateur>(
      await api.get('/admin/utilisateurs', buildQuery({ page: page.value, itemsPerPage: PER_PAGE, q: q.value.trim(), role: role.value })),
    )
    users.value = res.items
    total.value = res.total
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

async function patch(u: AdminUtilisateur, body: Partial<{ role: RoleCode; actif: boolean }>, message: string) {
  busy.value = u.id
  try {
    const res = await api.patch<AdminUtilisateur>(`/admin/utilisateurs/${u.id}`, body)
    Object.assign(u, res && typeof res === 'object' && res.id ? res : body)
    notify.success(message)
  } catch (e) {
    notify.error(errorMessage(e))
    await load()
  } finally {
    busy.value = null
  }
}

function changeRole(u: AdminUtilisateur, value: string) {
  if (!window.confirm(`Attribuer le rôle « ${ROLE_LABELS[value as RoleCode]} » à ${fullName(u)} ?`)) {
    load()
    return
  }
  patch(u, { role: value as RoleCode }, `Rôle de ${fullName(u)} modifié : ${ROLE_LABELS[value as RoleCode]}.`)
}

function toggleActive(u: AdminUtilisateur) {
  patch(u, { actif: !u.actif }, `Compte de ${fullName(u)} ${u.actif ? 'désactivé' : 'réactivé'}.`)
}

// ---- Création ----
const showCreate = ref(false)
const form = reactive({ prenom: '', nom: '', email: '', role: 'ROLE_APPRENANT' as RoleCode, password: '' })
const createErrors = ref<Record<string, string>>({})
const createError = ref<unknown>(null)
const creating = ref(false)

async function create() {
  createErrors.value = {}
  createError.value = null
  const fe: Record<string, string> = {}
  if (!form.prenom.trim()) fe.prenom = 'Le prénom est obligatoire.'
  if (!form.nom.trim()) fe.nom = 'Le nom est obligatoire.'
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim())) fe.email = 'Adresse e-mail invalide (ex. nom@domaine.fr).'
  if (form.password.length < 12) fe.password = 'Le mot de passe doit contenir au moins 12 caractères.'
  if (Object.keys(fe).length) {
    createErrors.value = fe
    document.getElementById(`nu-${Object.keys(fe)[0]}`)?.focus()
    return
  }
  creating.value = true
  try {
    await api.post('/admin/utilisateurs', { ...form, email: form.email.trim() })
    notify.success(`Compte créé pour ${form.prenom} ${form.nom}.`)
    Object.assign(form, { prenom: '', nom: '', email: '', password: '', role: 'ROLE_APPRENANT' })
    showCreate.value = false
    await load()
  } catch (e) {
    createErrors.value = violationsByField(e)
    createError.value = e
  } finally {
    creating.value = false
  }
}

let t: ReturnType<typeof setTimeout> | undefined
watch(q, () => {
  clearTimeout(t)
  t = setTimeout(() => {
    page.value = 1
    load()
  }, 350)
})
watch(role, () => {
  page.value = 1
  load()
})
watch(page, load)
onMounted(load)
</script>

<template>
  <div>
    <div class="page-header">
      <div>
        <h1>Utilisateurs</h1>
        <p>Gestion des comptes et des rôles (chaque changement de rôle est tracé dans le journal d'audit).</p>
      </div>
      <button type="button" class="btn" :aria-expanded="showCreate" aria-controls="nu-form" @click="showCreate = !showCreate">
        {{ showCreate ? 'Fermer le formulaire' : 'Créer un compte' }}
      </button>
    </div>

    <section v-if="showCreate" id="nu-form" class="card mb" aria-labelledby="nu-h">
      <h2 id="nu-h">Nouveau compte</h2>
      <ProblemAlert :error="createError" />
      <form class="form-grid" novalidate @submit.prevent="create">
        <div v-for="f in (['prenom', 'nom', 'email', 'password'] as const)" :key="f" class="field">
          <label :for="`nu-${f}`">{{ { prenom: 'Prénom', nom: 'Nom', email: 'Adresse e-mail', password: 'Mot de passe provisoire' }[f] }} <abbr title="obligatoire">*</abbr></label>
          <input
            :id="`nu-${f}`"
            v-model="form[f]"
            :type="f === 'email' ? 'email' : f === 'password' ? 'password' : 'text'"
            :autocomplete="f === 'password' ? 'new-password' : 'off'"
            required
            :aria-invalid="!!createErrors[f]"
            :aria-describedby="createErrors[f] ? `nu-${f}-err` : undefined"
          />
          <p v-if="createErrors[f]" :id="`nu-${f}-err`" class="field-error">{{ createErrors[f] }}</p>
        </div>
        <div class="field">
          <label for="nu-role">Rôle</label>
          <select id="nu-role" v-model="form.role">
            <option v-for="(l, k) in ROLE_LABELS" :key="k" :value="k">{{ l }}</option>
          </select>
        </div>
        <div class="field end">
          <button type="submit" class="btn" :disabled="creating">Créer le compte</button>
        </div>
      </form>
    </section>

    <div class="toolbar">
      <div class="field">
        <label for="au-q">Rechercher</label>
        <input id="au-q" v-model="q" type="search" placeholder="Nom, e-mail…" />
      </div>
      <div class="field">
        <label for="au-role">Rôle</label>
        <select id="au-role" v-model="role">
          <option value="">Tous les rôles</option>
          <option v-for="(l, k) in ROLE_LABELS" :key="k" :value="k">{{ l }}</option>
        </select>
      </div>
    </div>

    <ProblemAlert :error="error" />
    <p v-if="loading" class="loading" role="status">Chargement…</p>
    <div v-else class="table-wrap">
      <table>
        <caption>Comptes utilisateurs ({{ total }})</caption>
        <thead>
          <tr>
            <th scope="col">Nom</th>
            <th scope="col">E-mail</th>
            <th scope="col">Rôle</th>
            <th scope="col">État</th>
            <th scope="col">Dernière connexion</th>
            <th scope="col">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="u in users" :key="u.id">
            <th scope="row">{{ fullName(u) }}</th>
            <td>{{ u.email }}</td>
            <td>
              <label :for="`role-${u.id}`" class="sr-only">Rôle de {{ fullName(u) }}</label>
              <select
                :id="`role-${u.id}`"
                :value="roleOf(u)"
                :disabled="busy === u.id || u.id === auth.user?.id || u.anonymise"
                @change="changeRole(u, ($event.target as HTMLSelectElement).value)"
              >
                <option v-for="(l, k) in ROLE_LABELS" :key="k" :value="k">{{ l }}</option>
              </select>
            </td>
            <td>
              <span v-if="u.anonymise" class="badge badge--neutral"><span aria-hidden="true">⊘</span>Anonymisé</span>
              <span v-else-if="u.actif" class="badge badge--success"><span aria-hidden="true">✓</span>Actif</span>
              <span v-else class="badge badge--danger"><span aria-hidden="true">✕</span>Désactivé</span>
            </td>
            <td>{{ formatDateTime(u.dateDerniereConnexion) }}</td>
            <td>
              <button
                v-if="!u.anonymise && u.id !== auth.user?.id"
                type="button"
                class="btn btn--small"
                :class="u.actif ? 'btn--danger' : 'btn--secondary'"
                :disabled="busy === u.id"
                @click="toggleActive(u)"
              >
                {{ u.actif ? 'Désactiver' : 'Réactiver' }}<span class="sr-only"> le compte de {{ fullName(u) }}</span>
              </button>
            </td>
          </tr>
          <tr v-if="!users.length">
            <td colspan="6" class="muted">Aucun utilisateur.</td>
          </tr>
        </tbody>
      </table>
    </div>
    <PaginationNav v-model:page="page" :total="total" :per-page="PER_PAGE" />
  </div>
</template>

<style scoped>
.mb {
  margin-bottom: 1.5rem;
}
.mb h2 {
  margin-top: 0;
}
.form-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 0 1rem;
}
.end {
  justify-content: flex-end;
}
td select {
  min-width: 190px;
}
</style>
