import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { ApiError } from '@/api/problem'
import BarChart from './BarChart.vue'
import ProblemAlert from './ProblemAlert.vue'
import StatusBadge from './StatusBadge.vue'
import TabList from './TabList.vue'

describe('StatusBadge', () => {
  it('affiche un libellé textuel et un pictogramme décoratif', () => {
    const w = mount(StatusBadge, { props: { value: 'COMPLETE' } })
    expect(w.text()).toContain('Complète')
    expect(w.find('[aria-hidden="true"]').exists()).toBe(true)
  })
  it('libellés par type', () => {
    expect(mount(StatusBadge, { props: { value: 'EN_ATTENTE_VALIDATION', kind: 'inscription' } }).text()).toContain('En attente de validation')
    expect(mount(StatusBadge, { props: { value: 'ACQUIS', kind: 'niveau' } }).text()).toContain('Acquis')
  })
})

describe('ProblemAlert', () => {
  it('affiche detail et violations dans une zone role=alert', () => {
    const err = new ApiError(422, { title: 'Invalide', detail: 'Données invalides', violations: [{ propertyPath: 'telephone', message: 'Format.' }] })
    const w = mount(ProblemAlert, { props: { error: err, labels: { telephone: 'Téléphone' } } })
    expect(w.attributes('role')).toBe('alert')
    expect(w.text()).toContain('Données invalides')
    expect(w.text()).toContain('Téléphone : Format.')
  })
  it('ne rend rien sans erreur', () => {
    expect(mount(ProblemAlert, { props: { error: null } }).html()).not.toContain('alert')
  })
})

describe('BarChart', () => {
  it('double le graphique d’un tableau de données', () => {
    const w = mount(BarChart, { props: { title: 'Inscriptions', data: [{ label: 'janv.', value: 12 }] } })
    expect(w.find('svg').attributes('aria-hidden')).toBe('true')
    expect(w.find('table caption').text()).toContain('Inscriptions')
    expect(w.find('tbody th[scope="row"]').text()).toBe('janv.')
  })
})

describe('TabList', () => {
  it('navigation clavier par flèches', async () => {
    const w = mount(TabList, {
      props: {
        modelValue: 'a',
        idPrefix: 't',
        label: 'Onglets',
        tabs: [
          { key: 'a', label: 'A' },
          { key: 'b', label: 'B' },
        ],
      },
    })
    const tabs = w.findAll('[role="tab"]')
    expect(tabs[0].attributes('aria-selected')).toBe('true')
    expect(tabs[1].attributes('tabindex')).toBe('-1')
    await tabs[0].trigger('keydown', { key: 'ArrowRight' })
    expect(w.emitted('update:modelValue')?.[0]).toEqual(['b'])
  })
})
