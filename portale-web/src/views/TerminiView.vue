<script setup>
import { useI18n } from 'vue-i18n'
import { COMPANY_NAME } from '@/lib/brand'

const { locale } = useI18n()
</script>

<template>
  <div class="mx-auto max-w-2xl p-4 py-8">
    <div class="card space-y-4 p-6 text-sm leading-relaxed text-zinc-700 sm:p-8">
      <RouterLink to="/" class="btn-link">{{ $t('common.backToPortal') }}</RouterLink>

      <!-- ===================== ENGLISH ===================== -->
      <template v-if="locale === 'en'">
        <h1 class="text-xl font-bold tracking-tight text-ink">Terms of use of the B2B portal</h1>
        <p class="text-xs text-zinc-500">{{ COMPANY_NAME }} B2B Portal — version 2026-12-11</p>
        <p class="rounded-lg bg-zinc-50 px-3 py-2 text-xs text-zinc-500">
          This English text is a courtesy translation of the Italian original. In case of any discrepancy, the Italian
          version prevails.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">1. Who it is for</h2>
        <p>
          The portal is reserved for professional operators (companies, sole traders, retailers) and their sales agents.
          It is not intended for consumers: private purchases are made through the dedicated online shop.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">2. Registration and approval</h2>
        <ul class="list-disc space-y-1 pl-5">
          <li>The data provided when registering must be truthful and kept up to date.</li>
          <li>
            Access is activated only after we have checked the data and documents, and we may accept or reject the
            request. Until it is approved you cannot log in.
          </li>
          <li>
            The account is personal and reserved for the registered company. Keep your credentials safe and do not share
            them with third parties: you are responsible for what happens with your access. If they are lost or used
            without authorisation, let us know immediately.
          </li>
        </ul>

        <h2 class="pt-2 text-base font-bold text-ink">3. Catalogue, prices and orders</h2>
        <ul class="list-disc space-y-1 pl-5">
          <li>
            The prices shown are those of the price list reserved for you, excluding VAT; VAT and shipping costs are shown
            in the cart before you confirm. For customers based outside Italy, VAT is applied according to the rules in
            force and international shipping is calculated separately for each order.
          </li>
          <li>
            Availability, prices and information may change: an order sent from the portal is a request that is taken on
            and confirmed by our sales office, which will contact you in case of changes.
          </li>
          <li>
            Ready-to-ship items and scheduled items are billed as separate orders. Customers based outside Italy pay
            by card only, at checkout for ready-to-ship items and when scheduled items become available.
            For customers in Italy, our sales office agrees shipping costs for scheduled orders with you.
          </li>
          <li>Payment, delivery and returns follow the commercial terms agreed with our company.</li>
        </ul>

        <h2 class="pt-2 text-base font-bold text-ink">4. Proper use</h2>
        <p>
          It is forbidden to use the portal for purposes other than the intended business ones, to try to access areas or
          data that are not yours, to systematically copy the catalogue, or to disclose price lists and confidential
          information to third parties.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">5. Suspension</h2>
        <p>
          We may suspend or close access in case of breach of these terms, untruthful data or missed payments.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">6. Privacy</h2>
        <p>
          The processing of personal data is described in the
          <RouterLink to="/privacy" class="underline">privacy notice</RouterLink>.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">7. Governing law</h2>
        <p>
          These terms are governed by Italian law. The <strong>Court of Naples</strong> has exclusive jurisdiction over any
          dispute.
        </p>

        <p class="text-xs text-zinc-500">CDM SRL · VAT no. 05325151214 · Via Boscofangone, Nola (NA), Italy</p>
      </template>

      <!-- ===================== ITALIANO ===================== -->
      <template v-else>
        <h1 class="text-xl font-bold tracking-tight text-ink">Condizioni d'uso del portale B2B</h1>
        <p class="text-xs text-zinc-500">Portale B2B {{ COMPANY_NAME }} — versione 2026-12-11</p>

        <h2 class="pt-2 text-base font-bold text-ink">1. A chi è rivolto</h2>
        <p>
          Il portale è riservato a operatori professionali (aziende, ditte individuali, rivenditori) e ai loro agenti di
          vendita. Non è destinato ai consumatori: per gli acquisti dei privati esiste il negozio online dedicato.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">2. Registrazione e approvazione</h2>
        <ul class="list-disc space-y-1 pl-5">
          <li>I dati forniti in registrazione devono essere veritieri e aggiornati.</li>
          <li>
            L'accesso viene attivato solo dopo la verifica dei dati e dei documenti da parte nostra, che può accettare o
            rifiutare la richiesta. Finché non è approvata non è possibile accedere.
          </li>
          <li>
            L'account è personale e riservato all'azienda registrata. Le credenziali vanno custodite con cura e non
            comunicate a terzi: sei responsabile di ciò che avviene con il tuo accesso. In caso di smarrimento o uso non
            autorizzato avvisaci subito.
          </li>
        </ul>

        <h2 class="pt-2 text-base font-bold text-ink">3. Catalogo, prezzi e ordini</h2>
        <ul class="list-disc space-y-1 pl-5">
          <li>
            I prezzi mostrati sono quelli del listino a te riservato, al netto di IVA; l'IVA e le spese di spedizione
            sono indicate nel carrello prima della conferma. Per i clienti con sede fuori dall'Italia l'IVA è applicata
            secondo le norme vigenti e la tariffa estera di spedizione si calcola per ciascun ordine.
          </li>
          <li>
            Disponibilità, prezzi e informazioni possono cambiare: l'ordine inviato dal portale è una richiesta che viene
            presa in carico e confermata dal nostro ufficio commerciale, che ti contatta in caso di variazioni.
          </li>
          <li>
            Pronto consegna e programmato generano ordini separati. I clienti con sede fuori dall’Italia pagano
            solo con carta, subito per il pronto e alla disponibilità per il programmato. Per i clienti italiani
            la spedizione del programmato si concorda con il nostro ufficio commerciale.
          </li>
          <li>Pagamento, consegna e resi seguono le condizioni commerciali concordate con la nostra azienda.</li>
        </ul>

        <h2 class="pt-2 text-base font-bold text-ink">4. Uso corretto</h2>
        <p>
          È vietato usare il portale per scopi diversi da quelli commerciali previsti, tentare di accedere ad aree o dati
          non propri, copiare in modo sistematico il catalogo o diffondere a terzi i listini e le informazioni riservate.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">5. Sospensione</h2>
        <p>
          Possiamo sospendere o chiudere l'accesso in caso di violazione di queste condizioni, di dati non veritieri o di
          mancati pagamenti.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">6. Privacy</h2>
        <p>
          Il trattamento dei dati personali è descritto nell'<RouterLink to="/privacy" class="underline"
            >informativa sulla privacy</RouterLink
          >.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">7. Legge applicabile</h2>
        <p>
          Le presenti condizioni sono regolate dalla legge italiana. Per ogni controversia è competente in via esclusiva il
          <strong>foro di Napoli</strong>.
        </p>

        <p class="text-xs text-zinc-500">CDM SRL · P.IVA 05325151214 · Via Boscofangone, Nola (NA)</p>
      </template>
    </div>
  </div>
</template>
