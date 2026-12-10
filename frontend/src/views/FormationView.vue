<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '@/api/client'
import { readList } from '@/api/collection'
import type { Formation, SessionResume } from '@/api/types'
import ProblemAlert from '@/components/ProblemAlert.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { formatPeriod, formatPrice, modaliteLabel, placesLabel } from '@/utils/format'
import { setPageTitle } from '@/utils/page'

const route = useRoute()
const formation = ref<Formation | null>(null)
const sessions = ref<SessionResume[]>([])
const loading = ref(true)
const error = ref<unknown>(null)

async function load() {
  loading.value = true
  error.value = null
  try {
    const f = await api.get<Formation>(`/formations/${route.params.id}`)
    formation.value = f
    sessions.value = readList<SessionResume>(f.sessions ?? [])
    setPageTitle(f.intitule)
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

watch(() => route.params.id, load, { immediate: true })
</script>

<template>
  <div>
    <p><RouterLink to="/catalogue"><span aria-hidden="true">←</span> Retour au catalogue</RouterLink></p>
    <h1>{{ formation?.intitule ?? 'Fiche formation' }}</h1>
    <ProblemAlert :error="error" />
    <p v-if="loading" class="loading">Chargement…</p>

    <template v-if="formation">
      <div class="grid grid--2 mt">
        <section class="card" aria-labelledby="f-desc">
          <h2 id="f-desc">Description</h2>
          <p>{{ formation.description || '—' }}</p>
          <h3>Prérequis</h3>
          <p>{{ formation.prerequis || 'Aucun prérequis.' }}</p>
        </section>
        <section class="card" aria-labelledby="f-info">
          <h2 id="f-info">Informations</h2>
          <dl class="dl">
            <dt>Catégorie</dt>
            <dd>{{ formation.categorie ?? '—' }}</dd>
            <dt>Durée</dt>
            <dd>{{ formation.dureeHeures ? `${formation.dureeHeures} heures` : '—' }}</dd>
            <dt>Modalité</dt>
            <dd>{{ modaliteLabel(formation.modalite) }}</dd>
            <dt>Tarif</dt>
            <dd>{{ formatPrice(formation.prixHt) }}</dd>
          </dl>
          <h3 class="mt">Compétences visées</h3>
          <ul v-if="formation.competences?.length">
            <li v-for="c in formation.competences" :key="c.id">{{ c.libelle }}<span v-if="c.code" class="muted"> ({{ c.code }})</span></li>
          </ul>
          <p v-else class="muted">Non renseignées.</p>
        </section>
      </div>

      <h2>Sessions ouvertes à l'inscription</h2>
      <div class="table-wrap">
        <table>
          <caption>Sessions programmées pour « {{ formation.intitule }} »</caption>
          <thead>
            <tr>
              <th scope="col">Dates</th>
              <th scope="col">Lieu</th>
              <th scope="col">Modalité</th>
              <th scope="col">Places</th>
              <th scope="col">Statut</th>
              <th scope="col"><span class="sr-only">Action</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="s in sessions" :key="s.id">
              <td>{{ formatPeriod(s.dateDebut, s.dateFin) }}</td>
              <td>{{ s.lieu ?? '—' }}</td>
              <td>{{ modaliteLabel(s.modalite) }}</td>
              <td>{{ placesLabel(s.placesRestantes, s.statut) }}</td>
              <td><StatusBadge :value="s.statut" /></td>
              <td>
                <RouterLink :to="`/sessions/${s.id}`">Voir la session<span class="sr-only"> du {{ formatPeriod(s.dateDebut, s.dateFin) }}</span></RouterLink>
              </td>
            </tr>
            <tr v-if="!sessions.length">
              <td colspan="6" class="muted">Aucune session ouverte pour le moment.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
  </div>
</template>

<style scoped>
.mt {
  margin-top: 1rem;
}
</style>
