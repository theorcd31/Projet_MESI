<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { api, saveBlob } from '@/api/client'
import { buildQuery, readCollection } from '@/api/collection'
import { ApiError, errorMessage } from '@/api/problem'
import type { Session } from '@/api/types'
import PaginationNav from '@/components/PaginationNav.vue'
import ProblemAlert from '@/components/ProblemAlert.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { useNotifyStore } from '@/stores/notify'
import {
  formatPeriod,
  placesLabel,
  SESSION_STATUT_LABELS,
  sessionTitle,
  TRANSITION_LABELS,
  TRANSITIONS_BY_STATUT,
} from '@/utils/format'

const PER_PAGE = 20
const notify = useNotifyStore()
const statut = ref('')
const page = ref(1)
const sessions = ref<Session[]>([])
const total = ref(0)
const loading = ref(true)
const error = ref<unknown>(null)
const busy = ref<number | null>(null)
const exporting = ref(false)

/** Transitions proposées : celles calculées par le workflow serveur si fournies, sinon table locale. */
function transitionsOf(s: Session): string[] {
  const t = (s as Session & { transitionsDisponibles?: string[] }).transitionsDisponibles
  return Array.isArray(t) ? t : (TRANSITIONS_BY_STATUT[s.statut ?? ''] ?? [])
}

async function load() {
  loading.value = true
  error.value = null
  try {
    const res = readCollection<Session>(await api.get('/sessions', buildQuery({ statut: statut.value, page: page.value, itemsPerPage: PER_PAGE })))
    sessions.value = res.items
    total.value = res.total
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

async function apply(s: Session, transition: string) {
  const label = TRANSITION_LABELS[transition] ?? transition
  if (['annuler', 'archiver', 'cloturer'].includes(transition) && !window.confirm(`${label} la session « ${sessionTitle(s)} » ?`)) return
  busy.value = s.id
  try {
    const res = await api.post<Session | null>(`/sessions/${s.id}/transitions/${transition}`)
    if (res && typeof res === 'object' && res.statut) Object.assign(s, res)
    else await load()
    notify.success(`Session « ${sessionTitle(s)} » : ${SESSION_STATUT_LABELS[s.statut ?? ''] ?? s.statut}.`)
  } catch (e) {
    const msg =
      e instanceof ApiError && e.status === 409
        ? e.detail || `Transition « ${label} » impossible dans l'état actuel de la session.`
        : errorMessage(e)
    notify.error(msg)
  } finally {
    busy.value = null
  }
}

async function exportCsv() {
  exporting.value = true
  try {
    const blob = await api.get<Blob>('/exports/inscriptions', '?format=csv', { as: 'blob' })
    saveBlob(blob, `formactiv-inscriptions-${new Date().toISOString().slice(0, 10)}.csv`)
    notify.success('Export CSV des inscriptions téléchargé.')
  } catch (e) {
    notify.error(`Export impossible : ${errorMessage(e)}`)
  } finally {
    exporting.value = false
  }
}

watch(statut, () => {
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
        <h1>Gestion des sessions</h1>
        <p>Pilotez le cycle de vie des sessions (ouverture, démarrage, clôture…).</p>
      </div>
      <button type="button" class="btn btn--secondary" :disabled="exporting" @click="exportCsv">
        {{ exporting ? 'Export…' : 'Exporter les inscriptions (CSV)' }}
      </button>
    </div>

    <div class="toolbar">
      <div class="field">
        <label for="ms-statut">Filtrer par statut</label>
        <select id="ms-statut" v-model="statut">
          <option value="">Tous les statuts</option>
          <option v-for="(l, k) in SESSION_STATUT_LABELS" :key="k" :value="k">{{ l }}</option>
        </select>
      </div>
    </div>

    <ProblemAlert :error="error" />
    <p v-if="loading" class="loading" role="status">Chargement…</p>
    <div v-else class="table-wrap">
      <table>
        <caption>Sessions ({{ total }}){{ statut ? ` — statut « ${SESSION_STATUT_LABELS[statut]} »` : '' }}</caption>
        <thead>
          <tr>
            <th scope="col">Formation</th>
            <th scope="col">Dates</th>
            <th scope="col">Lieu</th>
            <th scope="col">Places</th>
            <th scope="col">Statut</th>
            <th scope="col">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="s in sessions" :key="s.id" :aria-busy="busy === s.id">
            <th scope="row"><RouterLink :to="`/sessions/${s.id}`">{{ sessionTitle(s) }}</RouterLink></th>
            <td>{{ formatPeriod(s.dateDebut, s.dateFin) }}</td>
            <td>{{ s.lieu ?? '—' }}</td>
            <td>{{ placesLabel(s.placesRestantes, s.statut) }}<span v-if="s.capacite" class="muted"> / {{ s.capacite }}</span></td>
            <td><StatusBadge :value="s.statut" /></td>
            <td>
              <div class="acts">
                <button
                  v-for="t in transitionsOf(s)"
                  :key="t"
                  type="button"
                  class="btn btn--small"
                  :class="t === 'annuler' ? 'btn--danger' : 'btn--secondary'"
                  :disabled="busy === s.id"
                  @click="apply(s, t)"
                >
                  {{ TRANSITION_LABELS[t] ?? t }}<span class="sr-only"> la session « {{ sessionTitle(s) }} » du {{ formatPeriod(s.dateDebut, s.dateFin) }}</span>
                </button>
                <span v-if="!transitionsOf(s).length" class="muted">Aucune action</span>
              </div>
            </td>
          </tr>
          <tr v-if="!sessions.length">
            <td colspan="6" class="muted">Aucune session.</td>
          </tr>
        </tbody>
      </table>
    </div>
    <PaginationNav v-model:page="page" :total="total" :per-page="PER_PAGE" />
  </div>
</template>

<style scoped>
.acts {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
}
</style>
