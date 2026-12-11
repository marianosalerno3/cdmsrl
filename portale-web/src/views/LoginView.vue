<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuth } from '@/stores/auth'
import { COMPANY_NAME } from '@/lib/brand'
import { useConfig } from '@/stores/config'
import { api, errorMessage } from '@/lib/api'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const { login } = useAuth()
const { load: loadConfig } = useConfig()

const mode = ref('login') // 'login' | 'forgot'
const form = ref({ email: '', password: '' })
const loading = ref(false)
const error = ref('')
const notice = ref('')

async function submit() {
  error.value = ''
  notice.value = ''
  loading.value = true
  try {
    if (mode.value === 'login') {
      await login(form.value.email, form.value.password)
      try {
        await loadConfig()
      } catch {
        /* non bloccante */
      }
      router.push(route.query.redirect || { name: 'dashboard' })
    } else {
      // agenti e clienti B2B: stesso modulo, l'email contiene il link per scegliere una nuova password
      await api.post('/forgot-password', { email: form.value.email })
      notice.value = t('login.forgotNotice')
    }
  } catch (e) {
    error.value = errorMessage(e, t('login.invalid'))
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="grid min-h-screen place-items-center p-4">
    <div class="card w-full max-w-md p-8">
      <p class="text-center text-3xl font-extrabold uppercase tracking-tight">{{ COMPANY_NAME }}</p>
      <h1 class="mt-1 text-center text-sm font-medium uppercase tracking-widest text-zinc-500">{{ $t('login.portal') }}</h1>
      <p class="mt-1 text-center text-sm text-zinc-500">
        {{ mode === 'login' ? $t('login.subtitle') : $t('login.recovery') }}
      </p>

      <form class="mt-6 space-y-4" @submit.prevent="submit">
        <div>
          <label class="label">{{ $t('login.email') }}</label>
          <input v-model="form.email" type="email" required class="field" placeholder="name@company.com" />
        </div>

        <div v-if="mode === 'login'">
          <label class="label">{{ $t('login.password') }}</label>
          <input v-model="form.password" type="password" required class="field" placeholder="••••••••" />
        </div>

        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>
        <p v-if="notice" class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{{ notice }}</p>

        <button class="btn-primary w-full" :disabled="loading">
          {{ loading ? $t('common.wait') : mode === 'login' ? $t('login.signIn') : $t('login.sendRequest') }}
        </button>
      </form>

      <div class="mt-5 flex flex-col items-center gap-2 text-center">
        <button
          class="btn-link"
          @click="((mode = mode === 'login' ? 'forgot' : 'login'), (error = ''), (notice = ''))"
        >
          {{ mode === 'login' ? $t('login.forgot') : $t('login.backToLogin') }}
        </button>
        <RouterLink to="/register-b2b" class="text-sm font-semibold text-zinc-500 hover:text-ink">
          {{ $t('login.register') }}
        </RouterLink>
        <p class="text-xs text-zinc-400">
          <RouterLink to="/privacy" class="underline">{{ $t('footer.privacy') }}</RouterLink> ·
          <RouterLink to="/condizioni" class="underline">{{ $t('footer.terms') }}</RouterLink>
        </p>
      </div>
    </div>
  </div>
</template>
