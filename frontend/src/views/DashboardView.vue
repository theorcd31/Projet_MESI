<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, ref } from 'vue'
import { api } from '@/api/client'
import ProblemAlert from '@/components/ProblemAlert.vue'
import { useAuthStore } from '@/stores/auth'
import { roleLabel } from '@/utils/format'

// Un composant par rôle, chargé à la demande.
const Apprenant = defineAsyncComponent(() => import('./dashboard/DashboardApprenant.vue'))
const Pilotage = defineAsyncComponent(() => import('./dashboard/DashboardPilotage.vue'))
const Formateur = defineAsyncComponent(() => import('./dashboard/DashboardFormateur.vue'))
const Client = defineAsyncComponent(() => import('./dashboard/DashboardClient.vue'))

const auth = useAuthStore()
const data = ref<Record<string, unknown> | null>(null)
const loading = ref(true)
const error = ref<unknown>(null)

const view = computed(() => {
  switch (auth.role) {
    case 'ROLE_APPRENANT':
      return Apprenant
    case 'ROLE_FORMATEUR':
      return Formateur
    case 'ROLE_CLIENT':
      return Client
    default:
      return Pilotage
  }
})

onMounted(async () => {
  try {
    data.value = await api.get<Record<string, unknown>>('/dashboard')
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div>
    <div class="page-header">
      <div>
        <h1>Tableau de bord</h1>
        <p>Bonjour {{ auth.user?.prenom }} — espace {{ roleLabel(auth.role).toLowerCase() }}.</p>
      </div>
    </div>
    <ProblemAlert :error="error" />
    <p v-if="loading" class="loading" role="status">Chargement des indicateurs…</p>
    <component :is="view" v-else-if="data" :data="data" />
  </div>
</template>
