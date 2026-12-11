<script setup>
import { LANGS, currentLang, setLang } from '@/i18n'
import { api, TOKEN_KEY } from '@/lib/api'
import { useAuth } from '@/stores/auth'

const { state: auth } = useAuth()

async function choose(lang) {
  if (lang === currentLang()) return
  setLang(lang)
  // un cliente collegato: la lingua scelta diventa anche quella delle sue email (best effort)
  if (auth.user?.ruolo === 'cliente' && localStorage.getItem(TOKEN_KEY)) {
    api.put('/me/locale', { lingua: lang }).catch(() => {})
  }
}
</script>

<template>
  <div class="inline-flex items-center gap-0.5 rounded-full bg-dark-glass p-0.5 text-xs font-semibold" role="group" :aria-label="$t('lang.label')">
    <button
      v-for="l in LANGS"
      :key="l"
      type="button"
      class="rounded-full px-2.5 py-1 uppercase transition"
      :class="currentLang() === l ? 'bg-dark text-white' : 'text-zinc-500 hover:text-ink'"
      :aria-pressed="currentLang() === l"
      :title="$t('lang.' + l)"
      @click="choose(l)"
    >
      {{ l }}
    </button>
  </div>
</template>
