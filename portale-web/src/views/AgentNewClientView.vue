<script setup>
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { api, errorMessage } from '@/lib/api'
import { useCustomer } from '@/stores/customer'
import CountrySelect from '@/components/CountrySelect.vue'

const router = useRouter()
const { t } = useI18n()
const { load: reloadCustomers } = useCustomer()

const form = ref({
  nazione: 'IT',
  lingua: 'it',
  ragione_sociale: '',
  partita_iva: '',
  codice_fiscale: '',
  email: '',
  telefono: '',
  indirizzo: '',
  cap: '',
  citta: '',
  provincia: '',
})
const loading = ref(false)
const error = ref('')
const done = ref(false)

// la lingua delle email e dei documenti del cliente: italiano per l'Italia, inglese per gli altri paesi (modificabile)
watch(
  () => form.value.nazione,
  (n) => {
    form.value.lingua = n && n !== 'IT' ? 'en' : 'it'
  },
)

async function submit() {
  error.value = ''
  loading.value = true
  try {
    await api.post('/clients', form.value)
    await reloadCustomers(true)
    done.value = true
  } catch (e) {
    error.value = errorMessage(e, t('agentNew.failed'))
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-2xl">
    <div v-if="done" class="card p-8 text-center">
      <h1 class="text-xl font-bold">{{ $t('agentNew.done') }}</h1>
      <p class="mt-2 text-sm text-zinc-500">{{ $t('agentNew.doneText') }}</p>
      <button class="btn-primary mt-6" @click="router.push({ name: 'dashboard' })">
        {{ $t('agentNew.backToDashboard') }}
      </button>
    </div>

    <div v-else class="card p-6 sm:p-8">
      <h1 class="text-xl font-bold tracking-tight">{{ $t('agentNew.title') }}</h1>
      <p class="mt-1 text-sm text-zinc-500">{{ $t('agentNew.intro') }}</p>
      <p class="mt-2 rounded-lg bg-zinc-50 px-3 py-2 text-xs text-zinc-500">
        <i18n-t keypath="agentNew.privacyNote" tag="span">
          <template #privacy>
            <RouterLink to="/privacy" target="_blank" class="underline">{{ $t('agentNew.privacyLink') }}</RouterLink>
          </template>
        </i18n-t>
      </p>

      <form class="mt-6 grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
        <div class="sm:col-span-2">
          <CountrySelect v-model="form.nazione" :label="$t('agentNew.country')" />
        </div>
        <div class="sm:col-span-2">
          <label class="label">{{ $t('agentNew.language') }}</label>
          <select v-model="form.lingua" class="field">
            <option value="it">{{ $t('lang.it') }}</option>
            <option value="en">{{ $t('lang.en') }}</option>
          </select>
          <p class="mt-1 text-xs text-zinc-500">{{ $t('agentNew.languageHint') }}</p>
        </div>
        <div class="sm:col-span-2">
          <label class="label">{{ $t('agentNew.company') }}</label>
          <input v-model="form.ragione_sociale" required class="field" />
        </div>
        <div>
          <label class="label">{{ $t('agentNew.vat') }}</label>
          <input v-model="form.partita_iva" required class="field" />
        </div>
        <div>
          <label class="label">{{ $t('agentNew.taxCode') }}</label>
          <input v-model="form.codice_fiscale" class="field" />
        </div>
        <div>
          <label class="label">{{ $t('agentNew.email') }}</label>
          <input v-model="form.email" type="email" required class="field" />
        </div>
        <div>
          <label class="label">{{ $t('agentNew.phone') }}</label>
          <input v-model="form.telefono" class="field" />
        </div>
        <div class="sm:col-span-2">
          <label class="label">{{ $t('agentNew.address') }}</label>
          <input v-model="form.indirizzo" class="field" />
        </div>
        <div>
          <label class="label">{{ $t('agentNew.zip') }}</label>
          <input v-model="form.cap" class="field" />
        </div>
        <div>
          <label class="label">{{ $t('agentNew.city') }}</label>
          <input v-model="form.citta" class="field" />
        </div>
        <div>
          <label class="label">{{ $t('agentNew.province') }}</label>
          <input v-model="form.provincia" maxlength="60" class="field" />
        </div>

        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 sm:col-span-2">
          {{ error }}
        </p>

        <div class="sm:col-span-2">
          <button class="btn-primary" :disabled="loading">
            {{ loading ? $t('common.sending') : $t('agentNew.submit') }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
