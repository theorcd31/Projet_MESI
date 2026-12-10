<script setup lang="ts">
import type { Session } from '@/api/types'
import StatusBadge from '@/components/StatusBadge.vue'
import { formatPeriod, placesLabel, sessionTitle } from '@/utils/format'

defineProps<{ caption: string; sessions: Session[]; showPlaces?: boolean; evaluate?: boolean }>()
</script>

<template>
  <div class="table-wrap">
    <table>
      <caption>{{ caption }}</caption>
      <thead>
        <tr>
          <th scope="col">Formation</th>
          <th scope="col">Dates</th>
          <th scope="col">Lieu</th>
          <th v-if="showPlaces" scope="col">Places</th>
          <th scope="col">Statut</th>
          <th v-if="evaluate" scope="col"><span class="sr-only">Action</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="s in sessions" :key="s.id">
          <th scope="row"><RouterLink :to="`/sessions/${s.id}`">{{ sessionTitle(s) }}</RouterLink></th>
          <td>{{ formatPeriod(s.dateDebut, s.dateFin) }}</td>
          <td>{{ s.lieu ?? '—' }}</td>
          <td v-if="showPlaces">{{ placesLabel(s.placesRestantes, s.statut) }}</td>
          <td><StatusBadge :value="s.statut" /></td>
          <td v-if="evaluate">
            <RouterLink :to="`/formateur/sessions/${s.id}/evaluations`" class="btn btn--small">
              Saisir les évaluations<span class="sr-only"> de « {{ sessionTitle(s) }} »</span>
            </RouterLink>
          </td>
        </tr>
        <tr v-if="!sessions.length">
          <td :colspan="4 + (showPlaces ? 1 : 0) + (evaluate ? 1 : 0)" class="muted">Aucune session.</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
