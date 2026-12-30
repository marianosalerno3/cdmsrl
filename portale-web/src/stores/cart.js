import { reactive, computed } from 'vue'
import { useConfig } from '@/stores/config'
import { useCustomer } from '@/stores/customer'
import { api } from '@/lib/api'

/**
 * Riga carrello: { varianteId, prodottoId, codice, nome, taglia, colore, sku, prezzo, quantita, programmata, partenza }
 * Il carrello è vincolato al cliente selezionato (vedi stores/customer.js -> select()).
 */
const state = reactive({
  items: safeParse(localStorage.getItem('cart_items')) || [],
  draftId: localStorage.getItem('cart_draft_id') || null,
})

function safeParse(v) {
  try {
    return v ? JSON.parse(v) : null
  } catch {
    return null
  }
}

function persist() {
  if (!state.items.length) state.draftId = null
  else state.draftId ??= crypto.randomUUID()
  localStorage.setItem('cart_items', JSON.stringify(state.items))
  if (state.draftId) localStorage.setItem('cart_draft_id', state.draftId)
  else localStorage.removeItem('cart_draft_id')
}

/**
 * Copia del carrello sul server (uno per cliente): serve a riprenderlo da un altro dispositivo
 * e al promemoria per i carrelli fermi. Si salva poco dopo ogni modifica; l'ordine la cancella lato server.
 * Il cliente e le righe si fissano quando si pianifica il salvataggio, così un cambio di cliente subito dopo
 * non scrive il carrello sbagliato.
 */
let syncTimer = null
function syncServer() {
  const clienteId = localStorage.getItem('selectedCustomerId')
  if (!clienteId || !localStorage.getItem('token')) return
  const items = state.items.map((i) => ({
    varianteId: String(i.varianteId),
    prodottoId: i.prodottoId != null ? String(i.prodottoId) : null,
    codice: i.codice ?? null,
    nome: i.nome ?? null,
    taglia: i.taglia != null ? String(i.taglia) : null,
    colore: i.colore ?? null,
    sku: i.sku ?? null,
    prezzo: Number(i.prezzo) || 0,
    quantita: Number(i.quantita) || 1,
    programmata: !!i.programmata,
  }))
  const invio_id = state.draftId
  clearTimeout(syncTimer)
  syncTimer = setTimeout(() => {
    api.put('/cart', { cliente_id: clienteId, invio_id, items }).catch(() => {
      /* non bloccante: il carrello resta comunque nel browser */
    })
  }, 1500)
}

/** Se il carrello locale è vuoto, riprende quello salvato sul server per il cliente indicato. */
async function restoreFromServer(clienteId) {
  if (!clienteId || state.items.length) return
  try {
    const { data } = await api.get('/cart', { params: { cliente_id: clienteId } })
    const items = data?.data?.items ?? []
    if (items.length && !state.items.length && clienteId === localStorage.getItem('selectedCustomerId')) {
      state.draftId = data.data.invio_id ?? null
      state.items = items
      persist()
    }
  } catch {
    /* nessun carrello salvato o rete assente */
  }
}

export function useCart() {
  const { config } = useConfig()
  // IVA e tariffa di spedizione dipendono dal cliente selezionato.
  const { selected } = useCustomer()

  const count = computed(() => state.items.length)
  const totalPieces = computed(() => state.items.reduce((s, i) => s + i.quantita, 0))
  const subtotal = computed(() =>
    round2(state.items.reduce((s, i) => s + i.prezzo * i.quantita, 0)),
  )
  // pronto consegna e programmato (collezione stagione + linea) sono due ordini separati
  const righePronto = computed(() => state.items.filter((i) => !i.programmata))
  const righeProgrammate = computed(() => state.items.filter((i) => i.programmata))
  const programmato = computed(() => righeProgrammate.value.length > 0)
  const misto = computed(() => righeProgrammate.value.length > 0 && righePronto.value.length > 0)
  const sommaRighe = (righe) => round2(righe.reduce((s, i) => s + i.prezzo * i.quantita, 0))
  const subtotalPronto = computed(() => sommaRighe(righePronto.value))
  const subtotalProgrammato = computed(() => sommaRighe(righeProgrammate.value))
  // La sede del cliente determina la tariffa anche quando ordina un agente.
  const estero = computed(() => !!selected.value?.estero)
  const tariffa = computed(() => {
    const key = estero.value ? 'spedizione_estero_' : 'spedizione_pronto_'
    return {
      fixed: Number(config[key + 'fissa'] ?? (estero.value ? 20 : 10)),
      threshold: Number(config[key + 'soglia'] ?? 300),
      perc: Number(config[key + 'perc'] ?? (estero.value ? 5 : 3)),
    }
  })
  function costoSpedizione(merce) {
    const { fixed, threshold, perc } = tariffa.value
    return merce < threshold ? fixed : Math.max(fixed, Math.ceil(round2((merce * perc) / 100)))
  }
  const shippingPronto = computed(() => righePronto.value.length ? costoSpedizione(subtotalPronto.value) : 0)
  const shippingProgrammato = computed(() => estero.value && programmato.value ? costoSpedizione(subtotalProgrammato.value) : 0)
  const shipping = computed(() => round2(shippingPronto.value + shippingProgrammato.value))
  // aliquota del cliente (es. 0% per un cliente estero in reverse charge), altrimenti quella standard
  const vatRate = computed(() => {
    const own = selected.value?.iva_perc
    return own != null && own !== '' ? Number(own) : Number(config.vat ?? 22)
  })
  // Ogni ordine arrotonda la propria IVA, come nel calcolo dell'API.
  function totaleOrdine(merce, spese) {
    const base = round2(merce + spese)
    return round2(base + round2((base * vatRate.value) / 100))
  }
  const totalPronto = computed(() => totaleOrdine(subtotalPronto.value, shippingPronto.value))
  const totalProgrammato = computed(() => totaleOrdine(subtotalProgrammato.value, shippingProgrammato.value))
  const total = computed(() => round2(totalPronto.value + totalProgrammato.value))
  const vatAmount = computed(() => round2(total.value - subtotal.value - shipping.value))

  function addLine(line) {
    const existing = state.items.find((i) => i.varianteId === line.varianteId)
    if (existing) existing.quantita += line.quantita
    else state.items.push({ ...line })
    persist()
    syncServer()
  }

  /** aggiunge/aggiorna in blocco le righe di un prodotto (dalla matrice taglie/colori) */
  function addMany(lines) {
    lines.filter((l) => l.quantita > 0).forEach(addLine)
  }

  function setQuantity(varianteId, quantita) {
    const i = state.items.find((x) => x.varianteId === varianteId)
    if (!i) return
    if (quantita <= 0) removeLine(varianteId)
    else {
      i.quantita = quantita
      persist()
      syncServer()
    }
  }

  function removeLine(varianteId) {
    state.items = state.items.filter((i) => i.varianteId !== varianteId)
    persist()
    syncServer()
  }

  function clear(submitted = false) {
    if (submitted) clearTimeout(syncTimer)
    state.items = []
    state.draftId = null
    persist()
  }

  /** payload per POST /orders */
  function toOrderPayload({ clienteId, metodoPagamento, note, indirizzo }) {
    persist()
    return {
      invio_id: state.draftId,
      cliente_id: clienteId,
      metodo_pagamento: metodoPagamento,
      note_agente: note || null,
      indirizzo_spedizione: indirizzo || null,
      righe: state.items.map((i) => ({ variante_id: i.varianteId, quantita: i.quantita })),
    }
  }

  return {
    state,
    count,
    totalPieces,
    subtotal,
    shipping,
    tariffa,
    shippingPronto,
    shippingProgrammato,
    totalPronto,
    totalProgrammato,
    estero,
    righePronto,
    righeProgrammate,
    subtotalPronto,
    subtotalProgrammato,
    programmato,
    misto,
    vatRate,
    vatAmount,
    total,
    addLine,
    addMany,
    setQuantity,
    removeLine,
    clear,
    restoreFromServer,
    toOrderPayload,
  }
}

function round2(n) {
  return Math.round((n + Number.EPSILON) * 100) / 100
}
