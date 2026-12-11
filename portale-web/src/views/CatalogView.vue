<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { api, errorMessage } from '@/lib/api'
import { useConfig } from '@/stores/config'
import { useCustomer } from '@/stores/customer'
import { useAuth } from '@/stores/auth'
import { tCategory, tSeason, tPackage } from '@/i18n/dict'
import ProductCard from '@/components/ProductCard.vue'
import CustomerSelect from '@/components/CustomerSelect.vue'
import Spinner from '@/components/Spinner.vue'
import EmptyState from '@/components/EmptyState.vue'

const { filters, load: loadConfig, state: cfgState } = useConfig()
const { selected } = useCustomer()
const { isCliente } = useAuth()

const search = ref(localStorage.getItem('catalog_search') || '')
const line = ref(localStorage.getItem('catalog_line') || '')
const category = ref(localStorage.getItem('catalog_category') || '')
const season = ref(localStorage.getItem('catalog_season') || '')
const pack = ref(localStorage.getItem('catalog_package') || '')
const sort = ref(localStorage.getItem('catalog_sort') || '')
const page = ref(Number(localStorage.getItem('catalog_page')) || 1)

// i pacchetti sono per linea: scelta la linea, il menu mostra solo i suoi
const linePackages = computed(() => (line.value ? filters.packages_by_line?.[line.value] ?? [] : []))

const products = ref([])
const meta = ref({ current_page: 1, last_page: 1, total: 0 })
const loading = ref(false)
const error = ref('')

let debounce
watch(search, () => {
  clearTimeout(debounce)
  debounce = setTimeout(() => {
    page.value = 1
    fetch()
  }, 350)
})
// cambiando linea, un pacchetto scelto che non appartiene alla nuova linea va tolto (prima del nuovo caricamento)
watch(line, () => {
  if (pack.value && !linePackages.value.includes(pack.value)) pack.value = ''
})
watch([line, category, season, pack, sort], () => {
  page.value = 1
  fetch()
})
watch(() => selected.value?.id, () => fetch())

function persist() {
  localStorage.setItem('catalog_search', search.value)
  localStorage.setItem('catalog_line', line.value)
  localStorage.setItem('catalog_category', category.value)
  localStorage.setItem('catalog_season', season.value)
  localStorage.setItem('catalog_package', pack.value)
  localStorage.setItem('catalog_sort', sort.value)
  localStorage.setItem('catalog_page', String(page.value))
}

async function fetch() {
  if (!selected.value) {
    products.value = []
    return
  }
  loading.value = true
  error.value = ''
  persist()
  try {
    const { data } = await api.get('/products', {
      params: {
        search: search.value || undefined,
        line: line.value || undefined,
        category: category.value || undefined,
        season: season.value || undefined,
        package: pack.value || undefined,
        sort: sort.value || undefined,
        page: page.value,
        customer_id: selected.value.id,
      },
    })
    products.value = data.data ?? []
    meta.value = data.meta ?? meta.value
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    loading.value = false
  }
}

function goPage(p) {
  page.value = p
  fetch()
}

onMounted(async () => {
  if (!cfgState.loaded) {
    try {
      await loadConfig()
    } catch {
      /* ignore */
    }
  }
  // un pacchetto cancellato (o svuotato) non deve lasciare il catalogo vuoto per un filtro salvato nel browser
  if (pack.value && !linePackages.value.includes(pack.value)) pack.value = ''
  if (sort.value === 'pacchetto' && !filters.packages.length) sort.value = ''
  fetch()
})
</script>

<template>
  <div class="space-y-5">
    <h1 class="text-2xl font-bold tracking-tight">{{ $t('catalog.title') }}</h1>

    <div class="card space-y-4 p-4">
      <CustomerSelect />

      <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-4">
        <input v-model="search" class="field" :placeholder="$t('catalog.search')" />
        <select v-model="line" class="field">
          <option value="">{{ $t('catalog.allLines') }}</option>
          <option v-for="l in filters.lines" :key="l" :value="l">{{ l }}</option>
        </select>
        <select v-model="category" class="field">
          <option value="">{{ $t('catalog.allCategories') }}</option>
          <option v-for="c in filters.categories" :key="c" :value="c">{{ tCategory(c) }}</option>
        </select>
        <select v-model="season" class="field">
          <option value="">{{ $t('catalog.allSeasons') }}</option>
          <option v-for="s in filters.seasons" :key="s" :value="s">{{ tSeason(s) }}</option>
        </select>
        <!-- pacchetti creati da CDM: compaiono solo se ce n'è almeno uno con prodotti pubblicati -->
        <template v-if="filters.packages.length">
          <select v-model="pack" class="field" :disabled="!linePackages.length">
            <option value="">
              {{
                !line
                  ? $t('catalog.packagesPickLine')
                  : linePackages.length
                    ? $t('catalog.allPackages')
                    : $t('catalog.noPackagesForLine')
              }}
            </option>
            <option v-for="p in linePackages" :key="p" :value="p">{{ tPackage(p) }}</option>
          </select>
          <select v-model="sort" class="field">
            <option value="">{{ $t('catalog.sortCode') }}</option>
            <option value="pacchetto">{{ $t('catalog.sortPackage') }}</option>
          </select>
        </template>
      </div>
    </div>

    <Spinner v-if="!selected && isCliente" :label="$t('catalog.loadingCatalog')" />
    <EmptyState
      v-else-if="!selected"
      :title="$t('catalog.pickCustomer')"
      :subtitle="$t('catalog.pickCustomerHint')"
    />

    <template v-else>
      <Spinner v-if="loading" :label="$t('catalog.loadingProducts')" />
      <p v-else-if="error" class="text-sm text-red-600">{{ error }}</p>
      <EmptyState v-else-if="!products.length" :title="$t('catalog.noProducts')" />

      <div v-else class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
        <ProductCard v-for="p in products" :key="p.id" :product="p" />
      </div>

      <div v-if="meta.last_page > 1" class="flex items-center justify-center gap-2 pt-2">
        <button class="btn-ghost" :disabled="page <= 1" @click="goPage(page - 1)">{{ $t('catalog.prev') }}</button>
        <span class="text-sm text-zinc-500">{{ page }} / {{ meta.last_page }}</span>
        <button class="btn-ghost" :disabled="page >= meta.last_page" @click="goPage(page + 1)">
          {{ $t('catalog.next') }}
        </button>
      </div>
    </template>
  </div>
</template>
