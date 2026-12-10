<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { api } from '@/api/client'
import { buildQuery, readCollection } from '@/api/collection'
import type { AuditEntry } from '@/api/types'
import PaginationNav from '@/components/PaginationNav.vue'
import ProblemAlert from '@/components/ProblemAlert.vue'
import { formatDateTime, fullName } from '@/utils/format'

const PER_PAGE = 30
const entries = ref<AuditEntry[]>([])
const total = ref(0)
const page = ref(1)
const action = ref('')
const loading = ref(true)
const error = ref<unknown>(null)

const ACTIONS: Record<string, string> = {
  LOGIN_SUCCESS: 'Connexion réussie',
  LOGIN_FAILURE: 'Échec de connexion',
  EXPORT: 'Export de données',
  SUPPRESSION: 'Suppression',
  EVALUATION_MODIFIEE: "Modification d'évaluation",
  CHANGEMENT_ROLE: 'Changement de rôle',
}

async function load() {
  loading.value = true
  error.value = null
  try {
    const res = readCollection<AuditEntry>(await api.get('/admin/audit', buildQuery({ page: page.value, itemsPerPage: PER_PAGE, action: action.value })))
    entries.value = res.items
    total.value = res.total
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

function who(e: AuditEntry): string {
  if (!e.utilisateur) return 'Système / anonyme'
  if (typeof e.utilisateur === 'string') return e.utilisateur
  return fullName(e.utilisateur)
}

function details(e: AuditEntry): string {
  if (!e.details) return '—'
  return Object.entries(e.details)
    .map(([k, v]) => `${k} : ${typeof v === 'object' ? JSON.stringify(v) : String(v)}`)
    .join(' · ')
}

watch(action, () => {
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
        <h1>Journal d'audit</h1>
        <p>Traçabilité des actions sensibles (connexions, exports, suppressions, évaluations, rôles).</p>
      </div>
    </div>
    <div class="toolbar">
      <div class="field">
        <label for="audit-action">Type d'action</label>
        <select id="audit-action" v-model="action">
          <option value="">Toutes les actions</option>
          <option v-for="(l, k) in ACTIONS" :key="k" :value="k">{{ l }}</option>
        </select>
      </div>
    </div>
    <ProblemAlert :error="error" />
    <p v-if="loading" class="loading" role="status">Chargement…</p>
    <div v-else class="table-wrap">
      <table>
        <caption>Événements journalisés ({{ total }})</caption>
        <thead>
          <tr>
            <th scope="col">Date et heure</th>
            <th scope="col">Action</th>
            <th scope="col">Utilisateur</th>
            <th scope="col">Adresse IP</th>
            <th scope="col">Détails</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="e in entries" :key="e.id">
            <td>{{ formatDateTime(e.horodatage) }}</td>
            <th scope="row">{{ ACTIONS[e.action] ?? e.action }}</th>
            <td>{{ who(e) }}</td>
            <td><code>{{ e.adresseIp ?? '—' }}</code></td>
            <td class="details">{{ details(e) }}</td>
          </tr>
          <tr v-if="!entries.length">
            <td colspan="5" class="muted">Aucun événement.</td>
          </tr>
        </tbody>
      </table>
    </div>
    <PaginationNav v-model:page="page" :total="total" :per-page="PER_PAGE" label="Pagination du journal" />
  </div>
</template>

<style scoped>
.details {
  font-size: 0.85rem;
  max-width: 420px;
  word-break: break-word;
}
</style>
