<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '@/api/client'
import { idOf, readList } from '@/api/collection'
import { ApiError } from '@/api/problem'
import type { Formation, Inscription, Salarie, Session } from '@/api/types'
import ProblemAlert from '@/components/ProblemAlert.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import { useAuthStore } from '@/stores/auth'
import { useNotifyStore } from '@/stores/notify'
import {
  formatDate,
  formatPrice,
  formationOf,
  fullName,
  INSCRIPTION_STATUT_LABELS,
  modaliteLabel,
  placesLabel,
} from '@/utils/format'
import { setPageTitle } from '@/utils/page'

const route = useRoute()
const auth = useAuthStore()
const notify = useNotifyStore()

const session = ref<Session | null>(null)
const formation = ref<Formation | null>(null)
const loading = ref(true)
const error = ref<unknown>(null)

const submitting = ref(false)
const inscError = ref('')
const inscSuccess = ref('')
const salaries = ref<Salarie[]>([])
const idApprenant = ref('')
const idApprenantError = ref('')

const canSubscribe = computed(() => auth.hasRole('ROLE_APPRENANT', 'ROLE_CLIENT', 'ROLE_RESPONSABLE'))
const forOther = computed(() => auth.hasRole('ROLE_CLIENT', 'ROLE_RESPONSABLE'))
const isOpen = computed(() => session.value?.statut === 'OUVERTE')

async function load() {
  loading.value = true
  error.value = null
  try {
    const s = await api.get<Session>(`/sessions/${route.params.id}`)
    session.value = s
    let f = formationOf(s)
    // La fiche formation complète (description, prérequis, compétences) peut ne pas être embarquée.
    if (!f || f.description === undefined || f.competences === undefined) {
      const fid = idOf(s.formation)
      if (fid != null) {
        try {
          f = { ...(f ?? {}), ...(await api.get<Formation>(`/formations/${fid}`)) }
        } catch {
          /* on garde les données partielles */
        }
      }
    }
    formation.value = f
    setPageTitle(f?.intitule ? `Session — ${f.intitule}` : 'Fiche session')
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
  if (auth.hasRole('ROLE_CLIENT') && !salaries.value.length) {
    try {
      salaries.value = readList<Salarie>(await api.get('/entreprise/salaries', '?itemsPerPage=200'))
    } catch {
      /* liste facultative */
    }
  }
}

async function subscribe() {
  inscError.value = ''
  inscSuccess.value = ''
  idApprenantError.value = ''
  if (forOther.value && !idApprenant.value) {
    idApprenantError.value = auth.hasRole('ROLE_CLIENT') ? 'Sélectionnez un salarié.' : "Saisissez l'identifiant de l'apprenant."
    document.getElementById('insc-apprenant')?.focus()
    return
  }
  submitting.value = true
  try {
    const body = forOther.value ? { idApprenant: Number(idApprenant.value) } : {}
    const insc = await api.post<Inscription>(`/sessions/${route.params.id}/inscriptions`, body)
    const statut = insc?.statut ? INSCRIPTION_STATUT_LABELS[insc.statut] ?? insc.statut : 'Confirmée'
    inscSuccess.value = `Inscription enregistrée (statut : ${statut}).`
    notify.success(inscSuccess.value)
    await load()
  } catch (e) {
    if (e instanceof ApiError && e.status === 403) {
      inscError.value = e.detail || "Inscription impossible : cette session n'est pas ouverte aux inscriptions ou vous n'avez pas les droits."
    } else if (e instanceof ApiError && e.status === 409) {
      inscError.value = e.detail || 'Inscription impossible : la session est complète ou l’inscription existe déjà.'
    } else if (e instanceof ApiError && e.status === 422) {
      inscError.value = e.violations.map((v) => v.message).join(' ') || e.userMessage
    } else {
      inscError.value = e instanceof ApiError ? e.userMessage : 'Une erreur est survenue.'
    }
  } finally {
    submitting.value = false
  }
}

watch(() => route.params.id, load, { immediate: true })
</script>

<template>
  <div>
    <p>
      <RouterLink :to="formation ? `/formations/${formation.id}` : '/catalogue'">
        <span aria-hidden="true">←</span> {{ formation ? 'Retour à la formation' : 'Retour au catalogue' }}
      </RouterLink>
    </p>
    <div class="page-header">
      <div>
        <p class="eyebrow">{{ formation?.categorie ?? 'Session de formation' }}</p>
        <h1>{{ formation?.intitule ?? 'Fiche session' }}</h1>
      </div>
      <StatusBadge v-if="session" :value="session.statut" />
    </div>

    <ProblemAlert :error="error" />
    <p v-if="loading && !session" class="loading">Chargement…</p>

    <div v-if="session" class="layout">
      <div class="main-col">
        <section class="card" aria-labelledby="s-desc">
          <h2 id="s-desc">Description</h2>
          <p>{{ formation?.description || '—' }}</p>
          <h3>Prérequis</h3>
          <p>{{ formation?.prerequis || 'Aucun prérequis.' }}</p>
          <h3>Compétences visées</h3>
          <ul v-if="formation?.competences?.length" class="chips">
            <li v-for="c in formation.competences" :key="c.id" class="badge badge--teal">{{ c.libelle }}</li>
          </ul>
          <p v-else class="muted">Non renseignées.</p>
        </section>

        <section class="card" aria-labelledby="s-formateur">
          <h2 id="s-formateur">Formateur{{ (session.formateurs?.length ?? 0) > 1 ? 's' : '' }}</h2>
          <ul v-if="session.formateurs?.length" class="trainers">
            <li v-for="p in session.formateurs" :key="p.id">
              <span class="avatar" aria-hidden="true">{{ (p.prenom?.[0] ?? '') + (p.nom?.[0] ?? '') }}</span>
              {{ fullName(p) }}
            </li>
          </ul>
          <p v-else class="muted">Formateur à confirmer.</p>
        </section>
      </div>

      <aside class="card side" aria-labelledby="s-infos">
        <h2 id="s-infos">Informations pratiques</h2>
        <dl class="dl">
          <dt>Début</dt>
          <dd>{{ formatDate(session.dateDebut) }}</dd>
          <dt>Fin</dt>
          <dd>{{ formatDate(session.dateFin) }}</dd>
          <dt>Durée</dt>
          <dd>{{ formation?.dureeHeures ? `${formation.dureeHeures} heures` : '—' }}</dd>
          <dt>Lieu</dt>
          <dd>{{ session.lieu ?? '—' }}</dd>
          <dt>Modalité</dt>
          <dd>{{ modaliteLabel(session.modalite) }}</dd>
          <dt>Places</dt>
          <dd><strong>{{ placesLabel(session.placesRestantes, session.statut) }}</strong><span v-if="session.capacite" class="muted"> sur {{ session.capacite }}</span></dd>
          <dt>Tarif</dt>
          <dd>{{ formatPrice(formation?.prixHt) }}</dd>
        </dl>

        <form v-if="canSubscribe" class="subscribe" novalidate @submit.prevent="subscribe">
          <div v-if="forOther" class="field">
            <template v-if="auth.hasRole('ROLE_CLIENT')">
              <label for="insc-apprenant">Salarié à inscrire</label>
              <select
                id="insc-apprenant"
                v-model="idApprenant"
                :aria-invalid="!!idApprenantError"
                :aria-describedby="idApprenantError ? 'insc-apprenant-err' : undefined"
              >
                <option value="">— Choisir —</option>
                <option v-for="s in salaries" :key="s.id" :value="String(s.id)">{{ fullName(s) }}</option>
              </select>
            </template>
            <template v-else>
              <label for="insc-apprenant">Identifiant de l'apprenant</label>
              <input
                id="insc-apprenant"
                v-model="idApprenant"
                type="number"
                min="1"
                inputmode="numeric"
                :aria-invalid="!!idApprenantError"
                :aria-describedby="idApprenantError ? 'insc-apprenant-err' : undefined"
              />
            </template>
            <p v-if="idApprenantError" id="insc-apprenant-err" class="field-error">{{ idApprenantError }}</p>
          </div>
          <p v-if="!isOpen" id="insc-closed" class="muted">
            Les inscriptions ne sont possibles que pour une session au statut « Ouverte ».
          </p>
          <button
            type="submit"
            class="btn btn--block"
            :disabled="submitting || !isOpen"
            :aria-describedby="!isOpen ? 'insc-closed' : undefined"
          >
            {{ submitting ? 'Inscription en cours…' : "S'inscrire à cette session" }}
          </button>
        </form>
        <div aria-live="polite">
          <p v-if="inscSuccess" class="alert alert--success mt">{{ inscSuccess }}</p>
        </div>
        <p v-if="inscError" class="alert alert--error mt" role="alert">{{ inscError }}</p>
      </aside>
    </div>
  </div>
</template>

<style scoped>
.eyebrow {
  margin: 0;
  font-size: 0.85rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: var(--teal-strong) !important;
}
.layout {
  display: grid;
  grid-template-columns: 1fr 340px;
  gap: 1.25rem;
  align-items: start;
}
.main-col {
  display: grid;
  gap: 1.25rem;
}
.main-col h2,
.side h2 {
  margin-top: 0;
}
.chips {
  list-style: none;
  padding: 0;
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}
.trainers {
  list-style: none;
  padding: 0;
  margin: 0;
}
.trainers li {
  display: flex;
  align-items: center;
  gap: 0.6rem;
}
.avatar {
  display: inline-grid;
  place-items: center;
  width: 2.2rem;
  height: 2.2rem;
  border-radius: 50%;
  background: var(--navy);
  color: #fff;
  font-weight: 700;
  font-size: 0.85rem;
}
.subscribe {
  margin-top: 1.25rem;
}
.mt {
  margin-top: 1rem;
}
@media (max-width: 960px) {
  .layout {
    grid-template-columns: 1fr;
  }
}
</style>
