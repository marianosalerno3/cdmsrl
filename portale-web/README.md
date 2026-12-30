# portale-web — SPA Agenti B2B (Vue 3 + Vite + Tailwind CSS v4)

Frontend del portale: gli agenti accedono, selezionano un cliente del proprio
portafoglio, navigano il catalogo per stagione, compongono l'ordine con la
matrice taglie/colori, scelgono il pagamento e inviano. Include resi/sostituzioni
e onboarding nuovi clienti.

Consuma l'API di [`../portale-api`](../portale-api) (Bearer token Sanctum).

## Stack

- **Vue 3** (`<script setup>`, Composition API) + **Vue Router** (history mode)
- **Vite 6**, **Tailwind CSS v4** (`@tailwindcss/vite`)
- **axios** con interceptor (Bearer da `localStorage`, 401 → login)
- Stato in composabili reattivi (`src/stores/`), nessun Pinia — persistenza in
  `localStorage` con le stesse chiavi dello stack di riferimento
  (`token`, `user`, `selectedCustomerId`, `cart_items`, `catalog_*`, `dash_*`)

## Setup

```bash
npm install
cp .env.example .env
npm run dev            # http://localhost:5173  (proxy /api -> http://127.0.0.1:8000)
```

Assicurati che `portale-api` sia in ascolto (`php artisan serve`).
Login di test (seed): `agente@example.com` / `password`.

Build di produzione:

```bash
npm run build          # -> dist/
```

In produzione servi `dist/` da Caddy/Nginx e imposta `VITE_API_BASE_URL` sul
dominio dell'API (es. `https://api.<brand>/api`).

## Struttura

```
src/
  main.js · App.vue · style.css
  lib/        api.js (axios) · format.js (money/date)
  router/     8 rotte + guardia auth
  stores/     auth · customer · cart · config
  components/ AppNav · ProductCard · CustomerSelect · SizeColorMatrix · Spinner · EmptyState
  views/      Login · RegisterB2B · Dashboard · Catalog · ProductDetail · Cart · AgentNewClient
```

## Rotte

| Path | Vista |
|---|---|
| `/login` · `/register-b2b` | pubbliche |
| `/dashboard` | Lordo dell’ordinato IVA inclusa, ordini paginati e filtro stagione |
| `/catalog` | catalogo per cliente/stagione/categoria, ricerca, paginazione |
| `/product/:id` | dettaglio + matrice taglie/colori |
| `/cart` | riepilogo, IVA, spedizione, pagamento, conferma (+ redirect Stripe) |
| `/agent/new-client` | proposta nuovo cliente |

## Note

- Il **carrello è vincolato al cliente selezionato**: cambiando cliente si svuota.
- Il calcolo **IVA 22% / spese spedizione / importo minimo** usa i valori di
  `GET /api/app-config`.
- L'immagine di presentazione della dashboard è `public/images/dashboard-hero.jpg`
  (foto del lookbook, già ridotta a 1600 px): per cambiarla basta sostituire il file.
- **Lingue (italiano e inglese)**: i testi stanno in `src/i18n/it.js` e `src/i18n/en.js` (stesse chiavi; nei testi non
  usare i caratteri `@` e `|`, che per vue-i18n hanno un significato speciale). Si usano con `$t('sezione.chiave')`.
  La lingua si sceglie con il selettore IT/EN, si salva nel browser (e, per i clienti, sul profilo) e viaggia verso
  l'API nell'header `X-Locale`. I dati che arrivano dal gestionale in italiano (categorie, colori, pacchetti) si
  traducono in `src/i18n/dict.js`; se una voce non c'è si vede il testo originale. Nomi e descrizioni dei prodotti non
  si traducono (vengono dall'ERP). I testi lunghi (privacy, condizioni) hanno un blocco per lingua dentro la vista.
- **Clienti di altri paesi**: in registrazione si sceglie il paese (elenco da `GET /api/countries`); per l'Italia restano
  PEC/SDI e provincia, per gli altri no. Un cliente estero ha IVA propria (`iva_perc`, decisa dal backoffice),
  spedizione calcolata per singolo ordine e solo pagamento con carta. Il pronto si paga alla conferma.
  Per il programmato il commerciale abilita il pagamento alla disponibilità e il cliente riceve il link al portale.
  Il carrello mostra le due cifre separatamente. Nessun minimo d'ordine.
