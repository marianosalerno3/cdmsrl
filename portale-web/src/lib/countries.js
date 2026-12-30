import { computed, ref } from 'vue'
import { api } from '@/lib/api'
import { currentLang } from '@/i18n'

/*
 * Paesi accettati in registrazione. L'elenco dei codici (ISO 3166-1 alpha-2) arriva dall'API, così c'è una sola fonte;
 * i nomi li traduce il browser (Intl.DisplayNames) nella lingua scelta dall'utente.
 */

const state = ref({ countries: [], eu: [], loaded: false, failed: false })
let pending = null

export function loadCountries() {
  if (state.value.loaded) return Promise.resolve()
  pending ??= api
    .get('/countries')
    .then(({ data }) => {
      state.value = { countries: data.countries ?? [], eu: data.eu ?? [], loaded: true, failed: false }
    })
    .catch(() => {
      pending = null // si riprova alla prossima apertura
      state.value = { ...state.value, failed: true }
    })
  return pending
}

export function countryName(code) {
  try {
    return new Intl.DisplayNames([currentLang()], { type: 'region' }).of(code) || code
  } catch {
    return code
  }
}

export function useCountries() {
  loadCountries()

  // Italia in testa, poi in ordine alfabetico nella lingua corrente
  const options = computed(() => {
    const lang = currentLang()
    return state.value.countries
      .map((code) => ({ code, name: countryName(code) }))
      .sort((a, b) => (a.code === 'IT' ? -1 : b.code === 'IT' ? 1 : a.name.localeCompare(b.name, lang)))
  })

  const isEu = (code) => state.value.eu.includes(code)

  return { options, isEu, failed: computed(() => state.value.failed), loaded: computed(() => state.value.loaded) }
}

/** Esempio di numero di partita IVA / VAT per il suggerimento sotto il campo. */
const VAT_EXAMPLES = {
  AT: 'ATU12345678',
  BE: 'BE0123456789',
  DE: 'DE123456789',
  ES: 'ESX1234567X',
  FR: 'FR12345678901',
  GR: 'EL123456789',
  IE: 'IE1234567T',
  NL: 'NL123456789B01',
  PL: 'PL1234567890',
  PT: 'PT123456789',
}

export function vatExample(code, eu) {
  if (!code) return 'DE123456789'
  if (VAT_EXAMPLES[code]) return VAT_EXAMPLES[code]
  return eu ? `${code}123456789` : '123456789'
}
