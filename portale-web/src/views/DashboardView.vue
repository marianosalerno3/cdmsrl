<script setup>
import { ref, onMounted, computed } from 'vue'
import { api, errorMessage } from '@/lib/api'
import { useAuth } from '@/stores/auth'
import { useConfig } from '@/stores/config'
import { useCustomer } from '@/stores/customer'
import { money, date, listinoLabel } from '@/lib/format'
import { te } from '@/i18n'
import Spinner from '@/components/Spinner.vue'
import EmptyState from '@/components/EmptyState.vue'

const { state: auth, isCliente } = useAuth()
const { config } = useConfig()
const { state: customerState, load: loadCustomers } = useCustomer()

const loading = ref(true)
const error = ref('')
const orders = ref([])
const seasons = ref([])
const season = ref(localStorage.getItem('dash_season') || '')

// asset del brand serviti da public/ — path stringa per non farli risolvere da Vite
const heroImage = '/images/dashboard-hero.jpg'

const monthlyOrders = computed(() => {
  const now = new Date()
  return orders.value.filter((o) => {
    const d = new Date(o.data_ordine)
    return d.getMonth() === now.getMonth() && d.getFullYear() === now.getFullYear()
  }).length
})

// stato dell'ordine nella lingua scelta; uno stato nuovo, non ancora tradotto, si vede com'è
const statusKey = (s) => `status.${String(s || '')}`
const hasStatus = (s) => te(statusKey(s))

async function loadOrders() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/agent/orders', { params: { season: season.value || undefined } })
    orders.value = data.data ?? data ?? []
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    loading.value = false
  }
}

function onSeason() {
  localStorage.setItem('dash_season', season.value)
  loadOrders()
}

onMounted(async () => {
  loadCustomers()
  try {
    const { data } = await api.get('/agent/seasons')
    seasons.value = data.data ?? data ?? []
  } catch {
    /* opzionale */
  }
  await loadOrders()
})
</script>

<template>
  <div class="space-y-6">
    <div class="relative flex min-h-[220px] items-center overflow-hidden rounded-2xl bg-dark text-white sm:min-h-[280px]">
      <!-- foto del lookbook: a tutta larghezza su mobile (scurita), a destra con sfumatura sul fondo scuro da tablet in su -->
      <img
        :src="heroImage"
        alt=""
        aria-hidden="true"
        class="absolute inset-y-0 right-0 h-full w-full object-cover object-[center_18%] sm:w-[62%]"
      />
      <div class="absolute inset-0 bg-dark/60 sm:hidden"></div>
      <div class="absolute inset-y-0 right-0 hidden w-[62%] bg-gradient-to-r from-dark via-dark/30 to-transparent sm:block"></div>
      <div class="relative p-6 sm:p-10">
        <p class="text-sm text-white/70">{{ $t('dashboard.welcome') }}</p>
        <h1 class="text-2xl font-bold tracking-tight">
          {{ auth.user?.nome || (isCliente ? $t('nav.roleClient') : $t('nav.roleAgent')) }}
        </h1>
        <p v-if="!isCliente" class="mt-1 text-sm text-white/70">
          {{ $t('dashboard.agentCode') }} {{ auth.user?.codice_agente }}
        </p>
        <p v-else class="mt-1 text-sm text-white/70">{{ $t('dashboard.clientArea') }}</p>
      </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
      <div class="card p-5">
        <p class="text-sm text-zinc-500">{{ $t('dashboard.monthlyOrders') }}</p>
        <p class="mt-1 text-3xl font-bold">{{ monthlyOrders }}</p>
        <p class="text-xs text-zinc-400">{{ $t('dashboard.currentMonth') }}</p>
      </div>
      <div v-if="!isCliente" class="card p-5">
        <p class="text-sm text-zinc-500">{{ $t('dashboard.portfolio') }}</p>
        <p class="mt-1 text-3xl font-bold">{{ customerState.list.length }}</p>
        <RouterLink to="/agent/new-client" class="btn-link">{{ $t('dashboard.newClient') }}</RouterLink>
      </div>
      <div v-else class="card p-5">
        <p class="text-sm text-zinc-500">{{ $t('dashboard.yourPriceList') }}</p>
        <p class="mt-1 text-3xl font-bold">{{ listinoLabel(auth.user?.listino_default) }}</p>
        <RouterLink to="/catalog" class="btn-link">{{ $t('dashboard.goCatalog') }}</RouterLink>
      </div>
      <div class="card p-5">
        <p class="text-xs uppercase tracking-wide text-zinc-400">{{ $t('dashboard.minOrder') }}</p>
        <p class="mt-1 text-3xl font-bold">{{ money(config.importo_minimo_ordine) }}</p>
      </div>
    </div>

    <div class="card">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 p-4">
        <h2 class="text-lg font-bold">{{ $t('dashboard.yourOrders') }}</h2>
        <select v-model="season" class="field !w-auto" @change="onSeason">
          <option value="">{{ $t('dashboard.allSeasons') }}</option>
          <option v-for="s in seasons" :key="s.codice" :value="s.codice">
            {{ s.codice }}<template v-if="s.nome"> — {{ s.nome }}</template>
          </option>
        </select>
      </div>

      <Spinner v-if="loading" :label="$t('dashboard.loadingOrders')" />
      <p v-else-if="error" class="p-6 text-sm text-red-600">{{ error }}</p>
      <EmptyState
        v-else-if="!orders.length"
        :title="$t('dashboard.noOrders')"
        :subtitle="$t('dashboard.noOrdersHint')"
        class="m-4"
      />
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[560px] text-sm">
          <thead>
            <tr class="text-left text-xs uppercase tracking-wide text-zinc-400">
              <th class="p-3">{{ $t('dashboard.thNumber') }}</th>
              <th class="p-3">{{ $t('dashboard.thCustomer') }}</th>
              <th class="p-3">{{ $t('dashboard.thStatus') }}</th>
              <th class="p-3 text-right">{{ $t('dashboard.thTotal') }}</th>
              <th class="p-3">{{ $t('dashboard.thDate') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="o in orders" :key="o.id" class="border-t border-zinc-50">
              <td class="p-3 font-medium">{{ o.numero }}</td>
              <td class="p-3">{{ o.cliente_nome || o.cliente?.ragione_sociale || '—' }}</td>
              <td class="p-3">
                <RouterLink
                  v-if="o.metodo_pagamento === 'stripe' && !o.pagato_at && o.stato === 'ricevuto' && o.pagamento_scade_at"
                  class="btn-link"
                  :to="{ name: 'cart', query: { stripe: 'resume', order: o.id } }"
                >{{ $t('cart.resumePayment') }}</RouterLink>
                <span v-else class="rounded-full bg-dark-glass px-2 py-0.5 text-xs font-medium capitalize">
                  {{ hasStatus(o.stato) ? $t(statusKey(o.stato)) : (o.stato || '').replaceAll('_', ' ') }}
                </span>
              </td>
              <td class="p-3 text-right font-semibold">{{ money(o.totale) }}</td>
              <td class="p-3 text-zinc-500">{{ date(o.data_ordine) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
