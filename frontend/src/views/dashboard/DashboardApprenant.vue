<script setup lang="ts">
import { computed } from 'vue'
import { readList } from '@/api/collection'
import type { DashboardApprenant, Session } from '@/api/types'
import KpiCard from '@/components/KpiCard.vue'
import ProgressBar from '@/components/ProgressBar.vue'
import { formatPercent } from '@/utils/format'
import SessionsTable from './SessionsTable.vue'

const props = defineProps<{ data: Record<string, unknown> }>()
const d = computed(() => props.data as unknown as DashboardApprenant)
const prochaines = computed(() => readList<Session>(d.value.prochainesSessions ?? []))
</script>

<template>
  <div>
    <h2 class="sr-only">Indicateurs clés</h2>
    <div class="grid grid--kpi">
      <KpiCard label="Formations suivies" :value="d.formationsSuivies ?? 0" />
      <KpiCard label="Taux de complétion" :value="formatPercent(d.tauxCompletion)" />
      <KpiCard
        label="Compétences acquises"
        :value="`${d.competencesAcquises ?? 0} / ${d.competencesTotal ?? 0}`"
      />
      <KpiCard label="Attestations et certificats" :value="d.attestations ?? 0" />
    </div>

    <div class="grid grid--2 mt">
      <section class="card" aria-labelledby="prog-title">
        <h2 id="prog-title">Progression par compétence</h2>
        <ul v-if="d.progression?.length" class="prog">
          <li v-for="p in d.progression" :key="p.competence">
            <span class="prog__label">{{ p.competence }}</span>
            <ProgressBar :value="p.pourcentage" :label="`Progression : ${p.competence}`" />
          </li>
        </ul>
        <p v-else class="muted">Aucune évaluation pour le moment.</p>
      </section>

      <section class="card" aria-labelledby="rgpd-title">
        <h2 id="rgpd-title">Mes droits sur mes données</h2>
        <p>Consultez, exportez ou rectifiez vos données personnelles et gérez vos consentements.</p>
        <RouterLink to="/mes-donnees" class="btn btn--secondary">Gérer mes données personnelles</RouterLink>
        <h2 class="mt">Accès rapides</h2>
        <ul>
          <li><RouterLink to="/mes-sessions">Mes sessions</RouterLink></li>
          <li><RouterLink to="/mes-attestations">Mes attestations et certificats</RouterLink></li>
          <li><RouterLink to="/catalogue">Catalogue des formations</RouterLink></li>
        </ul>
      </section>
    </div>

    <h2>Mes prochaines sessions</h2>
    <SessionsTable caption="Mes prochaines sessions" :sessions="prochaines" />
  </div>
</template>

<style scoped>
.mt {
  margin-top: 1.25rem;
}
.card h2:first-child {
  margin-top: 0;
}
.prog {
  list-style: none;
  padding: 0;
  margin: 0;
  display: grid;
  gap: 0.75rem;
}
.prog__label {
  display: block;
  font-size: 0.9rem;
  font-weight: 600;
}
</style>
