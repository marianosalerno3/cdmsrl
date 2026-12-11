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
        <h1 class="text-xl font-bold tracking-tight text-ink">Privacy and cookie notice</h1>
        <p class="text-xs text-zinc-500">
          Notice pursuant to Articles 13 and 14 of Regulation (EU) 2016/679 (GDPR) — {{ COMPANY_NAME }} B2B Portal —
          version 2026-12-11
        </p>
        <p class="rounded-lg bg-zinc-50 px-3 py-2 text-xs text-zinc-500">
          This English text is a courtesy translation of the Italian original. In case of any discrepancy, the Italian
          version prevails.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">1. Data controller</h2>
        <p>
          The data controller is <strong>CDM SRL</strong>, with registered office in Via Boscofangone, Nola (NA), Italy,
          VAT no. <strong>05325151214</strong>. For any request about your data:
          <a href="mailto:info@oltretempo.it" class="underline">info@oltretempo.it</a>.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">2. What data we process</h2>
        <ul class="list-disc space-y-1 pl-5">
          <li>
            <strong>Company and contact person data:</strong> company name, VAT number, tax code or company registration
            number, PEC or SDI code (for Italian customers), registered office address, phone number, contact email.
          </li>
          <li>
            <strong>Documents</strong> you upload when registering (e.g. company registration certificate, identity
            document).
          </li>
          <li><strong>Login credentials:</strong> email and password (stored in encrypted form).</li>
          <li><strong>Order data:</strong> products, amounts, delivery addresses, payment method.</li>
          <li><strong>Technical usage data</strong> of the portal, needed for its operation and security.</li>
        </ul>
        <p>
          <strong>Customers entered by an agent or already present in our management system:</strong> for these
          customers we process the company and contact person data (company name, VAT number, contact details, addresses)
          that the agent or our management system have already provided to us in the course of the business
          relationship. This same notice applies to them; access to the portal remains subject to our approval.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">3. Why we process it and on what legal basis</h2>
        <ul class="list-disc space-y-1 pl-5">
          <li>
            <strong>Assessing your registration request, creating and managing your access</strong> and managing orders,
            deliveries and invoicing (pre-contractual measures and performance of a contract, Art. 6.1.b).
          </li>
          <li>
            <strong>Complying with legal obligations</strong> (tax and accounting) (Art. 6.1.c).
          </li>
          <li>
            <strong>Security of the portal</strong> and prevention of unauthorised access or abuse (legitimate interest,
            Art. 6.1.f).
          </li>
        </ul>
        <p>
          <strong>Commercial communications and reminders</strong> (for example a reminder if you leave a cart waiting):
          we only send them if you gave your consent when registering (Art. 6.1.a). You can withdraw it at any time from
          the link in every email; the emails needed for the service, such as order confirmations, will keep arriving.
          We do not use your data for any other marketing purpose without a separate consent.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">4. Who we share the data with</h2>
        <p>
          The data is processed by authorised staff and, only for the purposes stated, by suppliers acting as data
          processors: portal hosting (Hetzner Online GmbH, servers in the European Union), email delivery (Brevo), card
          payments (Stripe), our management system and IT and tax advisers. The sales agents assigned to you can see the
          data needed to follow your orders. The data is not disclosed.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">5. How long we keep it</h2>
        <p>
          For the whole duration of the business relationship and, afterwards, for the period required by law (for
          example 10 years for accounting documents). If your registration is not approved, the data and documents you
          sent are kept only for the time needed to handle the request and then deleted.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">6. Your rights</h2>
        <p>
          You can ask at any time for access to your data, rectification, erasure, restriction, portability, and object to
          the processing, by writing to
          <a href="mailto:info@oltretempo.it" class="underline">info@oltretempo.it</a>. You also have the right to lodge
          a complaint with the Italian Data Protection Authority (Garante per la protezione dei dati personali,
          garanteprivacy.it) or with the supervisory authority of your country of residence.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">7. Provision of data</h2>
        <p>
          The data marked as mandatory in the form is necessary to assess the request and activate access: without it
          the registration cannot be completed.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">8. Cookies and data stored in the browser</h2>
        <p>
          The portal uses <strong>only technical tools</strong>, necessary for it to work: for this reason we do not show
          a banner and your consent is not required (Article 122 of the Italian Privacy Code). We do not use profiling,
          advertising or statistics cookies, nor third-party tracking tools.
        </p>
        <ul class="list-disc space-y-1 pl-5">
          <li>
            <strong>Login session:</strong> a session identifier, stored in the browser, that keeps you logged in until
            you log out. It is deleted at logout.
          </li>
          <li>
            <strong>Browsing preferences:</strong> last selected customer, language and catalogue filters (search, line,
            category, season, package), stored in the browser only to reopen the portal as you left it. They stay on your
            device and are not sent to anyone.
          </li>
          <li>
            <strong>Card payment:</strong> if you choose the card you are taken to the secure Stripe page, which may use
            its own technical cookies for security and fraud prevention, according to
            <a href="https://stripe.com/privacy" class="underline" target="_blank" rel="noopener">Stripe's privacy policy</a>.
          </li>
        </ul>
        <p>
          The website fonts are hosted on our own servers, so visiting the site does not send your IP address to external
          services. You can delete the data stored by the browser at any time from its settings: you will only have to
          log in again.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">9. Updates</h2>
        <p>
          If this notice changes significantly we will let you know, and the version in force is always the one published
          on this page (shown at the top).
        </p>
      </template>

      <!-- ===================== ITALIANO ===================== -->
      <template v-else>
        <h1 class="text-xl font-bold tracking-tight text-ink">Informativa sulla privacy e sui cookie</h1>
        <p class="text-xs text-zinc-500">
          Informativa ai sensi degli artt. 13 e 14 del Regolamento UE 2016/679 (GDPR) — Portale B2B {{ COMPANY_NAME }} —
          versione 2026-12-11
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">1. Titolare del trattamento</h2>
        <p>
          Il titolare del trattamento è <strong>CDM SRL</strong>, con sede in Via Boscofangone, Nola (NA), P.IVA
          <strong>05325151214</strong>. Per qualsiasi richiesta sui tuoi dati:
          <a href="mailto:info@oltretempo.it" class="underline">info@oltretempo.it</a>.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">2. Quali dati trattiamo</h2>
        <ul class="list-disc space-y-1 pl-5">
          <li>
            <strong>Dati dell'azienda e del referente:</strong> ragione sociale, partita IVA, codice fiscale o numero di
            registro imprese, PEC o codice SDI (per i clienti italiani), indirizzo della sede, telefono, email del
            referente.
          </li>
          <li><strong>Documenti</strong> che carichi in registrazione (es. visura camerale, documento di identità).</li>
          <li><strong>Credenziali di accesso:</strong> email e password (conservata in forma cifrata).</li>
          <li><strong>Dati degli ordini:</strong> prodotti, importi, indirizzi di consegna, metodo di pagamento.</li>
          <li><strong>Dati tecnici di utilizzo</strong> del portale, necessari al funzionamento e alla sicurezza.</li>
        </ul>
        <p>
          <strong>Clienti inseriti da un agente o già presenti nel nostro gestionale:</strong> per questi clienti
          trattiamo i dati dell'azienda e del referente (ragione sociale, partita IVA, recapiti, indirizzi) che l'agente
          o il nostro gestionale ci hanno già fornito nell'ambito del rapporto commerciale. Vale per loro questa stessa
          informativa; l'accesso al portale resta comunque subordinato alla nostra approvazione.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">3. Perché li trattiamo e su quale base</h2>
        <ul class="list-disc space-y-1 pl-5">
          <li>
            <strong>Valutare la tua richiesta di registrazione, creare e gestire il tuo accesso</strong> e gestire gli
            ordini, le consegne e la fatturazione (esecuzione di misure precontrattuali e di un contratto, art. 6.1.b).
          </li>
          <li>
            <strong>Adempiere a obblighi di legge</strong> fiscali e contabili (art. 6.1.c).
          </li>
          <li>
            <strong>Sicurezza del portale</strong> e prevenzione di accessi non autorizzati o abusi (legittimo interesse,
            art. 6.1.f).
          </li>
        </ul>
        <p>
          <strong>Comunicazioni commerciali e promemoria</strong> (per esempio un promemoria se lasci un carrello in
          sospeso): le inviamo solo se hai dato il consenso in registrazione (art. 6.1.a). Puoi revocarlo in qualsiasi
          momento dal link presente in ogni email; le email necessarie al servizio, come le conferme degli ordini,
          continuano ad arrivare. Non utilizziamo i tuoi dati per altre finalità di marketing senza un consenso separato.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">4. A chi comunichiamo i dati</h2>
        <p>
          I dati sono trattati dal personale autorizzato e, per le sole finalità indicate, da fornitori che agiscono come
          responsabili del trattamento: hosting del portale (Hetzner Online GmbH, server nell'Unione Europea), invio delle
          email (Brevo), pagamenti con carta (Stripe), gestionale aziendale e consulenti informatici e fiscali. Agli agenti
          di vendita a te assegnati sono visibili i dati necessari a seguire i tuoi ordini. I dati non sono diffusi.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">5. Per quanto tempo li conserviamo</h2>
        <p>
          Per tutta la durata del rapporto commerciale e, dopo, per il tempo previsto dalla legge (ad esempio 10 anni per
          i documenti contabili). Se la registrazione non viene approvata, i dati e i documenti inviati vengono conservati
          solo per il tempo necessario a gestire la richiesta e poi cancellati.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">6. I tuoi diritti</h2>
        <p>
          Puoi chiedere in qualsiasi momento l'accesso ai dati, la rettifica, la cancellazione, la limitazione, la
          portabilità e opporti al trattamento, scrivendo a
          <a href="mailto:info@oltretempo.it" class="underline">info@oltretempo.it</a>. Hai inoltre diritto di proporre
          reclamo al Garante per la protezione dei dati personali (garanteprivacy.it) o all'autorità di controllo del
          tuo paese di residenza.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">7. Conferimento dei dati</h2>
        <p>
          I dati contrassegnati come obbligatori nel modulo sono necessari per valutare la richiesta e attivare
          l'accesso: senza di essi non è possibile completare la registrazione.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">8. Cookie e dati salvati nel browser</h2>
        <p>
          Il portale usa <strong>solo strumenti tecnici</strong>, necessari al funzionamento: per questo non mostriamo un
          banner e non serve il tuo consenso (art. 122 del Codice privacy). Non usiamo cookie di profilazione, di
          pubblicità o di statistica, né strumenti di terze parti per tracciarti.
        </p>
        <ul class="list-disc space-y-1 pl-5">
          <li>
            <strong>Sessione di accesso:</strong> un identificativo di sessione, salvato nel browser, che ti mantiene
            collegato finché non esci. Viene cancellato al logout.
          </li>
          <li>
            <strong>Preferenze di navigazione:</strong> ultimo cliente selezionato, lingua e filtri del catalogo
            (ricerca, linea, categoria, stagione, pacchetto), salvati nel browser solo per riaprirti il portale come
            l'avevi lasciato. Restano sul tuo dispositivo e non vengono inviati a nessuno.
          </li>
          <li>
            <strong>Pagamento con carta:</strong> se scegli la carta vieni portato sulla pagina sicura di Stripe, che può
            usare propri cookie tecnici per la sicurezza e la prevenzione delle frodi, secondo la
            <a href="https://stripe.com/it/privacy" class="underline" target="_blank" rel="noopener">informativa di Stripe</a>.
          </li>
        </ul>
        <p>
          I caratteri del sito sono ospitati sui nostri server, quindi la visita non invia il tuo indirizzo IP a servizi
          esterni. Puoi cancellare i dati salvati dal browser in qualsiasi momento dalle sue impostazioni: dovrai solo
          accedere di nuovo.
        </p>

        <h2 class="pt-2 text-base font-bold text-ink">9. Aggiornamenti</h2>
        <p>
          Se questa informativa cambia in modo rilevante ti avvisiamo, e la versione in vigore è sempre quella pubblicata
          in questa pagina (indicata in alto).
        </p>
      </template>
    </div>
  </div>
</template>
