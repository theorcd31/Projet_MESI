<script setup lang="ts">
import { useNotifyStore } from '@/stores/notify'

const notify = useNotifyStore()

function skip() {
  const main = document.getElementById("contenu")
  if (main) {
    main.setAttribute("tabindex", "-1")
    main.focus()
  }
}
</script>

<template>
  <a class="skip-link" href="#contenu" @click.prevent="skip">Aller au contenu principal</a>
  <RouterView />

  <!-- Zone de notifications : annoncée aux lecteurs d'écran -->
  <div class="toasts" role="status" aria-live="polite" aria-atomic="false">
    <div v-for="t in notify.toasts" :key="t.id" class="toast" :class="`toast--${t.kind}`">
      <span class="toast__icon" aria-hidden="true">{{ t.kind === 'success' ? '✓' : t.kind === 'error' ? '!' : 'i' }}</span>
      <span>
        <span class="sr-only">{{ t.kind === 'success' ? 'Succès :' : t.kind === 'error' ? 'Erreur :' : 'Information :' }}</span>
        {{ t.message }}
      </span>
      <button type="button" class="toast__close" @click="notify.dismiss(t.id)">
        <span aria-hidden="true">×</span><span class="sr-only">Fermer la notification</span>
      </button>
    </div>
  </div>
  <div class="sr-only" aria-live="polite" aria-atomic="true">{{ notify.announcement }}</div>
</template>
