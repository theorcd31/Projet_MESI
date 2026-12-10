<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, saveBlob } from '@/api/client'
import { readList } from '@/api/collection'
import { ApiError, errorMessage, violationsByField } from '@/api/problem'
import type { Consentement, DemandeRgpd, DemandeType } from '@/api/types'
import StatusBadge from '@/components/StatusBadge.vue'
import { useAuthStore } from '@/stores/auth'
import { useNotifyStore } from '@/stores/notify'
import { formatDate, formatDateTime } from '@/utils/format'

const auth = useAuthStore()
const notify = useNotifyStore()

// ---- Rectification ----
const form = reactive({ nom: '', prenom: '', telephone: '' })
const formErrors = ref<Record<string, string>>({})
const formError = ref('')
const savingProfile = ref(false)

function resetForm() {
  form.nom = auth.user?.nom ?? ''
  form.prenom = auth.user?.prenom ?? ''
  form.telephone = auth.user?.telephone ?? ''
}

async function saveProfile() {
  formErrors.value = {}
  formError.value = ''
  const fe: Record<string, string> = {}
  if (!form.nom.trim()) fe.nom = 'Le nom est obligatoire.'
  if (!form.prenom.trim()) fe.prenom = 'Le prénom est obligatoire.'
  if (form.telephone && !/^[+0-9 .()-]{6,20}$/.test(form.telephone)) fe.telephone = 'Format de téléphone invalide (ex. 06 12 34 56 78).'
  if (Object.keys(fe).length) {
    formErrors.value = fe
    document.getElementById(`pd-${Object.keys(fe)[0]}`)?.focus()
    return
  }
  savingProfile.value = true
  try {
    await api.patch('/me', { nom: form.nom.trim(), prenom: form.prenom.trim(), telephone: form.telephone.trim() || null })
    await auth.fetchMe()
    resetForm()
    notify.success('Vos informations ont été mises à jour.')
  } catch (e) {
    formErrors.value = violationsByField(e)
    formError.value = errorMessage(e)
  } finally {
    savingProfile.value = false
  }
}

// ---- Export ----
const exporting = ref(false)
async function exportData() {
  exporting.value = true
  try {
    const data = await api.get('/me/donnees-personnelles')
    saveBlob(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }), 'formactiv-mes-donnees.json')
    notify.success('Export de vos données téléchargé (fichier JSON).')
  } catch (e) {
    notify.error(`Export impossible : ${errorMessage(e)}`)
  } finally {
    exporting.value = false
  }
}

// ---- Consentements ----
const consents = ref<Consentement[]>([])
const consentsError = ref('')
const FINALITES: Record<string, string> = {
  NEWSLETTER: "Recevoir la lettre d'information FORMACTIV",
  COMMUNICATION_COMMERCIALE: 'Recevoir des offres de formation',
  STATISTIQUES: "Utilisation anonymisée de mes résultats à des fins statistiques",
  PARTAGE_ENTREPRISE: 'Partage de ma progression avec mon employeur',
}
function finaliteLabel(c: Consentement) {
  return c.libelle || FINALITES[c.finalite] || c.finalite
}

async function toggleConsent(c: Consentement, value: boolean) {
  const previous = c.accorde
  c.accorde = value
  try {
    const res = await api.put<Consentement>(`/me/consentements/${encodeURIComponent(c.finalite)}`, { accorde: value })
    if (res && typeof res === 'object' && 'dateAction' in res) Object.assign(c, res)
    else c.dateAction = new Date().toISOString()
    notify.success(`Consentement « ${finaliteLabel(c)} » ${value ? 'accordé' : 'retiré'}.`)
  } catch (e) {
    c.accorde = previous
    notify.error(errorMessage(e))
  }
}

// ---- Demandes RGPD ----
const demandes = ref<DemandeRgpd[]>([])
const demandeType = ref<DemandeType | ''>('')
const demandeError = ref('')
const sendingDemande = ref(false)
const TYPES: Record<DemandeType, string> = {
  ACCES: "Droit d'accès",
  PORTABILITE: 'Droit à la portabilité',
  LIMITATION: 'Limitation du traitement',
  EFFACEMENT: 'Effacement (suppression de mon compte)',
}

async function sendDemande() {
  demandeError.value = ''
  if (!demandeType.value) {
    demandeError.value = 'Sélectionnez le type de demande.'
    document.getElementById('pd-demande')?.focus()
    return
  }
  if (demandeType.value === 'EFFACEMENT' && !window.confirm('Confirmez-vous votre demande de suppression de compte ? Vos données seront anonymisées dans le délai légal.')) return
  sendingDemande.value = true
  try {
    const d = await api.post<DemandeRgpd>('/me/demandes-rgpd', { type: demandeType.value })
    if (d && d.id) demandes.value.unshift(d)
    else await loadDemandes()
    notify.success(`Votre demande « ${TYPES[demandeType.value]} » a été enregistrée. Réponse sous un mois maximum.`)
    demandeType.value = ''
  } catch (e) {
    demandeError.value =
      e instanceof ApiError && e.status === 409 ? e.detail || 'Une demande identique est déjà en cours de traitement.' : errorMessage(e)
  } finally {
    sendingDemande.value = false
  }
}

async function loadDemandes() {
  demandes.value = readList<DemandeRgpd>(await api.get('/me/demandes-rgpd'))
}

onMounted(async () => {
  resetForm()
  try {
    await auth.fetchMe()
    resetForm()
  } catch {
    /* données du store conservées */
  }
  try {
    consents.value = readList<Consentement>(await api.get('/me/consentements'))
  } catch (e) {
    consentsError.value = errorMessage(e)
  }
  try {
    await loadDemandes()
  } catch {
    /* section vide */
  }
})
</script>

<template>
  <div>
    <div class="page-header">
      <div>
        <h1>Mes données personnelles</h1>
        <p>Exercez vos droits (RGPD, articles 15 à 21) directement depuis votre espace.</p>
      </div>
    </div>

    <div class="grid grid--2">
      <section class="card" aria-labelledby="pd-info-h">
        <h2 id="pd-info-h">Mes informations</h2>
        <p class="muted">Adresse e-mail : <strong>{{ auth.user?.email }}</strong></p>
        <p v-if="formError" id="pd-form-err" class="alert alert--error" role="alert">{{ formError }}</p>
        <form novalidate @submit.prevent="saveProfile">
          <div class="field">
            <label for="pd-prenom">Prénom <abbr title="obligatoire">*</abbr></label>
            <input id="pd-prenom" v-model="form.prenom" type="text" autocomplete="given-name" required :aria-invalid="!!formErrors.prenom" :aria-describedby="formErrors.prenom ? 'pd-prenom-err' : undefined" />
            <p v-if="formErrors.prenom" id="pd-prenom-err" class="field-error">{{ formErrors.prenom }}</p>
          </div>
          <div class="field">
            <label for="pd-nom">Nom <abbr title="obligatoire">*</abbr></label>
            <input id="pd-nom" v-model="form.nom" type="text" autocomplete="family-name" required :aria-invalid="!!formErrors.nom" :aria-describedby="formErrors.nom ? 'pd-nom-err' : undefined" />
            <p v-if="formErrors.nom" id="pd-nom-err" class="field-error">{{ formErrors.nom }}</p>
          </div>
          <div class="field">
            <label for="pd-telephone">Téléphone</label>
            <span id="pd-telephone-hint" class="hint">Format : 06 12 34 56 78</span>
            <input
              id="pd-telephone"
              v-model="form.telephone"
              type="tel"
              autocomplete="tel"
              :aria-invalid="!!formErrors.telephone"
              :aria-describedby="formErrors.telephone ? 'pd-telephone-hint pd-telephone-err' : 'pd-telephone-hint'"
            />
            <p v-if="formErrors.telephone" id="pd-telephone-err" class="field-error">{{ formErrors.telephone }}</p>
          </div>
          <button type="submit" class="btn" :disabled="savingProfile">Enregistrer les modifications</button>
        </form>
      </section>

      <section class="card" aria-labelledby="pd-export-h">
        <h2 id="pd-export-h">Exporter mes données</h2>
        <p>Téléchargez l'ensemble des données vous concernant (profil, inscriptions, évaluations, certifications, consentements) au format JSON, réutilisable (droit d'accès et à la portabilité).</p>
        <button type="button" class="btn btn--secondary" :disabled="exporting" @click="exportData">
          {{ exporting ? 'Préparation…' : 'Télécharger mes données (JSON)' }}
        </button>

        <h2 id="pd-consent-h" class="mt">Mes consentements</h2>
        <p v-if="consentsError" class="alert alert--error">{{ consentsError }}</p>
        <fieldset v-if="consents.length">
          <legend class="sr-only">Consentements</legend>
          <div v-for="c in consents" :key="c.finalite" class="checkbox consent">
            <input
              :id="`consent-${c.finalite}`"
              type="checkbox"
              :checked="c.accorde"
              :aria-describedby="`consent-${c.finalite}-d`"
              @change="toggleConsent(c, ($event.target as HTMLInputElement).checked)"
            />
            <div>
              <label :for="`consent-${c.finalite}`">{{ finaliteLabel(c) }}</label>
              <p :id="`consent-${c.finalite}-d`" class="hint muted">
                {{ c.accorde ? 'Accordé' : 'Non accordé' }}<template v-if="c.dateAction"> le {{ formatDateTime(c.dateAction) }}</template><template v-if="c.versionTexte"> — version du texte {{ c.versionTexte }}</template>
              </p>
            </div>
          </div>
        </fieldset>
        <p v-else-if="!consentsError" class="muted">Aucun consentement enregistré.</p>
      </section>
    </div>

    <section class="card mt" aria-labelledby="pd-dem-h">
      <h2 id="pd-dem-h">Mes demandes RGPD</h2>
      <form class="toolbar" novalidate @submit.prevent="sendDemande">
        <div class="field">
          <label for="pd-demande">Type de demande</label>
          <select id="pd-demande" v-model="demandeType" :aria-invalid="!!demandeError" :aria-describedby="demandeError ? 'pd-demande-err' : undefined">
            <option value="">— Choisir —</option>
            <option v-for="(l, k) in TYPES" :key="k" :value="k">{{ l }}</option>
          </select>
        </div>
        <button type="submit" class="btn" :disabled="sendingDemande">Envoyer la demande</button>
      </form>
      <p v-if="demandeError" id="pd-demande-err" class="field-error" role="alert">{{ demandeError }}</p>

      <div class="table-wrap">
        <table>
          <caption>Historique de mes demandes</caption>
          <thead>
            <tr>
              <th scope="col">Type</th>
              <th scope="col">Date de la demande</th>
              <th scope="col">Échéance légale</th>
              <th scope="col">Statut</th>
              <th scope="col">Réponse</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="d in demandes" :key="d.id">
              <th scope="row">{{ TYPES[d.type] ?? d.type }}</th>
              <td>{{ formatDate(d.dateDemande, true) }}</td>
              <td>{{ formatDate(d.dateEcheance, true) }}</td>
              <td><StatusBadge :value="d.statut" kind="rgpd" /></td>
              <td>{{ d.reponse || '—' }}</td>
            </tr>
            <tr v-if="!demandes.length">
              <td colspan="5" class="muted">Aucune demande.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>

<style scoped>
.card h2:first-child {
  margin-top: 0;
}
.mt {
  margin-top: 1.5rem;
}
.consent {
  margin-bottom: 0.75rem;
}
.consent p {
  margin: 0;
}
</style>
