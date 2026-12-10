<script setup lang="ts">
import { nextTick, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ApiError } from '@/api/problem'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()

const email = ref('')
const password = ref('')
const showPassword = ref(false)
const loading = ref(false)
const error = ref('')
const fieldErrors = ref<{ email?: string; password?: string }>({})
const errorBox = ref<HTMLElement | null>(null)

const DEMO = [
  ['Apprenant', 'apprenant@formactiv.fr'],
  ['Formateur', 'formateur@formactiv.fr'],
  ['Responsable', 'responsable@formactiv.fr'],
  ['Client entreprise', 'client@formactiv.fr'],
  ['Administrateur', 'admin@formactiv.fr'],
]

function validate(): boolean {
  const fe: typeof fieldErrors.value = {}
  if (!email.value.trim()) fe.email = "Saisissez votre adresse e-mail."
  else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim()))
    fe.email = 'Le format attendu est nom@domaine.fr.'
  if (!password.value) fe.password = 'Saisissez votre mot de passe.'
  fieldErrors.value = fe
  return !fe.email && !fe.password
}

async function submit() {
  error.value = ''
  if (!validate()) {
    await nextTick()
    document.getElementById(fieldErrors.value.email ? 'login-email' : 'login-password')?.focus()
    return
  }
  loading.value = true
  try {
    await auth.login(email.value.trim(), password.value)
    const redirect = typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') ? route.query.redirect : '/tableau-de-bord'
    router.replace(redirect)
  } catch (e) {
    const status = e instanceof ApiError ? e.status : 0
    // Message générique : ne révèle pas l'existence du compte.
    if (status === 423 || status === 429) {
      error.value = 'Trop de tentatives de connexion. Votre compte est temporairement bloqué, réessayez dans quelques minutes.'
    } else if (status === 0) {
      error.value = 'Le service est momentanément indisponible. Réessayez plus tard.'
    } else if (status >= 500) {
      error.value = 'Erreur interne du serveur. Réessayez plus tard.'
    } else {
      error.value = 'Identifiants incorrects. Vérifiez votre adresse e-mail et votre mot de passe.'
    }
    password.value = ''
    await nextTick()
    errorBox.value?.focus()
  } finally {
    loading.value = false
  }
}

function fill(mail: string) {
  email.value = mail
  password.value = 'Formactiv2026!'
}
</script>

<template>
  <div class="login">
    <section class="login__brand" aria-labelledby="brand-title">
      <p id="brand-title" class="login__logo"><span aria-hidden="true" class="logo-mark">F</span> FORMACTIV</p>
      <p class="login__tagline">La plateforme de gestion de vos formations professionnelles.</p>
      <ul class="login__points">
        <li>Catalogue et inscriptions en ligne</li>
        <li>Suivi de progression et évaluations par compétence</li>
        <li>Attestations et certificats téléchargeables</li>
        <li>Vos données personnelles sous votre contrôle (RGPD)</li>
      </ul>
    </section>

    <main id="contenu" class="login__form-wrap">
      <div class="login__card">
        <h1>Connexion à votre espace</h1>
        <p class="muted">Les champs marqués d'un astérisque (<abbr title="obligatoire">*</abbr>) sont obligatoires.</p>

        <div v-if="error" id="login-error" ref="errorBox" class="alert alert--error" role="alert" tabindex="-1">
          {{ error }}
        </div>

        <form novalidate @submit.prevent="submit">
          <div class="field">
            <label for="login-email">Adresse e-mail <abbr title="obligatoire">*</abbr></label>
            <input
              id="login-email"
              v-model="email"
              type="email"
              name="email"
              autocomplete="username"
              required
              :aria-invalid="!!fieldErrors.email || !!error"
              :aria-describedby="[fieldErrors.email ? 'email-err' : '', error ? 'login-error' : ''].filter(Boolean).join(' ') || undefined"
            />
            <p v-if="fieldErrors.email" id="email-err" class="field-error">{{ fieldErrors.email }}</p>
          </div>

          <div class="field">
            <label for="login-password">Mot de passe <abbr title="obligatoire">*</abbr></label>
            <div class="pwd">
              <input
                id="login-password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                name="password"
                autocomplete="current-password"
                required
                :aria-invalid="!!fieldErrors.password || !!error"
                :aria-describedby="[fieldErrors.password ? 'password-err' : '', error ? 'login-error' : ''].filter(Boolean).join(' ') || undefined"
              />
              <button
                type="button"
                class="btn btn--secondary btn--small"
                :aria-pressed="showPassword"
                @click="showPassword = !showPassword"
              >
                {{ showPassword ? 'Masquer' : 'Afficher' }}<span class="sr-only"> le mot de passe</span>
              </button>
            </div>
            <p v-if="fieldErrors.password" id="password-err" class="field-error">{{ fieldErrors.password }}</p>
          </div>

          <button type="submit" class="btn btn--block" :disabled="loading" :aria-busy="loading">
            {{ loading ? 'Connexion en cours…' : 'Se connecter' }}
          </button>
        </form>

        <details class="demo">
          <summary>Comptes de démonstration</summary>
          <p class="muted">Mot de passe commun : <code>Formactiv2026!</code></p>
          <ul>
            <li v-for="[r, m] in DEMO" :key="m">
              <button type="button" class="btn-link" @click="fill(m)">{{ r }} — {{ m }}</button>
            </li>
          </ul>
        </details>
      </div>
    </main>
  </div>
</template>

<style scoped>
.login {
  display: grid;
  grid-template-columns: 1fr 1fr;
  min-height: 100vh;
}
.login__brand {
  background: linear-gradient(160deg, var(--navy) 0%, #0d3a4d 60%, var(--teal-strong) 140%);
  color: #fff;
  padding: 4rem 3rem;
  display: flex;
  flex-direction: column;
  justify-content: center;
}
.login__logo {
  font-size: 2rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  margin: 0 0 1rem;
  display: flex;
  align-items: center;
  gap: 0.75rem;
}
.logo-mark {
  display: inline-grid;
  place-items: center;
  width: 3rem;
  height: 3rem;
  background: var(--teal);
  border-radius: 10px;
}
.login__tagline {
  font-size: 1.25rem;
  max-width: 28ch;
}
.login__points {
  padding-left: 1.2rem;
  line-height: 2;
  color: #d9e6ec;
}
.login__form-wrap {
  display: grid;
  place-items: center;
  padding: 2rem;
}
.login__card {
  width: 100%;
  max-width: 420px;
}
.pwd {
  display: flex;
  gap: 0.5rem;
}
.demo {
  margin-top: 2rem;
  font-size: 0.9rem;
}
.demo summary {
  cursor: pointer;
  font-weight: 600;
  color: var(--teal-strong);
}
.demo ul {
  padding-left: 1rem;
}
@media (max-width: 860px) {
  .login {
    grid-template-columns: 1fr;
  }
  .login__brand {
    padding: 2rem 1.5rem;
  }
  .login__points {
    display: none;
  }
}
</style>
