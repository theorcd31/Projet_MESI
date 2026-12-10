<script setup lang="ts">
import { computed, useId } from 'vue'

/**
 * Histogramme SVG léger, doublé d'un tableau de données (alternative textuelle RGAA).
 * Le SVG est décoratif (aria-hidden) : l'information est portée par le tableau.
 */
const props = defineProps<{
  title: string
  data: { label: string; value: number }[]
  valueLabel?: string
  categoryLabel?: string
}>()

const uid = useId()
const W = 600
const H = 200
const max = computed(() => Math.max(1, ...props.data.map((d) => d.value)))
const barW = computed(() => (props.data.length ? W / props.data.length : W))
const bars = computed(() =>
  props.data.map((d, i) => {
    const h = (d.value / max.value) * (H - 18)
    return { ...d, x: i * barW.value, y: H - h, h }
  }),
)
</script>

<template>
  <figure class="chart" :aria-labelledby="`${uid}-t`">
    <figcaption :id="`${uid}-t`" class="chart__title">{{ title }}</figcaption>
    <svg v-if="data.length" :viewBox="`0 0 ${W} ${H + 24}`" aria-hidden="true" focusable="false" class="chart__svg">
      <line x1="0" :y1="H" :x2="W" :y2="H" stroke="#8a9ba5" />
      <g v-for="b in bars" :key="b.label">
        <rect :x="b.x + barW * 0.15" :y="b.y" :width="barW * 0.7" :height="b.h" rx="3" fill="#0F8B8D" />
        <text :x="b.x + barW / 2" :y="b.y - 4" text-anchor="middle" font-size="12" fill="#0B2A3A">{{ b.value }}</text>
        <text :x="b.x + barW / 2" :y="H + 16" text-anchor="middle" font-size="12" fill="#51646f">{{ b.label }}</text>
      </g>
    </svg>
    <details class="chart__data">
      <summary>Afficher les données du graphique sous forme de tableau</summary>
      <table>
        <caption class="sr-only">{{ title }} (données)</caption>
        <thead>
          <tr>
            <th scope="col">{{ categoryLabel ?? 'Période' }}</th>
            <th scope="col" class="num">{{ valueLabel ?? 'Valeur' }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="d in data" :key="d.label">
            <th scope="row">{{ d.label }}</th>
            <td class="num">{{ d.value }}</td>
          </tr>
          <tr v-if="!data.length">
            <td colspan="2" class="muted">Aucune donnée.</td>
          </tr>
        </tbody>
      </table>
    </details>
  </figure>
</template>

<style scoped>
.chart {
  margin: 0;
}
.chart__title {
  font-weight: 700;
  color: var(--navy);
  margin-bottom: 0.5rem;
}
.chart__svg {
  width: 100%;
  height: auto;
  max-height: 260px;
}
.chart__data {
  margin-top: 0.5rem;
}
.chart__data summary {
  cursor: pointer;
  color: var(--teal-strong);
  font-weight: 600;
}
.chart__data th[scope='row'] {
  font-weight: 400;
}
</style>
