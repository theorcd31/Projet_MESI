<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api, saveBlob } from '@/api/client'
import { readList } from '@/api/collection'
import { errorMessage } from '@/api/problem'
import type { Salarie } from '@/api/types'
import ProblemAlert from '@/components/ProblemAlert.vue'
import ProgressBar from '@/components/ProgressBar.vue'
import { useAuthStore } from '@/stores/auth'
import { useNotifyStore } from '@/stores/notify'
import { fullName } from '@/utils/format'

const auth = useAuthStore()
const notify = useNotifyStore()
const salaries = ref<Salarie[]>([])
const loading = ref(true)
const error = ref<unknown>(null)
const q = ref('')
const exporting = ref(false)

const entreprise = computed(() => {
  const e = auth.user?.entreprise
  return typeof e === 'object' && e ? e.raisonSociale : typeof e === 'string' ? e : ''
})

const filtered = computed(() => {
  const s = q.value.trim().toLowerCase()
  return s ? salaries.value.filter((x) => `${x.prenom} ${x.nom} ${x.email ?? ''}`.toLowerCase().includes(s)) : salaries.value
})

function nbInscriptions(s: Salarie): number | string {
  if (Array.isArray(s.inscriptions)) return s.inscriptions.length
  return s.inscriptions ?? s.formationsEnCours ?? '—'
}

onMounted(async () => {
  try {
    salaries.value = readList<Salarie>(await api.get('/entreprise/salaries', '?itemsPerPage=500'))
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
})

async function exportCsv() {
  exporting.value = true
  try {
    const blob = await api.get<Blob>('/exports/salaries', '?format=csv', { as: 'blob' })
    saveBlob(blob, `formactiv-salaries-${new Date().toISOString().slice(0, 10)}.csv`)
    notify.success('Export CSV des salariés téléchargé.')
  } catch (e) {
    notify.error(`Export impossible : ${errorMessage(e)}`)
  } finally {
    exporting.value = false
  }
}
</script>

<template>
  <div>
    <div class="page-header">
      <div>
        <h1>Suivi des salariés</h1>
        <p>Progression des salariés {{ entreprise ? `de ${entreprise}` : 'de votre entreprise' }}.</p>
      </div>
      <button type="button" class="btn" :disabled="exporting" @click="exportCsv">
        {{ exporting ? 'Export…' : 'Exporter en CSV' }}
      </button>
    </div>

    <div class="toolbar">
      <div class="field">
        <label for="emp-q">Rechercher un salarié</label>
        <input id="emp-q" v-model="q" type="search" aria-controls="emp-table" />
      </div>
    </div>
    <p class="sr-only" role="status">{{ loading ? '' : `${filtered.length} salarié(s) affiché(s).` }}</p>

    <ProblemAlert :error="error" />
    <p v-if="loading" class="loading">Chargement…</p>
    <div v-else id="emp-table" class="table-wrap">
      <table>
        <caption>Salariés ({{ filtered.length }})</caption>
        <thead>
          <tr>
            <th scope="col">Salarié</th>
            <th scope="col">E-mail</th>
            <th scope="col" class="num">Inscriptions</th>
            <th scope="col" class="num">Compétences validées</th>
            <th scope="col">Taux de complétion</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="s in filtered" :key="s.id">
            <th scope="row">{{ fullName(s) }}</th>
            <td>{{ s.email ?? '—' }}</td>
            <td class="num">{{ nbInscriptions(s) }}</td>
            <td class="num">{{ s.competencesValidees ?? '—' }}</td>
            <td class="progress-cell">
              <ProgressBar :value="s.tauxCompletion ?? s.progression ?? 0" :label="`Taux de complétion de ${fullName(s)}`" />
            </td>
          </tr>
          <tr v-if="!filtered.length">
            <td colspan="5" class="muted">Aucun salarié.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<style scoped>
.progress-cell {
  min-width: 180px;
}
</style>
