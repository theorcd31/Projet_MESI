<script setup lang="ts">
defineProps<{ label: string; value: string | number; hint?: string }>()
</script>

<template>
  <div class="card kpi">
    <p class="kpi__label">{{ label }}</p>
    <p class="kpi__value">{{ value }}</p>
    <p v-if="hint" class="kpi__hint">{{ hint }}</p>
  </div>
</template>

<style scoped>
.kpi {
  border-top: 4px solid var(--teal);
}
.kpi p {
  margin: 0;
}
.kpi__label {
  color: var(--muted);
  font-weight: 600;
  font-size: 0.9rem;
}
.kpi__value {
  font-size: 2rem;
  font-weight: 700;
  color: var(--navy);
}
.kpi__hint {
  font-size: 0.85rem;
  color: var(--muted);
}
</style>
