<script setup lang="ts">
import { computed } from 'vue'
import { readList } from '@/api/collection'
import type { DashboardPilotage, Session } from '@/api/types'
import BarChart from '@/components/BarChart.vue'
import KpiCard from '@/components/KpiCard.vue'
import { useAuthStore } from '@/stores/auth'
import { formatPercent } from '@/utils/format'
import SessionsTable from './SessionsTable.vue'

const props = defineProps<{ data: Record<string, unknown> }>()
const auth = useAuthStore()
const d = computed(() => props.data as unknown as DashboardPilotage)
const chart = computed(() => (d.value.inscriptionsParMois ?? []).map((m) => ({ label: formatMonth(m.mois), value: Number(m.total) || 0 })))
const aVenir = computed(() => readList<Session>(d.value.sessionsAVenir ?? []))

function formatMonth(m: string): string {
  const match = /^(\d{4})-(\d{2})/.exec(m)
  if (!match) return m
  const date = new Date(Number(match[1]), Number(match[2]) - 1, 1)
  return new Intl.DateTimeFormat('fr-FR', { month: 'short', year: '2-digit' }).format(date)
}

const satisfaction = computed(() =>
  d.value.satisfactionMoyenne == null ? '—' : `${Number(d.value.satisfactionMoyenne).toFixed(1).replace('.', ',')} / 5`,
)
</script>

<template>
  <div>
    <h2 class="sr-only">Indicateurs clés</h2>
    <div class="grid grid--kpi">
      <KpiCard label="Taux de réussite" :value="formatPercent(d.tauxReussite)" hint="Certifications obtenues / inscrits évalués" />
      <KpiCard label="Taux de complétion" :value="formatPercent(d.tauxCompletion)" />
      <KpiCard label="Satisfaction moyenne" :value="satisfaction" />
      <KpiCard label="Sessions en cours" :value="d.sessionsEnCours ?? 0" />
    </div>

    <section class="card mt" aria-labelledby="chart-h">
      <h2 id="chart-h" class="sr-only">Évolution des inscriptions</h2>
      <BarChart title="Inscriptions par mois" :data="chart" value-label="Inscriptions" category-label="Mois" />
    </section>

    <div class="head">
      <h2>Sessions à venir</h2>
      <RouterLink to="/gestion/sessions">Gérer les sessions</RouterLink>
      <RouterLink v-if="auth.hasRole('ROLE_ADMIN')" to="/admin/utilisateurs">Gérer les utilisateurs</RouterLink>
    </div>
    <SessionsTable caption="Prochaines sessions programmées" :sessions="aVenir" show-places />
  </div>
</template>

<style scoped>
.mt {
  margin-top: 1.25rem;
}
.head {
  display: flex;
  align-items: baseline;
  gap: 1.25rem;
  flex-wrap: wrap;
}
</style>
