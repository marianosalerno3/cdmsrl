import { currentLang } from '@/i18n'

// numeri e date nel formato della lingua scelta (it: 1.234,50 € · en: €1,234.50); la lingua si legge a ogni chiamata
// così, cambiandola, i componenti che usano queste funzioni si ridisegnano
const LOCALES = { it: 'it-IT', en: 'en-GB' }
const cache = new Map()

function fmt(kind, lang) {
  const key = `${kind}:${lang}`
  if (!cache.has(key)) {
    const loc = LOCALES[lang] ?? LOCALES.it
    cache.set(
      key,
      kind === 'eur'
        ? new Intl.NumberFormat(loc, { style: 'currency', currency: 'EUR' })
        : new Intl.DateTimeFormat(loc, { day: '2-digit', month: '2-digit', year: 'numeric' }),
    )
  }
  return cache.get(key)
}

export function money(value) {
  const n = Number(value ?? 0)
  return fmt('eur', currentLang()).format(Number.isFinite(n) ? n : 0)
}

// nomi dei listini come li usa l'azienda (l'API restituisce il codice interno: standard, plus5, plus10)
const LISTINI = { standard: 'OT', plus5: 'OT+5', plus10: 'OT+10' }

export function listinoLabel(value) {
  return LISTINI[value] ?? String(value ?? 'OT')
}

export function date(value) {
  if (!value) return '—'
  const d = value instanceof Date ? value : new Date(value)
  return Number.isNaN(d.getTime()) ? '—' : fmt('date', currentLang()).format(d)
}
