<script setup lang="ts">
import { ref } from 'vue'

/** Onglets ARIA (tablist) : flèches gauche/droite, Début/Fin. Le contenu du panneau est fourni via le slot. */
const props = defineProps<{
  tabs: { key: string; label: string; count?: number }[]
  modelValue: string
  idPrefix: string
  label: string
}>()
const emit = defineEmits<{ (e: 'update:modelValue', v: string): void }>()
const buttons = ref<HTMLButtonElement[]>([])

function onKey(e: KeyboardEvent, i: number) {
  const n = props.tabs.length
  let next = -1
  if (e.key === 'ArrowRight') next = (i + 1) % n
  else if (e.key === 'ArrowLeft') next = (i - 1 + n) % n
  else if (e.key === 'Home') next = 0
  else if (e.key === 'End') next = n - 1
  if (next >= 0) {
    e.preventDefault()
    emit('update:modelValue', props.tabs[next].key)
    buttons.value[next]?.focus()
  }
}
</script>

<template>
  <div>
    <div class="tabs" role="tablist" :aria-label="label">
      <button
        v-for="(t, i) in tabs"
        :id="`${idPrefix}-tab-${t.key}`"
        :key="t.key"
        ref="buttons"
        type="button"
        role="tab"
        :aria-selected="modelValue === t.key"
        :aria-controls="`${idPrefix}-panel`"
        :tabindex="modelValue === t.key ? 0 : -1"
        @click="emit('update:modelValue', t.key)"
        @keydown="onKey($event, i)"
      >
        {{ t.label }}<span v-if="t.count != null" class="count">{{ t.count }}</span>
      </button>
    </div>
    <div :id="`${idPrefix}-panel`" role="tabpanel" :aria-labelledby="`${idPrefix}-tab-${modelValue}`" tabindex="0">
      <slot />
    </div>
  </div>
</template>
