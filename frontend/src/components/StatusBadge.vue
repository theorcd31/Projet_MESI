<script setup lang="ts">
import { computed } from 'vue'
import { INSCRIPTION_STATUT_LABELS, NIVEAU_LABELS, SESSION_STATUT_LABELS } from '@/utils/format'

/** Badge de statut : libellé textuel + pictogramme (l'information ne repose jamais sur la couleur seule). */
const props = defineProps<{
  value?: string | null
  kind?: 'session' | 'inscription' | 'certification' | 'niveau' | 'rgpd' | 'generic'
}>()

const MAP: Record<string, { tone: string; icon: string }> = {
  OUVERTE: { tone: 'success', icon: '●' },
  CONFIRMEE: { tone: 'success', icon: '✓' },
  VALIDE: { tone: 'success', icon: '✓' },
  ACQUIS: { tone: 'success', icon: '✓' },
  TRAITEE: { tone: 'success', icon: '✓' },
  COMPLETE: { tone: 'warning', icon: '■' },
  EN_ATTENTE_VALIDATION: { tone: 'warning', icon: '…' },
  EN_COURS: { tone: 'info', icon: '▶' },
  OUVERTE_RGPD: { tone: 'info', icon: '…' },
  BROUILLON: { tone: 'neutral', icon: '✎' },
  CLOTUREE: { tone: 'neutral', icon: '■' },
  ARCHIVEE: { tone: 'neutral', icon: '▣' },
  ANNULEE: { tone: 'danger', icon: '✕' },
  INVALIDEE: { tone: 'danger', icon: '✕' },
  NON_ACQUIS: { tone: 'danger', icon: '✕' },
  REFUSEE_PARTIELLEMENT: { tone: 'warning', icon: '!' },
}

const RGPD_LABELS: Record<string, string> = {
  OUVERTE: 'Ouverte',
  TRAITEE: 'Traitée',
  REFUSEE_PARTIELLEMENT: 'Refusée partiellement',
}

const label = computed(() => {
  const v = props.value ?? ''
  switch (props.kind) {
    case 'inscription':
      return INSCRIPTION_STATUT_LABELS[v] ?? v
    case 'niveau':
      return NIVEAU_LABELS[v] ?? v
    case 'certification':
      return v === 'VALIDE' ? 'Valide' : v === 'INVALIDEE' ? 'Invalidée' : v
    case 'rgpd':
      return RGPD_LABELS[v] ?? v
    default:
      return SESSION_STATUT_LABELS[v] ?? INSCRIPTION_STATUT_LABELS[v] ?? v
  }
})

const style = computed(() => {
  const key = props.kind === 'rgpd' && props.value === 'OUVERTE' ? 'OUVERTE_RGPD' : (props.value ?? '')
  return MAP[key] ?? { tone: 'neutral', icon: '•' }
})
</script>

<template>
  <span v-if="value" class="badge" :class="`badge--${style.tone}`">
    <span aria-hidden="true">{{ style.icon }}</span>{{ label }}
  </span>
  <span v-else class="muted">—</span>
</template>
