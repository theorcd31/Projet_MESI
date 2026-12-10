<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue'
import { api } from '@/api/client'
import { buildQuery, readCollection } from '@/api/collection'
import type { Formation } from '@/api/types'
import PaginationNav from '@/components/PaginationNav.vue'
import ProblemAlert from '@/components/ProblemAlert.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { formatPeriod, MODALITE_LABELS, modaliteLabel, placesLabel } from '@/utils/format'

const PER_PAGE = 9
const filters = reactive({ q: '', categorie: '', modalite: '' })
const page = ref(1)
const items = ref<Formation[]>([])
const total = ref(0)
const loading = ref(false)
const error = ref<unknown>(null)
const categories = ref<string[]>([])
const status = ref('')

async function load() {
  loading.value = true
  error.value = null
  try {
    const data = await api.get(
      '/formations',
      buildQuery({ page: page.value, itemsPerPage: PER_PAGE, q: filters.q.trim(), categorie: filters.categorie, modalite: filters.modalite }),
    )
    const res = readCollection<Formation>(data)
    items.value = res.items
    total.value = res.total
    const set = new Set(categories.value)
    res.items.forEach((f) => f.categorie && set.add(f.categorie))
    categories.value = [...set].sort()
    status.value = `${res.total} formation${res.total > 1 ? 's' : ''} trouvée${res.total > 1 ? 's' : ''}.`
  } catch (e) {
    error.value = e
    items.value = []
  } finally {
    loading.value = false
  }
}

function search() {
  page.value = 1
  load()
}

function reset() {
  filters.q = ''
  filters.categorie = ''
  filters.modalite = ''
  search()
}

watch(page, load)
watch(() => [filters.categorie, filters.modalite], search)
onMounted(load)
</script>

<template>
  <div>
    <div class="page-header">
      <div>
        <h1>Catalogue des formations</h1>
        <p>Recherchez une formation et consultez ses prochaines sessions.</p>
      </div>
    </div>

    <form class="toolbar card" role="search" aria-label="Rechercher une formation" @submit.prevent="search">
      <div class="field grow">
        <label for="cat-q">Rechercher</label>
        <input id="cat-q" v-model="filters.q" type="search" placeholder="Intitulé, mot-clé…" />
      </div>
      <div class="field">
        <label for="cat-categorie">Catégorie</label>
        <select id="cat-categorie" v-model="filters.categorie">
          <option value="">Toutes les catégories</option>
          <option v-for="c in categories" :key="c" :value="c">{{ c }}</option>
        </select>
      </div>
      <div class="field">
        <label for="cat-modalite">Modalité</label>
        <select id="cat-modalite" v-model="filters.modalite">
          <option value="">Toutes les modalités</option>
          <option v-for="(l, k) in MODALITE_LABELS" :key="k" :value="k">{{ l }}</option>
        </select>
      </div>
      <button type="submit" class="btn">Rechercher</button>
      <button type="button" class="btn btn--secondary" @click="reset">Réinitialiser</button>
    </form>

    <p class="sr-only" role="status">{{ loading ? 'Chargement…' : status }}</p>
    <ProblemAlert :error="error" />
    <p v-if="loading" class="loading" aria-hidden="true">Chargement du catalogue…</p>

    <p v-if="!loading && !error" class="muted" aria-hidden="true">{{ status }}</p>
    <ul v-if="items.length" class="grid grid--cards list-reset">
      <li v-for="f in items" :key="f.id" class="card formation">
        <p class="formation__cat">{{ f.categorie ?? 'Formation' }}</p>
        <h2 class="formation__title">
          <RouterLink :to="`/formations/${f.id}`">{{ f.intitule }}</RouterLink>
        </h2>
        <p class="formation__desc">{{ f.description }}</p>
        <dl class="dl small">
          <dt>Durée</dt>
          <dd>{{ f.dureeHeures ? `${f.dureeHeures} h` : '—' }}</dd>
          <dt>Modalité</dt>
          <dd>{{ modaliteLabel(f.modalite ?? f.prochaineSession?.modalite) }}</dd>
          <template v-if="f.prochaineSession">
            <dt>Prochaine session</dt>
            <dd>{{ formatPeriod(f.prochaineSession.dateDebut, f.prochaineSession.dateFin) }}</dd>
            <dt>Lieu</dt>
            <dd>{{ f.prochaineSession.lieu ?? '—' }}</dd>
            <dt>Places</dt>
            <dd>
              <strong>{{ placesLabel(f.prochaineSession.placesRestantes, f.prochaineSession.statut) }}</strong>
            </dd>
          </template>
          <template v-else>
            <dt>Session</dt>
            <dd>Aucune session programmée</dd>
          </template>
        </dl>
        <div class="formation__actions">
          <StatusBadge v-if="f.prochaineSession?.statut" :value="f.prochaineSession.statut" />
          <RouterLink v-if="f.prochaineSession" :to="`/sessions/${f.prochaineSession.id}`" class="btn btn--small">
            Voir la session<span class="sr-only"> « {{ f.intitule }} »</span>
          </RouterLink>
          <RouterLink v-else :to="`/formations/${f.id}`" class="btn btn--secondary btn--small">
            Voir la formation<span class="sr-only"> « {{ f.intitule }} »</span>
          </RouterLink>
        </div>
      </li>
    </ul>
    <p v-else-if="!loading && !error" class="empty">Aucune formation ne correspond à votre recherche.</p>

    <PaginationNav v-model:page="page" :total="total" :per-page="PER_PAGE" label="Pagination du catalogue" />
  </div>
</template>

<style scoped>
.grow {
  flex: 1 1 240px;
}
.list-reset {
  list-style: none;
  padding: 0;
  margin: 0;
}
.formation {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  border-top: 4px solid var(--teal);
}
.formation__cat {
  margin: 0;
  font-size: 0.8rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: var(--teal-strong);
}
.formation__title {
  margin: 0;
  font-size: 1.1rem;
}
.formation__title a {
  color: var(--navy);
  text-decoration: none;
}
.formation__title a:hover {
  text-decoration: underline;
}
.formation__desc {
  margin: 0;
  color: var(--muted);
  display: -webkit-box;
  -webkit-line-clamp: 3;
  line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.small {
  font-size: 0.9rem;
}
.formation__actions {
  margin-top: auto;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
  padding-top: 0.5rem;
}
</style>
