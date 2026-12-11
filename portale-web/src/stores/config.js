import { reactive } from 'vue'
import { api } from '@/lib/api'
import { t, te } from '@/i18n'

const state = reactive({
  config: {
    vat: 22,
    spese_spedizione: 0,
    spedizione_pronto_fissa: 10,
    spedizione_pronto_soglia: 300,
    spedizione_pronto_perc: 3,
    importo_minimo_ordine: 0,
    giorni_evasione_programmati: 30,
    metodi_pagamento: ['bonifico', 'contrassegno', 'stripe'],
  },
  filters: { lines: [], categories: [], seasons: [], packages: [], packages_by_line: {}, fabrics: [] },
  loaded: false,
})


export function useConfig() {
  async function load() {
    const [{ data: cfg }, { data: flt }] = await Promise.all([
      api.get('/app-config'),
      api.get('/filters'),
    ])
    Object.assign(state.config, cfg)
    Object.assign(state.filters, flt)
    state.loaded = true
  }

  // etichetta del metodo di pagamento nella lingua scelta (payment.* in i18n); un codice sconosciuto resta com'è
  function paymentLabel(code) {
    return te(`payment.${code}`) ? t(`payment.${code}`) : code
  }

  return { state, config: state.config, filters: state.filters, load, paymentLabel }
}
