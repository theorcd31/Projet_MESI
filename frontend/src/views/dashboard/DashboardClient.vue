<script setup lang="ts">
import { computed } from 'vue'
import type { DashboardClient } from '@/api/types'
import KpiCard from '@/components/KpiCard.vue'
import { formatPercent } from '@/utils/format'

const props = defineProps<{ data: Record<string, unknown> }>()
const d = computed(() => props.data as unknown as DashboardClient)
</script>

<template>
  <div>
    <h2 class="sr-only">Indicateurs clés de votre entreprise</h2>
    <div class="grid grid--kpi">
      <KpiCard label="Salariés suivis" :value="d.salaries ?? 0" />
      <KpiCard label="Taux de complétion" :value="formatPercent(d.tauxCompletion)" />
      <KpiCard label="Compétences validées" :value="d.competencesValidees ?? 0" />
      <KpiCard label="Inscriptions en cours" :value="d.inscriptionsEnCours ?? 0" />
    </div>
    <section class="card mt" aria-labelledby="client-actions">
      <h2 id="client-actions">Suivi de vos salariés</h2>
      <p>Consultez la progression de chacun de vos salariés et exportez les données au format CSV.</p>
      <RouterLink to="/entreprise/salaries" class="btn">Voir mes salariés</RouterLink>
      <RouterLink to="/catalogue" class="btn btn--secondary ml">Inscrire un salarié depuis le catalogue</RouterLink>
    </section>
  </div>
</template>

<style scoped>
.mt {
  margin-top: 1.25rem;
}
.mt h2 {
  margin-top: 0;
}
.ml {
  margin-left: 0.5rem;
}
</style>
