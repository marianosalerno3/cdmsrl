<script setup>
import { ref, onMounted, computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { api, errorMessage } from '@/lib/api'
import { useCart } from '@/stores/cart'
import { useCustomer } from '@/stores/customer'
import { useAuth } from '@/stores/auth'
import { useConfig } from '@/stores/config'
import { money, date } from '@/lib/format'
import { tColor } from '@/i18n/dict'
import CustomerSelect from '@/components/CustomerSelect.vue'
import EmptyState from '@/components/EmptyState.vue'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const cart = useCart()
const { selected, load: loadCustomers, select: selectCustomer } = useCustomer()
const { isCliente } = useAuth()
const { config, paymentLabel } = useConfig()

const metodo = ref('')
const note = ref('')
const indirizzo = ref('')
const submitting = ref(false)
const error = ref('')
const stockErrors = ref({})
const success = ref(null) // ordini creati (pronto e/o programmato)

// carrello diviso in pronto consegna e programmato: sono due ordini distinti
const gruppi = computed(() =>
  [
    { key: 'pronto', titolo: t('cart.groupReady'), righe: cart.righePronto.value },
    { key: 'programmato', titolo: t('cart.groupScheduled'), righe: cart.righeProgrammate.value },
  ].filter((g) => g.righe.length),
)
const partenzeProgrammato = computed(() => [
  ...new Set(cart.righeProgrammate.value.map((i) => i.partenza).filter(Boolean)),
])

// il contrassegno si offre al cliente solo se il backoffice glielo ha abilitato (l'API lo verifica comunque);
// un cliente con sede fuori dall'Italia non paga con la carta (spedizione da concordare): bonifico
const metodi = computed(() =>
  (config.metodi_pagamento ?? ['bonifico', 'contrassegno', 'stripe']).filter(
    (m) =>
      (m !== 'contrassegno' || !isCliente.value || selected.value?.contrassegno_abilitato) &&
      (m !== 'stripe' || !cart.estero.value),
  ),
)
// se cambiando cliente il metodo scelto non è più disponibile, si riparte da "Seleziona…"
watch(metodi, (list) => {
  if (metodo.value && !list.includes(metodo.value)) metodo.value = ''
})

const canSubmit = computed(
  () => selected.value && cart.state.items.length && metodo.value && !cart.belowMinimum.value,
)

// "IVA incl." solo se l'IVA c'è (aliquota 0%: reverse charge / esportazione)
const conIva = computed(() => cart.vatRate.value > 0)
const shippingDaConcordare = computed(() => !cart.righePronto.value.length || cart.estero.value)

async function conferma() {
  error.value = ''
  stockErrors.value = {}
  submitting.value = true
  try {
    const payload = cart.toOrderPayload({
      clienteId: selected.value.id,
      metodoPagamento: metodo.value,
      note: note.value,
      indirizzo: indirizzo.value || selected.value.indirizzo,
    })
    const { data } = await api.post('/orders', payload)
    const ordini = data.orders ?? [data.data]
    const primo = data.data // il pronto, se c'è: è quello da pagare

    // il programmato non si paga online: resta da concordare col commerciale
    if (metodo.value === 'stripe' && !primo.programmato) {
      try {
        sessionStorage.setItem('ordini_programmati', JSON.stringify(ordini.filter((o) => o.programmato)))
      } catch {
        /* non bloccante */
      }
      const { data: cs } = await api.post(`/orders/${primo.id}/checkout-session`)
      window.location.href = cs.url
      return
    }

    cart.clear()
    success.value = ordini
  } catch (e) {
    const errors = e.response?.data?.errors ?? {}
    for (const i of cart.state.items) {
      const message = errors[`disponibilita.${i.varianteId}`]?.[0]
      if (message) stockErrors.value[i.varianteId] = message
    }
    if (!Object.keys(stockErrors.value).length) error.value = errorMessage(e, t('cart.sendFailed'))
  } finally {
    submitting.value = false
  }
}

function changeQuantity(id, quantity) {
  // Lascia svuotare il campo durante la correzione senza cancellare la riga.
  if (!Number.isInteger(quantity) || quantity < 1) return
  cart.setQuantity(id, quantity)
  delete stockErrors.value[id]
}

function removeLine(id) {
  cart.removeLine(id)
  delete stockErrors.value[id]
}

watch(
  () => selected.value?.id,
  () => { stockErrors.value = {} },
)

// ritorno da Stripe: ?stripe=success&order=<id>&session_id=<sid>
onMounted(async () => {
  const { stripe, order, session_id: sid } = route.query
  if (stripe === 'success' && order && sid) {
    try {
      const { data } = await api.post(`/orders/${order}/verify-stripe-payment`, { session_id: sid })
      if (data.paid) {
        cart.clear()
        let programmati = []
        try {
          programmati = JSON.parse(sessionStorage.getItem('ordini_programmati') || '[]')
          sessionStorage.removeItem('ordini_programmati')
        } catch {
          /* non bloccante */
        }
        success.value = [data.data, ...programmati]
      } else {
        error.value = t('cart.paymentNotConfirmed')
      }
    } catch (e) {
      error.value = errorMessage(e)
    }
    router.replace({ name: 'cart' })
  } else if (stripe === 'cancel') {
    error.value = t('cart.paymentCancelled')
    router.replace({ name: 'cart' })
  }

  // link "riprendi il carrello" dalle email: ?cliente=<id> seleziona il cliente e rimette il carrello salvato
  if (!stripe) {
    if (route.query.cliente) {
      await loadCustomers().catch(() => {})
      selectCustomer(String(route.query.cliente))
      router.replace({ name: 'cart' })
    }
    await cart.restoreFromServer(selected.value?.id ?? localStorage.getItem('selectedCustomerId'))
  }
})
</script>

<template>
  <div class="mx-auto max-w-3xl space-y-5">
    <h1 class="text-2xl font-bold tracking-tight">{{ $t('cart.title') }}</h1>

    <div v-if="success" class="card p-8 text-center">
      <h2 class="text-xl font-bold">{{ success.length > 1 ? $t('cart.sentMany') : $t('cart.sentOne') }}</h2>
      <div v-for="o in success" :key="o.id" class="mt-3">
        <p class="font-semibold">{{ o.numero }}{{ o.programmato ? ` · ${$t('cart.scheduledTag')}` : '' }}</p>
        <p v-if="o.programmato" class="text-sm text-zinc-500">{{ $t('cart.scheduledNote') }}</p>
        <template v-else>
          <p class="text-sm text-zinc-500">
            {{ o.iva_perc > 0
              ? $t('cart.totalVatIncl', { amount: money(o.totale) })
              : $t('cart.totalVatExcl', { amount: money(o.totale) }) }}
          </p>
          <p v-if="selected?.estero" class="text-sm text-zinc-500">{{ $t('cart.foreignNote') }}</p>
        </template>
      </div>
      <div class="mt-6 flex justify-center gap-3">
        <RouterLink to="/catalog" class="btn-primary">{{ $t('cart.newOrder') }}</RouterLink>
        <RouterLink to="/dashboard" class="btn-ghost">{{ $t('cart.goDashboard') }}</RouterLink>
      </div>
    </div>

    <template v-else>
      <EmptyState
        v-if="!cart.state.items.length"
        :title="$t('cart.emptyTitle')"
        :subtitle="$t('cart.emptyHint')"
      >
        <RouterLink to="/catalog" class="btn-primary mt-2">{{ $t('cart.goCatalog') }}</RouterLink>
      </EmptyState>

      <template v-else>
        <p v-if="cart.misto.value" class="rounded-lg bg-zinc-100 px-3 py-2 text-xs text-zinc-600">
          {{ $t('cart.mixed') }}
        </p>
        <div v-for="g in gruppi" :key="g.key" class="card divide-y divide-zinc-100">
          <div v-if="cart.programmato.value" class="px-3 py-2 text-xs font-semibold uppercase tracking-wide text-zinc-500">
            {{ g.titolo }}
            <span v-if="g.key === 'programmato' && partenzeProgrammato.length" class="font-normal normal-case">
              · {{ $t('cart.departure', { dates: partenzeProgrammato.map((d) => date(d)).join(', ') }) }}
            </span>
          </div>
          <div
            v-for="i in g.righe"
            :key="i.varianteId"
            class="flex items-center gap-3 p-3 text-sm"
          >
            <div class="min-w-0 flex-1">
              <p class="truncate font-medium">{{ i.nome }}</p>
              <p class="text-xs text-zinc-500">
                {{ i.codice }} · {{ i.taglia }} / {{ tColor(i.colore) }} · {{ money(i.prezzo) }}
              </p>
              <p v-if="stockErrors[i.varianteId]" class="mt-1 break-words text-xs font-medium text-red-700">
                {{ stockErrors[i.varianteId] }}
              </p>
            </div>
            <input
              type="number"
              min="1"
              class="field !w-16 !px-2 !py-1.5 text-center"
              :value="i.quantita"
              :aria-invalid="!!stockErrors[i.varianteId]"
              @input="changeQuantity(i.varianteId, $event.target.valueAsNumber)"
              @blur="$event.target.value = i.quantita"
            />
            <span class="w-20 text-right font-semibold">{{ money(i.prezzo * i.quantita) }}</span>
            <button class="btn-link !text-red-500" @click="removeLine(i.varianteId)">✕</button>
          </div>
        </div>

        <div class="card space-y-4 p-4">
          <CustomerSelect />

          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label class="label">{{ $t('cart.paymentMethod') }}</label>
              <select v-model="metodo" class="field">
                <option value="">{{ $t('cart.select') }}</option>
                <option v-for="m in metodi" :key="m" :value="m">{{ paymentLabel(m) }}</option>
              </select>
            </div>
            <div>
              <label class="label">{{ $t('cart.shippingAddress') }}</label>
              <input
                v-model="indirizzo"
                class="field"
                :placeholder="selected?.indirizzo || $t('cart.customerAddress')"
              />
            </div>
          </div>
          <div>
            <label class="label">{{ $t('cart.notes') }}</label>
            <textarea v-model="note" rows="2" class="field"></textarea>
          </div>
        </div>

        <div class="card space-y-2 p-4 text-sm">
          <div class="flex justify-between"><span>{{ $t('cart.subtotal') }}</span><span>{{ money(cart.subtotal.value) }}</span></div>
          <div class="flex justify-between">
            <span>{{ $t('cart.shipping') }}{{ cart.misto.value ? $t('cart.readyOrder') : '' }}</span>
            <span v-if="shippingDaConcordare">{{ $t('cart.toBeAgreed') }}</span>
            <span v-else>{{ money(cart.shipping.value) }}</span>
          </div>
          <p class="-mt-1 text-xs text-zinc-400">
            <template v-if="cart.estero.value">{{ $t('cart.foreignRule') }}</template>
            <template v-else>
              <template v-if="cart.righePronto.value.length">
                {{
                  $t('cart.readyRule', {
                    fixed: money(config.spedizione_pronto_fissa),
                    threshold: money(config.spedizione_pronto_soglia),
                    perc: config.spedizione_pronto_perc,
                  })
                }}
              </template>
              <template v-if="cart.programmato.value">
                {{ $t('cart.scheduledRule') }}
                <template v-if="metodo === 'stripe'">{{ $t('cart.cardNote') }}</template>
              </template>
            </template>
          </p>
          <div class="flex justify-between text-zinc-500">
            <span>{{ $t('cart.vat', { rate: cart.vatRate.value }) }}</span><span>{{ money(cart.vatAmount.value) }}</span>
          </div>
          <div class="flex justify-between border-t border-zinc-100 pt-2 text-base font-bold">
            <span>{{ conIva ? $t('cart.totalVat') : $t('cart.totalNoVat') }}</span><span>{{ money(cart.total.value) }}</span>
          </div>
          <p v-if="cart.belowMinimum.value" class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-700">
            {{ $t('cart.belowMinimum', { amount: money(config.importo_minimo_ordine) }) }}
          </p>
        </div>

        <p v-if="Object.keys(stockErrors).length" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">
          {{ $t('cart.stockChanged') }}
        </p>
        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

        <button class="btn-primary w-full" :disabled="!canSubmit || submitting" @click="conferma">
          {{ submitting ? $t('common.sending') : metodo === 'stripe' ? $t('cart.payAndConfirm') : $t('cart.confirm') }}
        </button>
      </template>
    </template>
  </div>
</template>
