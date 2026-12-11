import axios from 'axios'
import { currentLang, t } from '@/i18n'

const TOKEN_KEY = 'token'

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api',
  withCredentials: true,
  headers: { Accept: 'application/json' },
})

// --- request: Bearer token da localStorage + lingua scelta (l'API risponde nella stessa lingua) ---
api.interceptors.request.use((config) => {
  const token = localStorage.getItem(TOKEN_KEY)
  if (token) config.headers.Authorization = `Bearer ${token}`
  config.headers['X-Locale'] = currentLang()
  return config
})

// --- response: 401 -> logout + redirect al login ---
let onUnauthorized = () => {}
export function setUnauthorizedHandler(fn) {
  onUnauthorized = fn
}

api.interceptors.response.use(
  (r) => r,
  (error) => {
    // 401 = token scaduto/revocato; 403 con code "account_inactive" = utente disattivato dopo il login
    // (il controllo sul testo, in italiano, resta per le risposte emesse da un server non ancora aggiornato)
    const data = error.response?.data
    const disattivato =
      error.response?.status === 403 &&
      (data?.code === 'account_inactive' || String(data?.message || '').startsWith('Account non attivo'))
    if (error.response?.status === 401 || disattivato) {
      localStorage.removeItem(TOKEN_KEY)
      localStorage.removeItem('user')
      onUnauthorized()
    }
    return Promise.reject(error)
  },
)

/** Estrae il messaggio d'errore leggibile da una risposta axios (formato Laravel, già nella lingua scelta). */
export function errorMessage(error, fallback = t('common.genericError')) {
  const data = error?.response?.data
  if (!data) return error?.message || fallback
  if (typeof data === 'string') return data
  if (data.message && !data.errors) return data.message
  if (data.errors) {
    const first = Object.values(data.errors)[0]
    return Array.isArray(first) ? first[0] : String(first)
  }
  return data.message || fallback
}

export { TOKEN_KEY }
