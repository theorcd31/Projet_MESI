<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { onBeforeRouteLeave, useRoute } from 'vue-router'
import { api } from '@/api/client'
import { ApiError, errorMessage } from '@/api/problem'
import type { Competence, GrilleEvaluation, Session } from '@/api/types'
import ProblemAlert from '@/components/ProblemAlert.vue'
import { useNotifyStore } from '@/stores/notify'
import { formatDateTime, formatPeriod, fullName, isPast, NIVEAU_LABELS, sessionTitle } from '@/utils/format'
import { buildRows, cellKey, mapViolations, toPayload, validateRows, type Row } from '@/utils/grid'
import { setPageTitle } from '@/utils/page'

const AUTOSAVE_MS = 60_000
const FIELDS = ['note', 'niveauAcquis', 'commentaire'] as const

const route = useRoute()
const notify = useNotifyStore()
const sessionId = computed(() => String(route.params.id))

const session = ref<Session | null>(null)
const competences = ref<Competence[]>([])
const rows = ref<Row[]>([])
const loading = ref(true)
const loadError = ref<unknown>(null)
const locked = ref(false)
/** Grille déjà validée mais encore corrigeable (30 jours, brouillon refusé par l'API). */
const correction = ref(false)
const correctionUntil = ref<string | null>(null)
const dirty = ref(false)
const saving = ref(false)
const lastSaved = ref<Date | null>(null)
const saveStatus = ref('')
const errors = ref<Record<string, string>>({})
const globalErrors = ref<string[]>([])
const summaryRef = ref<HTMLElement | null>(null)
let timer: ReturnType<typeof setInterval> | undefined

const errorList = computed(() => {
  const out: { key: string; label: string; message: string }[] = []
  for (const [key, message] of Object.entries(errors.value)) {
    const [ins, comp, champ] = key.split(':')
    const row = rows.value.find((r) => String(r.inscriptionId) === ins)
    const c = competences.value.find((x) => String(x.id) === comp)
    const who = row ? fullName(row.apprenant) : `Inscription ${ins}`
    const what = c ? `${c.libelle} — ${champ === 'niveauAcquis' ? 'niveau' : champ}` : comp === 'absent' ? 'présence' : 'ligne'
    out.push({ key, label: `${who}, ${what}`, message })
  }
  return out
})

async function load() {
  loading.value = true
  loadError.value = null
  try {
    const g = await api.get<GrilleEvaluation>(`/sessions/${sessionId.value}/grille-evaluation`)
    session.value = g.session
    competences.value = g.competences ?? []
    rows.value = buildRows(g)
    const validee = !!g.validee
    correctionUntil.value = g.modifiableJusqua ?? null
    correction.value = validee && !!g.modifiableJusqua && !isPast(g.modifiableJusqua)
    locked.value = validee && !correction.value
    dirty.value = false
    setPageTitle(`Évaluations — ${sessionTitle(g.session)}`)
  } catch (e) {
    loadError.value = e
  } finally {
    loading.value = false
  }
}

function touch(r: Row, compId: number | 'absent', champ = '') {
  dirty.value = true
  const k = compId === 'absent' ? cellKey(r.inscriptionId, 'absent') : cellKey(r.inscriptionId, compId, champ)
  if (errors.value[k]) {
    const next = { ...errors.value }
    delete next[k]
    errors.value = next
  }
}

async function save(brouillon: boolean, auto = false): Promise<boolean> {
  if (locked.value || saving.value) return false
  if (correction.value && brouillon) {
    if (!auto) notify.info('Grille déjà validée : utilisez « Enregistrer la correction ».')
    return false
  }
  const clientErrors = validateRows(rows.value, competences.value, !brouillon)
  if (Object.keys(clientErrors).length) {
    if (auto) return false // pas d'enregistrement auto avec des notes hors bornes
    errors.value = clientErrors
    globalErrors.value = []
    await focusSummary()
    return false
  }
  saving.value = true
  if (!auto) {
    errors.value = {}
    globalErrors.value = []
  }
  try {
    await api.put(`/sessions/${sessionId.value}/evaluations`, toPayload(rows.value, competences.value, brouillon))
    dirty.value = false
    lastSaved.value = new Date()
    const t = lastSaved.value.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
    if (brouillon) {
      saveStatus.value = `${auto ? 'Brouillon enregistré automatiquement' : 'Brouillon enregistré'} à ${t}.`
    } else {
      const wasCorrection = correction.value
      await load()
      saveStatus.value = `Évaluations ${wasCorrection ? 'corrigées' : 'validées'} à ${t}.`
      notify.success(
        wasCorrection
          ? 'Correction enregistrée.'
          : 'Évaluations validées. Les attestations et certificats éligibles sont en cours de génération.',
      )
    }
    return true
  } catch (e) {
    if (e instanceof ApiError && e.status === 422) {
      const mapped = mapViolations(e.violations, rows.value, competences.value)
      errors.value = mapped.cells
      globalErrors.value = mapped.global.length ? mapped.global : Object.keys(mapped.cells).length ? [] : [e.userMessage]
      if (!auto) await focusSummary()
      else saveStatus.value = "Échec de l'enregistrement automatique : certaines données sont invalides."
    } else if (e instanceof ApiError && e.status === 403) {
      globalErrors.value = [
        e.detail ||
          "Saisie refusée : la session n'est pas terminée, vous n'y êtes pas affecté(e) ou les évaluations sont déjà validées.",
      ]
      if (!auto) await focusSummary()
    } else {
      const msg = errorMessage(e)
      saveStatus.value = `Échec de l'enregistrement : ${msg}`
      if (!auto) notify.error(msg)
    }
    return false
  } finally {
    saving.value = false
  }
}

async function focusSummary() {
  await nextTick()
  summaryRef.value?.focus()
}

async function validateAll() {
  const msg = correction.value
    ? 'Enregistrer la correction des évaluations validées ?'
    : 'Valider les évaluations ? Les attestations seront générées (correction possible pendant 30 jours).'
  if (!window.confirm(msg)) return
  await save(false)
}

function focusCell(key: string) {
  const [ins, comp, champ] = key.split(':')
  const id = comp === 'absent' || comp === 'row' ? `abs-${ins}` : `cell-${ins}-${comp}-${champ ?? 'note'}`
  document.getElementById(id)?.focus()
}

/** Navigation clavier type tableur : Ctrl + flèches (cellule par cellule), Entrée = ligne suivante. */
function onGridKey(e: KeyboardEvent) {
  const t = e.target as HTMLElement
  const r = Number(t.dataset.r)
  const c = Number(t.dataset.c)
  const f = t.dataset.f
  if (Number.isNaN(r) || !f) return
  let nr = r
  let nc = c
  if (e.key === 'Enter' && t.tagName === 'INPUT') nr = r + 1
  else if (e.ctrlKey && e.key === 'ArrowDown') nr = r + 1
  else if (e.ctrlKey && e.key === 'ArrowUp') nr = r - 1
  else if (e.ctrlKey && e.key === 'ArrowRight') nc = c + 1
  else if (e.ctrlKey && e.key === 'ArrowLeft') nc = c - 1
  else return
  e.preventDefault()
  const next = document.querySelector<HTMLElement>(`[data-r="${nr}"][data-c="${nc}"][data-f="${f}"]`)
  next?.focus()
  if (next instanceof HTMLInputElement) next.select()
}

onMounted(async () => {
  await load()
  timer = setInterval(() => {
    if (dirty.value && !locked.value && !correction.value) save(true, true)
  }, AUTOSAVE_MS)
})

onBeforeUnmount(() => clearInterval(timer))

onBeforeRouteLeave(async () => {
  if (dirty.value && !locked.value && !correction.value) await save(true, true)
  return true
})
</script>

<template>
  <div>
    <p><RouterLink to="/formateur/sessions"><span aria-hidden="true">←</span> Mes sessions animées</RouterLink></p>
    <div class="page-header">
      <div>
        <h1>Saisie des évaluations</h1>
        <p v-if="session">
          {{ sessionTitle(session) }} — {{ formatPeriod(session.dateDebut, session.dateFin) }}
        </p>
      </div>
      <div v-if="rows.length" class="actions">
        <button v-if="!correction" type="button" class="btn btn--secondary" :disabled="locked || saving" @click="save(true)">
          Enregistrer le brouillon
        </button>
        <button type="button" class="btn" :disabled="locked || saving" @click="validateAll">
          {{ correction ? 'Enregistrer la correction' : 'Valider les évaluations' }}
        </button>
      </div>
    </div>

    <ProblemAlert :error="loadError" />
    <p v-if="loading" class="loading" role="status">Chargement de la grille…</p>

    <template v-if="!loading && !loadError">
      <p class="save-status" role="status" aria-live="polite">
        <template v-if="locked">
          <span aria-hidden="true">🔒</span> Évaluations validées : la grille est en lecture seule.
        </template>
        <template v-else-if="correction">
          <span aria-hidden="true">✓</span> Évaluations validées. Correction possible jusqu'au
          {{ formatDateTime(correctionUntil) }} (enregistrement direct, sans brouillon). {{ saveStatus }}
        </template>
        <template v-else>
          {{ saveStatus || 'Brouillon enregistré automatiquement toutes les 60 secondes en cas de modification.' }}
          <span v-if="dirty" class="badge badge--warning"><span aria-hidden="true">✎</span> Modifications non enregistrées</span>
        </template>
      </p>

      <div
        v-if="errorList.length || globalErrors.length"
        ref="summaryRef"
        class="alert alert--error"
        role="alert"
        tabindex="-1"
      >
        <strong>La grille contient {{ errorList.length + globalErrors.length }} erreur(s) :</strong>
        <ul>
          <li v-for="g in globalErrors" :key="g">{{ g }}</li>
          <li v-for="e in errorList" :key="e.key">
            <a href="#" @click.prevent="focusCell(e.key)">{{ e.label }}</a> : {{ e.message }}
          </li>
        </ul>
      </div>

      <details class="help">
        <summary>Aide à la saisie au clavier</summary>
        <ul>
          <li><kbd>Tab</kbd> / <kbd>Maj</kbd>+<kbd>Tab</kbd> : champ suivant / précédent.</li>
          <li><kbd>Ctrl</kbd>+<kbd>flèches</kbd> : se déplacer d'une cellule à l'autre (même champ).</li>
          <li><kbd>Entrée</kbd> dans une note ou un commentaire : apprenant suivant.</li>
          <li>Notes de 0 à 20 (décimales acceptées). Cocher « Absent » exclut l'apprenant de l'évaluation.</li>
        </ul>
      </details>

      <div class="table-wrap">
        <table class="grid-table" @keydown="onGridKey">
          <caption>
            Grille d'évaluation : {{ rows.length }} apprenant(s) × {{ competences.length }} compétence(s)
          </caption>
          <thead>
            <tr>
              <th scope="col">Apprenant</th>
              <th scope="col">Absent</th>
              <th v-for="c in competences" :key="c.id" scope="col" class="comp-h">
                {{ c.libelle }}<span v-if="c.code" class="muted"> ({{ c.code }})</span>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(r, ri) in rows" :key="r.inscriptionId" :class="{ absent: r.absent }">
              <th scope="row">
                {{ fullName(r.apprenant) }}
                <p v-if="errors[cellKey(r.inscriptionId, 'row')]" class="field-error">{{ errors[cellKey(r.inscriptionId, 'row')] }}</p>
              </th>
              <td>
                <input
                  :id="`abs-${r.inscriptionId}`"
                  v-model="r.absent"
                  type="checkbox"
                  :disabled="locked"
                  :data-r="ri"
                  data-c="-1"
                  data-f="absent"
                  :aria-label="`Absent : ${fullName(r.apprenant)}`"
                  :aria-invalid="!!errors[cellKey(r.inscriptionId, 'absent')] || undefined"
                  :aria-describedby="errors[cellKey(r.inscriptionId, 'absent')] ? `err-abs-${r.inscriptionId}` : undefined"
                  @change="touch(r, 'absent')"
                />
                <p v-if="errors[cellKey(r.inscriptionId, 'absent')]" :id="`err-abs-${r.inscriptionId}`" class="field-error">
                  {{ errors[cellKey(r.inscriptionId, 'absent')] }}
                </p>
              </td>
              <td v-for="(c, ci) in competences" :key="c.id" class="cell">
                <template v-if="r.absent">
                  <span class="muted">Absent</span>
                </template>
                <template v-else>
                  <div v-for="f in FIELDS" :key="f" class="cell__f">
                    <label :for="`cell-${r.inscriptionId}-${c.id}-${f}`" class="sr-only">
                      {{ f === 'note' ? 'Note sur 20' : f === 'niveauAcquis' ? 'Niveau' : 'Commentaire' }} —
                      {{ fullName(r.apprenant) }} — {{ c.libelle }}
                    </label>
                    <input
                      v-if="f === 'note'"
                      :id="`cell-${r.inscriptionId}-${c.id}-note`"
                      v-model="r.cells[c.id].note"
                      type="text"
                      inputmode="decimal"
                      class="note"
                      placeholder="/20"
                      autocomplete="off"
                      :readonly="locked"
                      :data-r="ri"
                      :data-c="ci"
                      data-f="note"
                      :aria-invalid="!!errors[cellKey(r.inscriptionId, c.id, 'note')] || undefined"
                      :aria-describedby="errors[cellKey(r.inscriptionId, c.id, 'note')] ? `err-${r.inscriptionId}-${c.id}-note` : undefined"
                      @input="touch(r, c.id, 'note')"
                    />
                    <select
                      v-else-if="f === 'niveauAcquis'"
                      :id="`cell-${r.inscriptionId}-${c.id}-niveauAcquis`"
                      v-model="r.cells[c.id].niveauAcquis"
                      :disabled="locked"
                      :data-r="ri"
                      :data-c="ci"
                      data-f="niveauAcquis"
                      :aria-invalid="!!errors[cellKey(r.inscriptionId, c.id, 'niveauAcquis')] || undefined"
                      :aria-describedby="errors[cellKey(r.inscriptionId, c.id, 'niveauAcquis')] ? `err-${r.inscriptionId}-${c.id}-niveauAcquis` : undefined"
                      @change="touch(r, c.id, 'niveauAcquis')"
                    >
                      <option value="">Niveau…</option>
                      <option v-for="(l, k) in NIVEAU_LABELS" :key="k" :value="k">{{ l }}</option>
                    </select>
                    <input
                      v-else
                      :id="`cell-${r.inscriptionId}-${c.id}-commentaire`"
                      v-model="r.cells[c.id].commentaire"
                      type="text"
                      placeholder="Commentaire"
                      maxlength="500"
                      :readonly="locked"
                      :data-r="ri"
                      :data-c="ci"
                      data-f="commentaire"
                      :aria-invalid="!!errors[cellKey(r.inscriptionId, c.id, 'commentaire')] || undefined"
                      :aria-describedby="errors[cellKey(r.inscriptionId, c.id, 'commentaire')] ? `err-${r.inscriptionId}-${c.id}-commentaire` : undefined"
                      @input="touch(r, c.id, 'commentaire')"
                    />
                    <p
                      v-if="errors[cellKey(r.inscriptionId, c.id, f)]"
                      :id="`err-${r.inscriptionId}-${c.id}-${f}`"
                      class="field-error"
                    >
                      {{ errors[cellKey(r.inscriptionId, c.id, f)] }}
                    </p>
                  </div>
                </template>
              </td>
            </tr>
            <tr v-if="!rows.length">
              <td :colspan="2 + competences.length" class="muted">Aucun apprenant inscrit à cette session.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
  </div>
</template>

<style scoped>
.actions {
  display: flex;
  gap: 0.5rem;
  flex-wrap: wrap;
}
.save-status {
  display: flex;
  gap: 0.75rem;
  align-items: center;
  flex-wrap: wrap;
  color: var(--muted);
}
.help {
  margin-bottom: 1rem;
}
.help summary {
  cursor: pointer;
  color: var(--teal-strong);
  font-weight: 600;
}
kbd {
  border: 1px solid var(--border);
  border-bottom-width: 2px;
  border-radius: 4px;
  padding: 0 0.3rem;
  font-size: 0.85em;
  background: #fff;
}
.grid-table th[scope='row'] {
  min-width: 160px;
}
.comp-h {
  min-width: 190px;
}
.cell {
  vertical-align: top;
}
.cell__f {
  margin-bottom: 0.3rem;
}
.cell input,
.cell select {
  min-height: 2.1rem;
  padding: 0.25rem 0.4rem;
  font-size: 0.9rem;
}
.cell .note {
  width: 5rem;
}
tr.absent {
  background: #f3f4f5;
}
input[type='checkbox'] {
  width: 1.2rem;
  height: 1.2rem;
}
</style>
