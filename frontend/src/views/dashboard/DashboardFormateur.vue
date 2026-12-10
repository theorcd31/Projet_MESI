<script setup lang="ts">
import { computed } from 'vue'
import { readList } from '@/api/collection'
import type { DashboardFormateur, Session } from '@/api/types'
import KpiCard from '@/components/KpiCard.vue'
import SessionsTable from './SessionsTable.vue'

const props = defineProps<{ data: Record<string, unknown> }>()
const d = computed(() => props.data as unknown as DashboardFormateur)
// `sessionsAVenir` peut être un nombre ou une liste selon l'implémentation.
const aVenirList = computed(() => (typeof d.value.sessionsAVenir === 'number' ? [] : readList<Session>(d.value.sessionsAVenir ?? [])))
const aVenirCount = computed(() => (typeof d.value.sessionsAVenir === 'number' ? d.value.sessionsAVenir : aVenirList.value.length))
const aEvaluer = computed(() => readList<Session>(d.value.sessionsAEvaluer ?? []))
</script>

<template>
  <div>
    <h2 class="sr-only">Indicateurs clés</h2>
    <div class="grid grid--kpi">
      <KpiCard label="Sessions à venir" :value="aVenirCount" />
      <KpiCard label="Sessions à évaluer" :value="aEvaluer.length" />
      <KpiCard label="Apprenants suivis" :value="d.nbApprenants ?? 0" />
    </div>

    <h2>Sessions à évaluer</h2>
    <p class="muted">La saisie est possible après la date de fin de session, pour les sessions qui vous sont affectées.</p>
    <SessionsTable caption="Sessions terminées en attente d'évaluation" :sessions="aEvaluer" evaluate />

    <template v-if="aVenirList.length">
      <h2>Mes prochaines sessions</h2>
      <SessionsTable caption="Mes prochaines sessions animées" :sessions="aVenirList" show-places />
    </template>
    <p class="mt"><RouterLink to="/formateur/sessions">Voir toutes mes sessions animées</RouterLink></p>
  </div>
</template>

<style scoped>
.mt {
  margin-top: 1rem;
}
</style>
