<script setup lang="ts">
import { computed } from 'vue'
import { ApiError, errorMessage } from '@/api/problem'

/** Affiche une erreur problem+json : detail/title + liste des violations (422). */
const props = defineProps<{ error: unknown; id?: string; labels?: Record<string, string> }>()

const message = computed(() => (props.error ? errorMessage(props.error) : ''))
const violations = computed(() => (props.error instanceof ApiError ? props.error.violations : []))
</script>

<template>
  <div v-if="error" :id="id" class="alert alert--error" role="alert">
    <strong>{{ message }}</strong>
    <ul v-if="violations.length">
      <li v-for="(v, i) in violations" :key="i">
        <template v-if="v.propertyPath">{{ labels?.[v.propertyPath] ?? v.propertyPath }} : </template>{{ v.message }}
      </li>
    </ul>
  </div>
</template>
