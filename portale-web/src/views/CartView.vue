<script setup>
import { ref, onMounted, onUnmounted, computed, watch } from 'vue'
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
const pending = ref(null)
const scheduledNumber = ref(null)
const now = ref(Date.now())
let timer
onMounted(() => { timer = setInterval(() => { now.value = Date.now() }, 1000) })
onUnmounted(() => clearInterval(timer))
const expired = computed(() => pending.value?.stato === 'annullato' ||
  (pending.value?.programmato ? !pending.value.pagamento_richiesto_at :
    !pending.value?.pagamento_scade_at || Date.parse(pending.value.pagamento_scade_at) <= now.value))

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

const metodi = computed(() => cart.estero.value ? ['stripe'] :
  (config.metodi_pagamento ?? ['bonifico', 'contrassegno', 'stripe']).filter(
    (m) =>
      (m !== 'contrassegno' || !isCliente.value || selected.value?.contrassegno_abilitato) &&
      (m !== 'stripe' || cart.righePronto.value.length > 0),
  ),
)
// se cambiando cliente il metodo scelto non è più disponibile, si riparte da "Seleziona…"
watch(metodi, (list) => {
  if (cart.estero.value) metodo.value = 'stripe'
  else if (metodo.value && !list.includes(metodo.value)) metodo.value = ''
}, { immediate: true })

const canSubmit = computed(
  () => selected.value && cart.state.items.length && metodo.value,
)

// "IVA incl." solo se l'IVA c'è (aliquota 0%: reverse charge / esportazione)
const conIva = computed(() => cart.vatRate.value > 0)
const shippingDaConcordare = computed(() => !cart.righePronto.value.length && !cart.estero.value)
const pagaSubito = computed(() => metodo.value === 'stripe' && cart.righePronto.value.length > 0)

async function conferma() {
  if (submitting.value || !canSubmit.value) return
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

    // L'API ha già creato gli ordini, anche se Stripe deve ancora aprirsi.
    if (cart.state.draftId === payload.invio_id) cart.clear(true)
    if (primo.metodo_pagamento === 'stripe' && !primo.programmato && !primo.pagato) {
      pending.value = primo
      scheduledNumber.value = ordini.find((o) => o.programmato)?.numero
      submitting.value = false
      await riprendi()
      return
    }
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

async function riprendi() {
  if (submitting.value || !pending.value) return
  submitting.value = true
  error.value = ''
  try {
    const { data } = await api.post(`/orders/${pending.value.id}/checkout-session`)
    window.location.assign(data.url)
  } catch (e) {
    error.value = errorMessage(e, t('cart.paymentNotConfirmed'))
  } finally {
    submitting.value = false
  }
}

// La dashboard e il ritorno da Stripe recuperano l'ordine originale senza toccare eventuali nuovi acquisti.
onMounted(async () => {
  const { stripe, order, session_id: sid } = route.query
  if (stripe && typeof order === 'string') {
    submitting.value = true
    try {
      const url = `/orders/${encodeURIComponent(order)}`
      if (stripe === 'success' && sid) {
        await api.post(`${url}/verify-stripe-payment`, { session_id: sid })
      }
      const { data } = await api.get(url)
      scheduledNumber.value = data.numero_programmato
      const pronto = data.data
      if (pronto.metodo_pagamento === 'stripe') {
        if (pronto.pagato && pronto.stato !== 'annullato') {
          success.value = [pronto]
          if (data.programmato) success.value.push(data.programmato)
        } else {
          pending.value = pronto
        }
      }
    } catch (e) {
      error.value = errorMessage(e, t('cart.paymentNotConfirmed'))
    } finally {
      submitting.value = false
      router.replace({ name: 'cart' })
    }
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

    <div v-if="pending" class="card space-y-4 p-6 text-center">
      <h2 class="text-xl font-bold">{{ $t(expired ? 'cart.expired' : 'cart.awaitingPayment') }}</h2>
      <p class="font-semibold">{{ pending.numero }} · {{ money(pending.totale) }}</p>
      <p v-if="!expired && !pending.programmato" class="text-sm text-zinc-600">
        {{ $t('cart.payUntil', { time: new Date(pending.pagamento_scade_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }) }}
      </p>
      <p v-if="scheduledNumber" class="rounded-lg bg-zinc-100 p-3 text-sm">
        {{ $t('cart.scheduledSent', { number: scheduledNumber }) }}
      </p>
      <p v-if="error" role="alert" class="text-sm text-red-700">{{ error }}</p>
      <div class="flex flex-wrap justify-center gap-3">
        <button v-if="!expired" class="btn-primary" :disabled="submitting" @click="riprendi">
          {{ submitting ? $t('common.loading') : $t(pending.programmato ? 'cart.payByCard' : 'cart.resumePayment') }}
        </button>
        <RouterLink to="/dashboard" class="btn-ghost">{{ $t('cart.goDashboard') }}</RouterLink>
      </div>
    </div>
    <div v-else-if="success" class="card p-8 text-center">
      <h2 class="text-xl font-bold">{{ success.length > 1 ? $t('cart.sentMany') : $t('cart.sentOne') }}</h2>
      <div v-for="o in success" :key="o.id" class="mt-3">
        <p class="font-semibold">{{ o.numero }}{{ o.programmato ? ` · ${$t('cart.scheduledTag')}` : '' }}</p>
        <p v-if="o.programmato && o.metodo_pagamento !== 'stripe'" class="text-sm text-zinc-500">{{ $t('cart.scheduledNote') }}</p>
        <template v-else>
          <p class="text-sm text-zinc-500">
            {{ o.iva_perc > 0
              ? $t('cart.totalVatIncl', { amount: money(o.totale) })
              : $t('cart.totalVatExcl', { amount: money(o.totale) }) }}
          </p>
          <p v-if="o.programmato && !o.pagato" class="text-sm text-zinc-500">{{ $t('cart.foreignNote') }}</p>
          <p v-if="o.pagato" class="text-sm text-zinc-500">{{ $t('cart.paid') }}</p>
        </template>
      </div>
      <div class="mt-6 flex justify-center gap-3">
        <RouterLink to="/catalog" class="btn-primary">{{ $t('cart.newOrder') }}</RouterLink>
        <RouterLink to="/dashboard" class="btn-ghost">{{ $t('cart.goDashboard') }}</RouterLink>
      </div>
    </div>

    <template v-else>
      <p v-if="error && !cart.state.items.length" role="alert" class="text-sm text-red-700">{{ error }}</p>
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
              :disabled="submitting"
              :aria-invalid="!!stockErrors[i.varianteId]"
              @input="changeQuantity(i.varianteId, $event.target.valueAsNumber)"
              @blur="$event.target.value = i.quantita"
            />
            <span class="w-20 text-right font-semibold">{{ money(i.prezzo * i.quantita) }}</span>
            <button class="btn-link !text-red-500" :disabled="submitting" @click="removeLine(i.varianteId)">✕</button>
          </div>
        </div>

        <fieldset :disabled="submitting" class="card space-y-4 p-4">
          <CustomerSelect />

          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label class="label">{{ $t('cart.paymentMethod') }}</label>
              <p v-if="cart.estero.value" class="field">{{ paymentLabel('stripe') }}</p>
              <select v-else v-model="metodo" class="field">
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
        </fieldset>

        <div class="card space-y-2 p-4 text-sm">
          <div class="flex justify-between"><span>{{ $t('cart.subtotal') }}</span><span>{{ money(cart.subtotal.value) }}</span></div>
          <div v-if="cart.estero.value && cart.misto.value" class="space-y-2">
            <div class="flex justify-between"><span>{{ $t('cart.shipping') }} · {{ $t('cart.groupReady') }}</span><span>{{ money(cart.shippingPronto.value) }}</span></div>
            <div class="flex justify-between"><span>{{ $t('cart.shipping') }} · {{ $t('cart.groupScheduled') }}</span><span>{{ money(cart.shippingProgrammato.value) }}</span></div>
          </div>
          <div v-else class="flex justify-between">
            <span>{{ $t('cart.shipping') }}{{ cart.misto.value ? $t('cart.readyOrder') : '' }}</span>
            <span v-if="shippingDaConcordare">{{ $t('cart.toBeAgreed') }}</span>
            <span v-else>{{ money(cart.shipping.value) }}</span>
          </div>
          <p class="-mt-1 text-xs text-zinc-400">
            <template v-if="cart.estero.value">
              {{ $t('cart.foreignRule', { fixed: money(cart.tariffa.value.fixed), threshold: money(cart.tariffa.value.threshold), perc: cart.tariffa.value.perc }) }}
              <template v-if="cart.programmato.value">{{ $t('cart.foreignNote') }}</template>
            </template>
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
          <template v-if="cart.estero.value && cart.programmato.value">
            <div class="flex justify-between font-semibold"><span>{{ $t('cart.payNow') }}</span><span>{{ money(cart.totalPronto.value) }}</span></div>
            <div class="flex justify-between"><span>{{ $t('cart.payLater') }}</span><span>{{ money(cart.totalProgrammato.value) }}</span></div>
          </template>
        </div>

        <p v-if="Object.keys(stockErrors).length" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">
          {{ $t('cart.stockChanged') }}
        </p>
        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

        <p v-if="pagaSubito" class="text-sm text-zinc-600">{{ $t('cart.reserveNotice') }}</p>
        <button class="btn-primary w-full" :disabled="!canSubmit || submitting" @click="conferma">
          {{ submitting ? $t('common.sending') : pagaSubito ? $t('cart.payAndConfirm') : $t('cart.confirm') }}
        </button>
      </template>
    </template>
  </div>
</template>
