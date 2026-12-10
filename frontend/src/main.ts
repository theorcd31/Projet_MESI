import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import { router } from './router'
import { setFetch } from './api/client'
import { useAuthStore } from './stores/auth'
import { useNotifyStore } from './stores/notify'
import './styles/main.css'

async function bootstrap() {
  // Mocks optionnels (VITE_USE_MOCKS=true) : import dynamique, absent du bundle par défaut.
  if (import.meta.env.VITE_USE_MOCKS === 'true') {
    const { mockFetch } = await import('./mocks/server')
    setFetch(mockFetch)
    console.info('[FORMACTIV] Mode démonstration : API simulée (VITE_USE_MOCKS=true)')
  }

  const app = createApp(App)
  app.use(createPinia())

  const auth = useAuthStore()
  auth.bind(() => {
    useNotifyStore().error('Votre session a expiré. Veuillez vous reconnecter.')
    const current = router.currentRoute.value
    if (!current.meta.public) {
      router.push({ name: 'login', query: { redirect: current.fullPath } })
    }
  })

  app.use(router)
  app.mount('#app')
}

bootstrap()
