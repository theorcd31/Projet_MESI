<script setup lang="ts">
import { computed } from 'vue'
import { percentValue } from '@/utils/format'

const props = defineProps<{ value?: number | null; label: string }>()
const pct = computed(() => Math.round(percentValue(props.value)))
</script>

<template>
  <div class="pb">
    <div
      class="progress"
      role="progressbar"
      :aria-valuenow="pct"
      aria-valuemin="0"
      aria-valuemax="100"
      :aria-label="label"
    >
      <div class="progress__bar" :style="{ width: pct + '%' }"></div>
    </div>
    <span class="pb__txt">{{ pct }} %</span>
  </div>
</template>

<style scoped>
.pb {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}
.pb .progress {
  flex: 1;
  min-width: 60px;
}
.pb__txt {
  font-variant-numeric: tabular-nums;
  font-size: 0.9rem;
  min-width: 3rem;
  text-align: right;
}
</style>
