import { createI18n } from 'vue-i18n'
import it from './it'
import en from './en'

export const LANGS = ['it', 'en']
const KEY = 'lang'

/**
 * Lingua iniziale: quella scelta in precedenza (localStorage); se non c'è, italiano per i browser in italiano e
 * inglese per tutti gli altri. Dopo l'accesso, per i clienti vale quella salvata sul loro profilo (vedi stores/auth.js).
 */
function detect() {
  try {
    const saved = localStorage.getItem(KEY)
    if (LANGS.includes(saved)) return saved
  } catch {
    /* storage non disponibile */
  }
  const nav = String(navigator.language || 'it').slice(0, 2).toLowerCase()
  return nav === 'it' ? 'it' : 'en'
}

export const i18n = createI18n({
  legacy: false,
  locale: detect(),
  fallbackLocale: 'it',
  messages: { it, en },
})

if (typeof document !== 'undefined') document.documentElement.lang = i18n.global.locale.value

/** Traduzione fuori dai componenti (store, utility). */
export const t = (key, params) => i18n.global.t(key, params ?? {})
export const te = (key) => i18n.global.te(key)

/** Lingua corrente (reattiva: leggerla dentro un render fa ridisegnare il componente quando cambia). */
export const currentLang = () => i18n.global.locale.value

/** true se l'utente ha scelto una lingua a mano su questo dispositivo. */
export function hasSavedLang() {
  try {
    return LANGS.includes(localStorage.getItem(KEY))
  } catch {
    return false
  }
}

export function setLang(lang, { save = true } = {}) {
  if (!LANGS.includes(lang)) return
  i18n.global.locale.value = lang
  document.documentElement.lang = lang
  if (save) {
    try {
      localStorage.setItem(KEY, lang)
    } catch {
      /* non bloccante */
    }
  }
}
