<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { api } from '@/api/client'
import { readList } from '@/api/collection'
import { ApiError, errorMessage } from '@/api/problem'
import type { Inscription } from '@/api/types'
import ProblemAlert from '@/components/ProblemAlert.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import TabList from '@/components/TabList.vue'
import { useNotifyStore } from '@/stores/notify'
import { formatPeriod, isPast, modaliteLabel, sessionTitle } from '@/utils/format'

const notify = useNotifyStore()
const inscriptions = ref<Inscription[]>([])
const loading = ref(true)
const error = ref<unknown>(null)
const tab = ref('upcoming')

/** Formulaire de satisfaction ouvert (id d'inscription). */
const surveyFor = ref<number | null>(null)
const survey = reactive({ note: 0, commentaire: '', error: '', sending: false })
const answered = ref(new Set<number>())

async function load() {
  loading.value = true
  error.value = null
  try {
    inscriptions.value = readList<Inscription>(await api.get('/me/inscriptions', '?itemsPerPage=100'))
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

const groups = computed(() => {
  const upcoming: Inscription[] = []
  const past: Inscription[] = []
  const cancelled: Inscription[] = []
  for (const i of inscriptions.value) {
    if (i.statut === 'ANNULEE' || i.session?.statut === 'ANNULEE') cancelled.push(i)
    else if (isPast(i.session?.dateFin) || ['CLOTUREE', 'ARCHIVEE'].includes(i.session?.statut ?? '')) past.push(i)
    else upcoming.push(i)
  }
  const byDate = (a: Inscription, b: Inscription) => (a.session?.dateDebut ?? '').localeCompare(b.session?.dateDebut ?? '')
  return { upcoming: upcoming.sort(byDate), past: past.sort(byDate).reverse(), cancelled }
})

const tabs = computed(() => [
  { key: 'upcoming', label: 'À venir', count: groups.value.upcoming.length },
  { key: 'past', label: 'Passées', count: groups.value.past.length },
  { key: 'cancelled', label: 'Annulées', count: groups.value.cancelled.length },
])

const current = computed(() => groups.value[tab.value as keyof typeof groups.value])

async function withdraw(i: Inscription) {
  if (!window.confirm(`Confirmez-vous votre désistement de la session « ${sessionTitle(i.session)} » ?`)) return
  try {
    await api.delete(`/inscriptions/${i.id}`)
    i.statut = 'ANNULEE'
    notify.success(`Votre désistement de « ${sessionTitle(i.session)} » a bien été pris en compte.`)
  } catch (e) {
    notify.error(errorMessage(e))
  }
}

function hasAnswered(i: Inscription): boolean {
  return answered.value.has(i.id) || !!i.satisfaction
}

function openSurvey(i: Inscription) {
  surveyFor.value = i.id
  survey.note = 0
  survey.commentaire = ''
  survey.error = ''
  setTimeout(() => document.getElementById(`survey-${i.id}`)?.querySelector<HTMLInputElement>('input')?.focus(), 30)
}

async function sendSurvey(i: Inscription) {
  survey.error = ''
  if (survey.note < 1 || survey.note > 5) {
    survey.error = 'Choisissez une note entre 1 et 5.'
    return
  }
  survey.sending = true
  try {
    await api.post(`/inscriptions/${i.id}/satisfaction`, { note: survey.note, commentaire: survey.commentaire.trim() })
    answered.value.add(i.id)
    surveyFor.value = null
    notify.success('Merci ! Votre avis a bien été enregistré.')
  } catch (e) {
    if (e instanceof ApiError && e.status === 409) {
      answered.value.add(i.id)
      surveyFor.value = null
      notify.info('Vous avez déjà répondu au questionnaire de satisfaction pour cette session.')
    } else {
      survey.error = e instanceof ApiError && e.violations.length ? e.violations.map((v) => v.message).join(' ') : errorMessage(e)
    }
  } finally {
    survey.sending = false
  }
}

onMounted(load)
</script>

<template>
  <div>
    <div class="page-header">
      <div>
        <h1>Mes sessions</h1>
        <p>Retrouvez l'ensemble de vos inscriptions.</p>
      </div>
      <RouterLink to="/catalogue" class="btn btn--secondary">Parcourir le catalogue</RouterLink>
    </div>

    <ProblemAlert :error="error" />
    <p v-if="loading" class="loading" role="status">Chargement de vos sessions…</p>

    <TabList v-else v-model="tab" :tabs="tabs" id-prefix="mes-sessions" label="Filtrer mes sessions">
      <ul v-if="current.length" class="list">
        <li v-for="i in current" :key="i.id" class="card item">
          <div class="item__head">
            <h2 class="item__title">
              <RouterLink v-if="i.session" :to="`/sessions/${i.session.id}`">{{ sessionTitle(i.session) }}</RouterLink>
              <template v-else>Inscription n° {{ i.id }}</template>
            </h2>
            <StatusBadge :value="i.statut" kind="inscription" />
          </div>
          <dl class="dl">
            <dt>Dates</dt>
            <dd>{{ formatPeriod(i.session?.dateDebut, i.session?.dateFin) }}</dd>
            <dt>Lieu</dt>
            <dd>{{ i.session?.lieu ?? '—' }}</dd>
            <dt>Modalité</dt>
            <dd>{{ modaliteLabel(i.session?.modalite) }}</dd>
            <template v-if="i.session?.statut">
              <dt>Session</dt>
              <dd><StatusBadge :value="i.session.statut" /></dd>
            </template>
          </dl>

          <div class="item__actions">
            <button v-if="tab === 'upcoming' && i.statut !== 'ANNULEE'" type="button" class="btn btn--danger btn--small" @click="withdraw(i)">
              Se désister<span class="sr-only"> de « {{ sessionTitle(i.session) }} »</span>
            </button>
            <template v-if="tab === 'past'">
              <p v-if="hasAnswered(i)" class="muted"><span aria-hidden="true">✓</span> Questionnaire de satisfaction complété.</p>
              <button
                v-else-if="surveyFor !== i.id"
                type="button"
                class="btn btn--secondary btn--small"
                @click="openSurvey(i)"
              >
                Donner mon avis<span class="sr-only"> sur « {{ sessionTitle(i.session) }} »</span>
              </button>
            </template>
          </div>

          <form v-if="surveyFor === i.id" :id="`survey-${i.id}`" class="survey" novalidate @submit.prevent="sendSurvey(i)">
            <fieldset :aria-describedby="survey.error ? `survey-err-${i.id}` : undefined">
              <legend>Votre satisfaction (1 = pas satisfait, 5 = très satisfait)</legend>
              <div class="stars">
                <label v-for="n in 5" :key="n" class="star">
                  <input v-model.number="survey.note" type="radio" :name="`note-${i.id}`" :value="n" />
                  <span>{{ n }}<span class="sr-only"> sur 5</span></span>
                </label>
              </div>
            </fieldset>
            <div class="field">
              <label :for="`comment-${i.id}`">Commentaire (facultatif)</label>
              <textarea :id="`comment-${i.id}`" v-model="survey.commentaire" maxlength="1000"></textarea>
            </div>
            <p v-if="survey.error" :id="`survey-err-${i.id}`" class="field-error" role="alert">{{ survey.error }}</p>
            <div class="row">
              <button type="submit" class="btn btn--small" :disabled="survey.sending">Envoyer mon avis</button>
              <button type="button" class="btn btn--secondary btn--small" @click="surveyFor = null">Annuler</button>
            </div>
          </form>
        </li>
      </ul>
      <p v-else class="empty">Aucune session dans cette catégorie.</p>
    </TabList>
  </div>
</template>

<style scoped>
.list {
  list-style: none;
  padding: 0;
  margin: 0;
  display: grid;
  gap: 1rem;
}
.item__head {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  align-items: flex-start;
  margin-bottom: 0.5rem;
}
.item__title {
  margin: 0;
  font-size: 1.1rem;
}
.item__actions {
  margin-top: 0.75rem;
  display: flex;
  gap: 0.5rem;
}
.item__actions p {
  margin: 0;
}
.survey {
  margin-top: 1rem;
  border-top: 1px solid var(--border);
  padding-top: 1rem;
}
.stars {
  display: flex;
  gap: 0.5rem;
  flex-wrap: wrap;
}
.star {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0.3rem 0.7rem;
  border: 1px solid var(--border);
  border-radius: 6px;
  cursor: pointer;
}
.star:has(input:checked) {
  border-color: var(--teal-strong);
  background: var(--teal-soft);
  font-weight: 700;
}
.row {
  display: flex;
  gap: 0.5rem;
}
</style>
