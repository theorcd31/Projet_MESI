<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api } from '@/api/client'
import { readList } from '@/api/collection'
import { errorMessage } from '@/api/problem'
import type { Certification } from '@/api/types'
import ProblemAlert from '@/components/ProblemAlert.vue'
import StatusBadge from '@/components/StatusBadge.vue'
import TabList from '@/components/TabList.vue'
import { useNotifyStore } from '@/stores/notify'
import { certificationTitle, formatDate } from '@/utils/format'

const notify = useNotifyStore()
const items = ref<Certification[]>([])
const loading = ref(true)
const error = ref<unknown>(null)
const tab = ref('all')
const downloading = ref<number | null>(null)

onMounted(async () => {
  try {
    items.value = readList<Certification>(await api.get('/me/certifications', '?itemsPerPage=100'))
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
})

const filtered = computed(() =>
  tab.value === 'all' ? items.value : items.value.filter((c) => c.typeDocument === (tab.value === 'cert' ? 'CERTIFICAT' : 'ATTESTATION')),
)
const tabs = computed(() => [
  { key: 'all', label: 'Tous', count: items.value.length },
  { key: 'cert', label: 'Certificats', count: items.value.filter((c) => c.typeDocument === 'CERTIFICAT').length },
  { key: 'att', label: 'Attestations', count: items.value.filter((c) => c.typeDocument === 'ATTESTATION').length },
])

/** Téléchargement via URL signée (15 min) obtenue à la demande — jamais d'URL permanente. */
async function download(c: Certification) {
  downloading.value = c.id
  try {
    const { url } = await api.get<{ url: string; expiresAt?: string }>(`/certifications/${c.id}/download-url`)
    const a = document.createElement('a')
    a.href = url
    a.target = '_blank'
    a.rel = 'noopener'
    a.download = `${c.typeDocument.toLowerCase()}-${c.numero}.pdf`
    document.body.appendChild(a)
    a.click()
    a.remove()
    notify.success(`Téléchargement du document ${c.numero} lancé.`)
  } catch (e) {
    notify.error(`Téléchargement impossible : ${errorMessage(e)}`)
  } finally {
    downloading.value = null
  }
}
</script>

<template>
  <div>
    <div class="page-header">
      <div>
        <h1>Mes attestations et certificats</h1>
        <p>Téléchargez les documents obtenus à l'issue de vos formations.</p>
      </div>
    </div>

    <ProblemAlert :error="error" />
    <p v-if="loading" class="loading" role="status">Chargement…</p>

    <TabList v-else v-model="tab" :tabs="tabs" id-prefix="attestations" label="Type de document">
      <div class="table-wrap">
        <table>
          <caption>
            Documents obtenus ({{ filtered.length }})
          </caption>
          <thead>
            <tr>
              <th scope="col">Formation</th>
              <th scope="col">Type</th>
              <th scope="col">Numéro</th>
              <th scope="col">Date d'émission</th>
              <th scope="col">Expiration</th>
              <th scope="col">Statut</th>
              <th scope="col"><span class="sr-only">Action</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="c in filtered" :key="c.id">
              <th scope="row">{{ certificationTitle(c) }}</th>
              <td>
                <span class="badge" :class="c.typeDocument === 'CERTIFICAT' ? 'badge--teal' : 'badge--info'">
                  <span aria-hidden="true">{{ c.typeDocument === 'CERTIFICAT' ? '★' : '◆' }}</span>
                  {{ c.typeDocument === 'CERTIFICAT' ? 'Certificat' : 'Attestation' }}
                </span>
              </td>
              <td><code>{{ c.numero }}</code></td>
              <td>{{ formatDate(c.dateObtention, true) }}</td>
              <td>{{ c.dateExpiration ? formatDate(c.dateExpiration, true) : 'Sans expiration' }}</td>
              <td><StatusBadge :value="c.statut" kind="certification" /></td>
              <td>
                <button
                  type="button"
                  class="btn btn--small"
                  :disabled="downloading === c.id || c.statut === 'INVALIDEE'"
                  @click="download(c)"
                >
                  {{ downloading === c.id ? 'Préparation…' : 'Télécharger' }}
                  <span class="sr-only"> le document {{ c.numero }} (PDF)</span>
                </button>
              </td>
            </tr>
            <tr v-if="!filtered.length">
              <td colspan="7" class="empty">Aucun document pour le moment.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </TabList>
  </div>
</template>
