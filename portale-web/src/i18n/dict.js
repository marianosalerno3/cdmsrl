import { currentLang } from './index'

/*
 * I dati del catalogo (categorie, colori, nomi dei pacchetti…) arrivano dal gestionale in italiano. In inglese li
 * traduciamo qui quando conosciamo la voce; altrimenti si vede il testo originale. Il valore inviato all'API
 * resta sempre quello italiano: si traduce solo l'etichetta mostrata.
 */

const CATEGORIES = {
  ABITO: 'Dress',
  VESTITI: 'Dresses',
  ACCESSORI: 'Accessories',
  BORSA: 'Bag',
  CAMICIA: 'Shirt',
  CAMICIE: 'Blouses & shirts',
  CINTURA: 'Belt',
  COMPLETI: 'Co-ord sets',
  GIACCA: 'Jacket',
  GIACCHE: 'Jackets',
  'GIUBBOTTI-CAPPOTTI': 'Coats & jackets',
  GONNA: 'Skirt',
  GONNE: 'Skirts',
  MAGLIA: 'Knit top',
  MAGLIE: 'Knitwear',
  PANTALONE: 'Trousers',
  TUTE: 'Jumpsuits',
}

const SEASONS = { Programmato: 'Scheduled' }

const PACKAGES = {
  'VERDE E BLU': 'GREEN & BLUE',
  'NERO E PANNA': 'BLACK & CREAM',
  ROSSO: 'RED',
  'ROYAL E BLU': 'ROYAL & BLUE',
  TURCHESE: 'TURQUOISE',
  BEIGE: 'BEIGE',
  'BASICI A COLORI': 'COLOURED BASICS',
  'FANTASIE BLU': 'BLUE PRINTS',
  'FANTASIE TERRA E VERDE': 'EARTH & GREEN PRINTS',
  'FANTASIE VIVACI': 'VIVID PRINTS',
  'BIANCO E NERO': 'BLACK & WHITE',
  'BLU JEANS E CELESTE': 'BLUE, DENIM & LIGHT BLUE',
  'TERRA TINTA UNITA': 'EARTH TONES',
  'BIANCO ROSSO E NERO': 'WHITE, RED & BLACK',
}

const COLORS = {
  NERO: 'Black',
  BIANCO: 'White',
  ROSSO: 'Red',
  VERDE: 'Green',
  BLU: 'Blue',
  BLUE: 'Blue',
  ROYAL: 'Royal blue',
  CELESTE: 'Light blue',
  AZZURRO: 'Light blue',
  SKY: 'Sky blue',
  BEIGE: 'Beige',
  PANNA: 'Cream',
  CREMA: 'Cream',
  CHANTILLY: 'Chantilly',
  MORO: 'Brown',
  FANGO: 'Taupe',
  TABACCO: 'Tobacco',
  JEANS: 'Denim',
  'JEANS CHIARO': 'Light denim',
  TURCHESE: 'Turquoise',
  TIFFANY: 'Tiffany blue',
  ARANCIO: 'Orange',
  ORANGE: 'Orange',
  GIALLO: 'Yellow',
  FUXIA: 'Fuchsia',
  LIME: 'Lime',
  ORCHIDEA: 'Orchid',
  PESCA: 'Peach',
  SMERALDO: 'Emerald',
  CEDRO: 'Citron',
  AZALEA: 'Azalea',
  POLVERE: 'Powder pink',
  GINGER: 'Ginger',
  GLICINE: 'Wisteria',
  LEMON: 'Lemon',
  EGIZIO: 'Egyptian blue',
  CINABRO: 'Cinnabar',
  VANIGLIA: 'Vanilla',
  LAMPONE: 'Raspberry',
  FRAGOLA: 'Strawberry',
  MENTA: 'Mint',
  PLATINO: 'Platinum',
  COCCIO: 'Terracotta',
  BRUCIATO: 'Burnt orange',
  'VERDE MILITARE': 'Military green',
  'VERDE MIL.': 'Military green',
  MILITARE: 'Military green',
  FLOREALE: 'Floral',
}

const lookup = (map, value) => {
  if (value == null) return value
  const raw = String(value)
  return map[raw] ?? map[raw.toUpperCase().trim()] ?? raw
}

const isEn = () => currentLang() === 'en'

export const tCategory = (name) => (isEn() ? lookup(CATEGORIES, name) : name)
export const tSeason = (name) => (isEn() ? lookup(SEASONS, name) : name)
export const tPackage = (name) => (isEn() ? lookup(PACKAGES, name) : name)

/** "FANT.ROSSO" → "Red print", "BLU/CREMA" → "Blue/Cream"; le voci sconosciute restano come arrivano. */
export function tColor(name) {
  if (!isEn() || !name) return name
  return String(name)
    .split('/')
    .map((part) => {
      const p = part.replace(/\s+/g, ' ').trim()
      const m = p.toUpperCase().match(/^FANT\.?\s*(.*)$/)
      if (m) {
        const base = m[1] ? lookup(COLORS, m[1]) : ''
        return base ? (base === 'Floral' ? 'Floral print' : `${base} print`) : 'Print'
      }
      return lookup(COLORS, p)
    })
    .join('/')
}
