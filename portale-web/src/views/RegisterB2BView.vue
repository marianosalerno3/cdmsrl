<script setup>
import { ref, computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { api, errorMessage } from '@/lib/api'
import { useCountries, vatExample } from '@/lib/countries'
import CountrySelect from '@/components/CountrySelect.vue'

const { t, locale } = useI18n()
const { isEu } = useCountries()

const form = ref({
  nazione: locale.value === 'it' ? 'IT' : '',
  ragione_sociale: '',
  partita_iva: '',
  codice_fiscale: '',
  codice_sdi: '',
  pec: '',
  email: '',
  password: '',
  password_confirmation: '',
  telefono: '',
  indirizzo: '',
  cap: '',
  citta: '',
  provincia: '',
  agente_codice: '',
})
const accettoPrivacy = ref(false)
const accettoComunicazioni = ref(false)
const documenti = ref([])
const loading = ref(false)
const error = ref('')
const done = ref(false)

// Italia: PEC o codice SDI e provincia obbligatori. Altri paesi: niente PEC/SDI, stato/regione facoltativo.
const italia = computed(() => form.value.nazione === 'IT')
const estero = computed(() => !!form.value.nazione && !italia.value)
const esempioPiva = computed(() => vatExample(form.value.nazione, isEu(form.value.nazione)))

// cambiando paese si tolgono i dati che valgono solo per l'Italia
watch(
  () => form.value.nazione,
  (n) => {
    if (n !== 'IT') {
      form.value.pec = ''
      form.value.codice_sdi = ''
    }
  },
)

function onFiles(e) {
  documenti.value = Array.from(e.target.files || [])
}

async function submit() {
  error.value = ''
  if (form.value.password !== form.value.password_confirmation) {
    error.value = t('register.errPasswordMismatch')
    return
  }
  if (!accettoPrivacy.value) {
    error.value = t('register.errPrivacy')
    return
  }
  if (!accettoComunicazioni.value) {
    error.value = t('register.errComms')
    return
  }
  loading.value = true
  try {
    const fd = new FormData()
    Object.entries(form.value).forEach(([k, v]) => v && fd.append(k, v))
    fd.append('lingua', locale.value)
    fd.append('accetto_privacy', '1')
    fd.append('accetto_comunicazioni', '1')
    documenti.value.forEach((f) => fd.append('documenti[]', f))
    await api.post('/register-b2b', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    done.value = true
  } catch (e) {
    error.value = errorMessage(e, t('register.errGeneric'))
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-2xl p-4 py-8">
    <div v-if="done" class="card p-8 text-center">
      <h1 class="text-xl font-bold">{{ $t('register.sent') }}</h1>
      <p class="mt-2 text-sm text-zinc-500">{{ $t('register.sentText') }}</p>
      <RouterLink to="/login" class="btn-primary mt-6">{{ $t('register.backToLogin') }}</RouterLink>
    </div>

    <div v-else class="card p-6 sm:p-8">
      <h1 class="text-xl font-bold tracking-tight">{{ $t('register.title') }}</h1>
      <p class="mt-1 text-sm text-zinc-500">{{ $t('common.required') }}</p>

      <form class="mt-6 grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
        <div class="sm:col-span-2">
          <CountrySelect
            v-model="form.nazione"
            :label="$t('register.country')"
            :placeholder="$t('register.countryPlaceholder')"
            required
          />
        </div>
        <div class="sm:col-span-2">
          <label class="label">{{ $t('register.company') }}</label>
          <input v-model="form.ragione_sociale" required class="field" />
        </div>
        <div>
          <label class="label">{{ italia ? $t('register.vatIt') : $t('register.vatForeign') }}</label>
          <input v-model="form.partita_iva" required class="field" :placeholder="estero ? esempioPiva : ''" />
          <p v-if="estero" class="mt-1 text-xs text-zinc-500">
            {{
              isEu(form.nazione)
                ? $t('register.vatHintEu', { example: esempioPiva })
                : $t('register.vatHintOther', { example: esempioPiva })
            }}
          </p>
        </div>
        <div>
          <label class="label">{{ estero ? $t('register.taxCodeForeign') : $t('register.taxCodeIt') }}</label>
          <input v-model="form.codice_fiscale" class="field" />
        </div>
        <div>
          <label class="label">{{ $t('register.email') }}</label>
          <input v-model="form.email" type="email" required class="field" />
        </div>
        <div>
          <label class="label">{{ $t('register.phone') }}</label>
          <input v-model="form.telefono" type="tel" class="field" :placeholder="estero ? '+49 711 123456' : ''" />
          <p v-if="estero" class="mt-1 text-xs text-zinc-500">{{ $t('register.phoneHint') }}</p>
        </div>
        <div>
          <label class="label">{{ $t('register.password') }}</label>
          <input
            v-model="form.password"
            type="password"
            required
            minlength="8"
            autocomplete="new-password"
            class="field"
          />
        </div>
        <div>
          <label class="label">{{ $t('register.passwordConfirm') }}</label>
          <input
            v-model="form.password_confirmation"
            type="password"
            required
            minlength="8"
            autocomplete="new-password"
            class="field"
          />
        </div>

        <!-- fatturazione elettronica italiana: solo per le aziende con sede in Italia -->
        <template v-if="italia">
          <div>
            <label class="label">{{ $t('register.pec') }} {{ form.codice_sdi ? '' : '*' }}</label>
            <input v-model="form.pec" type="email" :required="!form.codice_sdi" class="field" />
          </div>
          <div>
            <label class="label">{{ $t('register.sdi') }} {{ form.pec ? '' : '*' }}</label>
            <input
              v-model="form.codice_sdi"
              :required="!form.pec"
              maxlength="7"
              pattern="[A-Za-z0-9]{6,7}"
              :title="$t('register.sdiTitle')"
              class="field uppercase"
            />
          </div>
          <p class="-mt-2 text-xs text-zinc-500 sm:col-span-2">{{ $t('register.einvoiceHint') }}</p>
        </template>

        <div class="sm:col-span-2">
          <label class="label">{{ $t('register.address') }}</label>
          <input v-model="form.indirizzo" required class="field" />
        </div>
        <div>
          <label class="label">{{ estero ? $t('register.zipForeign') : $t('register.zip') }}</label>
          <input v-model="form.cap" required class="field" />
        </div>
        <div>
          <label class="label">{{ $t('register.city') }}</label>
          <input v-model="form.citta" required class="field" />
        </div>
        <div>
          <label class="label">{{ estero ? $t('register.provinceForeign') : $t('register.provinceIt') }}</label>
          <input v-model="form.provincia" :required="italia" :maxlength="italia ? 4 : 60" class="field" />
        </div>
        <div>
          <label class="label">{{ $t('register.agentCode') }}</label>
          <input v-model="form.agente_codice" class="field" />
        </div>
        <div class="sm:col-span-2">
          <label class="label">{{ $t('register.documents') }}</label>
          <input type="file" multiple accept=".pdf,.jpg,.jpeg,.png" class="field" @change="onFiles" />
        </div>

        <label class="flex items-start gap-3 rounded-lg bg-zinc-50 px-3 py-3 text-sm sm:col-span-2">
          <input v-model="accettoPrivacy" type="checkbox" required class="mt-0.5 size-4 shrink-0 accent-black" />
          <span>
            <i18n-t keypath="register.acceptPrivacy" tag="span">
              <template #privacy>
                <RouterLink to="/privacy" target="_blank" class="font-semibold underline">{{ $t('register.privacyLink') }}</RouterLink>
              </template>
              <template #terms>
                <RouterLink to="/condizioni" target="_blank" class="font-semibold underline">{{ $t('register.termsLink') }}</RouterLink>
              </template>
            </i18n-t>
            <span class="text-zinc-500"> *</span>
          </span>
        </label>

        <label class="flex items-start gap-3 rounded-lg bg-zinc-50 px-3 py-3 text-sm sm:col-span-2">
          <input v-model="accettoComunicazioni" type="checkbox" required class="mt-0.5 size-4 shrink-0 accent-black" />
          <span>
            {{ $t('register.acceptComms') }}
            <span class="text-zinc-500">{{ $t('register.acceptCommsNote') }}</span>
          </span>
        </label>

        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 sm:col-span-2">
          {{ error }}
        </p>

        <div class="flex items-center gap-3 sm:col-span-2">
          <button class="btn-primary" :disabled="loading">
            {{ loading ? $t('common.sending') : $t('register.submit') }}
          </button>
          <RouterLink to="/login" class="btn-link">{{ $t('register.alreadyRegistered') }}</RouterLink>
        </div>
      </form>
    </div>
  </div>
</template>
