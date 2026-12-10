<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{ page: number; total: number; perPage: number; label?: string }>()
const emit = defineEmits<{ (e: 'update:page', v: number): void }>()
const pages = computed(() => Math.max(1, Math.ceil(props.total / props.perPage)))
</script>

<template>
  <nav v-if="pages > 1" class="pagination" :aria-label="label ?? 'Pagination'">
    <button
      type="button"
      class="btn btn--secondary btn--small"
      :disabled="page <= 1"
      @click="emit('update:page', page - 1)"
    >
      <span aria-hidden="true">‹</span> Précédent
    </button>
    <span>Page {{ page }} sur {{ pages }}</span>
    <button
      type="button"
      class="btn btn--secondary btn--small"
      :disabled="page >= pages"
      @click="emit('update:page', page + 1)"
    >
      Suivant <span aria-hidden="true">›</span>
    </button>
  </nav>
</template>
