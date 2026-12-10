<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { api } from '@/api/client'
import { buildQuery, readCollection } from '@/api/collection'
import type { Session } from '@/api/types'
import PaginationNav from '@/components/PaginationNav.vue'
import ProblemAlert from '@/components/ProblemAlert.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { formatPeriod, isPast, modaliteLabel, sessionTitle } from '@/utils/format'

const PER_PAGE = 20
const sessions = ref<Session[]>([])
const total = ref(0)
const page = ref(1)
const loading = ref(true)
const error = ref<unknown>(null)

async function load() {
  loading.value = true
  error.value = null
  try {
    const res = readCollection<Session>(await api.get('/sessions', buildQuery({ mine: 1, page: page.value, itemsPerPage: PER_PAGE })))
    sessions.value = res.items
    total.value = res.total
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

function canEvaluate(s: Session): boolean {
  return isPast(s.dateFin) && s.statut !== 'ANNULEE'
}

watch(page, load)
onMounted(load)
</script>

<template>
  <div>
    <div class="page-header">
      <div>
        <h1>Mes sessions animées</h1>
        <p>Sessions auxquelles vous êtes affecté(e) en tant que formateur.</p>
      </div>
    </div>
    <ProblemAlert :error="error" />
    <p v-if="loading" class="loading" role="status">Chargement…</p>
    <div v-else class="table-wrap">
      <table>
        <caption>Sessions animées ({{ total }})</caption>
        <thead>
          <tr>
            <th scope="col">Formation</th>
            <th scope="col">Dates</th>
            <th scope="col">Lieu</th>
            <th scope="col">Modalité</th>
            <th scope="col">Statut</th>
            <th scope="col">Évaluations</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="s in sessions" :key="s.id">
            <th scope="row"><RouterLink :to="`/sessions/${s.id}`">{{ sessionTitle(s) }}</RouterLink></th>
            <td>{{ formatPeriod(s.dateDebut, s.dateFin) }}</td>
            <td>{{ s.lieu ?? '—' }}</td>
            <td>{{ modaliteLabel(s.modalite) }}</td>
            <td><StatusBadge :value="s.statut" /></td>
            <td>
              <RouterLink v-if="canEvaluate(s)" :to="`/formateur/sessions/${s.id}/evaluations`" class="btn btn--small">
                Saisir<span class="sr-only"> les évaluations de « {{ sessionTitle(s) }} »</span>
              </RouterLink>
              <span v-else class="muted">Après la fin de session</span>
            </td>
          </tr>
          <tr v-if="!sessions.length">
            <td colspan="6" class="muted">Aucune session affectée.</td>
          </tr>
        </tbody>
      </table>
    </div>
    <PaginationNav v-model:page="page" :total="total" :per-page="PER_PAGE" />
  </div>
</template>
