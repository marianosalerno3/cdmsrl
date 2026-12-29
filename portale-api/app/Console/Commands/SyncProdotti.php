<?php

namespace App\Console\Commands;

use App\Enums\Impegno;
use App\Enums\Linea;
use App\Models\OrdineRiga;
use App\Models\Categoria;
use App\Models\Colore;
use App\Models\Prodotto;
use App\Models\Collezione;
use App\Models\Stagione;
use App\Models\Taglia;
use App\Jobs\SyncProdottoEcommerce;
use App\Models\VarianteProdotto;
use App\Services\Channels\ChannelManager;
use App\Services\Erp\ErpManager;
use App\Services\ImpegniPronto;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Import prodotti/varianti/prezzi/giacenze da WinMino nel portale.
 * WinMino → portale → (poi) Shopify B2C.
 *
 * Importa SOLO ciò che CDM sceglie di portare sul portale: le selezioni LINEA:STAGIONE[:LISTINO]
 * di `config('winmino.import.selezioni')` (es. "CG:PE27:CLARAG" = Clara G, Primavera/Estate 2027,
 * prezzi dal listino CLARAG; senza listino si usa `winmino.import.listino_base`).
 * Gli articoli senza prezzo nel listino della loro selezione vengono esclusi.
 *
 * Campi WinMino verificati su risposte reali (GET, formato JSO):
 *  - GetArticoli:            CODICE, DESCRIZIONE, COMPOSIZIONE, CODLINEA, CODSTAGIONE,
 *                            CODGRUPPOMERCEOLOGICO, CODPACCHETTO, UM, DESCRIZIONEWEB
 *  - GetListiniPrezzi:       CODLISTINO, CODARTICOLO, PREZZO, SCONTO1, SCONTO2
 *  - GetBarcodeTaglieColori: CODARTICOLO, CODCOLORE, TAGLIA, BARCODE   (una riga per variante)
 *  - GetGiacenze:            CODDEPOSITO, CODARTICOLO, CODCOLORE, TAGLIA, ESISTENZA, IMPEGNATA
 * I codici articolo contengono "/": DataSnapClient li URL-encoda.
 */
class SyncProdotti extends Command
{
    protected $signature = 'sync:prodotti
        {--push : dopo l\'import accoda verso i canali e-commerce solo ciò che è cambiato (giacenze; prodotto completo se nuovo o con dati/prezzi cambiati)}
        {--dry-run : legge da WinMino e mostra cosa importerebbe, senza scrivere nel DB}
        {--limit= : limita a N articoli (per prove)}';

    protected $description = 'Import prodotti/varianti/prezzi/giacenze da WinMino (solo le selezioni configurate)';

    public function handle(ErpManager $erp, ImpegniPronto $impegni): int
    {
        // Anche un avvio manuale deve evitare di riscrivere dati precedenti a una riconciliazione.
        $lock = Cache::lock('winmino:import-prodotti', 3600);
        if (! $lock->get()) {
            $this->warn('Import prodotti già in corso.');

            return self::FAILURE;
        }

        try {
            return $this->importa($erp, $impegni);
        } finally {
            $lock->release();
        }
    }

    private function importa(ErpManager $erp, ImpegniPronto $impegni): int
    {
        ini_set('memory_limit', '1G');

        if (! $erp->isConfigured()) {
            $this->warn('Nessun ERP configurato (Configurazioni Sistema → ERP). Skip.');

            return self::SUCCESS;
        }

        $selezioni = $this->selezioni((string) config('winmino.import.listino_base'));
        if ($selezioni === []) {
            $this->warn('Nessuna selezione da importare (WINMINO_IMPORT_SELEZIONI, es. "CG:PE27"). Skip.');

            return self::SUCCESS;
        }

        $depositi = array_map('strtoupper', (array) config('winmino.import.depositi', []));
        $dry = (bool) $this->option('dry-run');
        $driver = $erp->driver();

        $this->info('Selezioni: '.implode(', ', array_map(fn ($s) => "{$s[0]}:{$s[1]} (listino {$s[2]})", $selezioni)).($dry ? ' · DRY-RUN' : ''));

        // 1. anagrafiche di supporto (nomi leggibili)
        $stagioni = $this->mappa($driver->getStagioni(), 'CODSTAGIONE', 'NOMESTAGIONE');
        $gruppi = $this->mappa($driver->getGruppiMerceologici(), 'CODICE', 'NOME');
        $pacchetti = $this->mappa($driver->getPacchetti(), 'CODICE', 'NOME');
        $coloriWm = collect($driver->getColori())->keyBy(fn ($r) => (string) $r['CODICE']);

        // 2. articoli delle selezioni (filtrati in fase di decodifica: GetArticoli ha ~25k righe)
        $set = collect($selezioni)->mapWithKeys(fn ($s) => ["{$s[0]}|{$s[1]}" => $s[2]])->all();
        $articoli = $driver->getArticoli(null, fn (array $r) => isset($set[($r['CODLINEA'] ?? '').'|'.($r['CODSTAGIONE'] ?? '')]));
        $this->info(count($articoli).' articoli nelle selezioni');

        // 3. prezzi: un listino per selezione (ogni articolo prende il prezzo del listino della sua selezione)
        $prezzi = [];
        foreach (array_unique(array_column($selezioni, 2)) as $listino) {
            foreach ($driver->getListiniPrezzi($listino) as $r) {
                if (($r['CODLISTINO'] ?? null) === $listino && ($r['PREZZO'] ?? 0) > 0) {
                    $prezzi[$listino][(string) $r['CODARTICOLO']] = round((float) $r['PREZZO'], 2);
                }
            }
        }

        foreach ($articoli as &$a) {
            $a['_LISTINO'] = $set[$a['CODLINEA'].'|'.$a['CODSTAGIONE']];
            $a['_PREZZO'] = $prezzi[$a['_LISTINO']][$a['CODICE']] ?? null;
        }
        unset($a);

        $conPrezzo = array_values(array_filter($articoli, fn ($a) => $a['_PREZZO'] !== null));
        $senzaPrezzo = array_values(array_filter($articoli, fn ($a) => $a['_PREZZO'] === null));
        if ($senzaPrezzo !== []) {
            $this->warn(count($senzaPrezzo).' articoli senza prezzo nel listino della loro selezione: ESCLUSI');
            $this->line('  '.collect($senzaPrezzo)->map(fn ($a) => "{$a['CODICE']} ({$a['_LISTINO']})")->implode(', '));
        }

        // prodotti eliminati dal pannello: non si reimportano (e il codice è ancora occupato dal soft delete)
        $eliminati = Prodotto::onlyTrashed()->pluck('codice')->flip()->all();
        if ($eliminati !== []) {
            $conPrezzo = array_values(array_filter($conPrezzo, fn ($a) => ! isset($eliminati[$a['CODICE']])));
        }

        if ($limit = (int) $this->option('limit')) {
            $conPrezzo = array_slice($conPrezzo, 0, $limit);
        }

        if ($dry) {
            $this->info(count($conPrezzo).' articoli verrebbero importati. Nessuna scrittura (dry-run).');

            return self::SUCCESS;
        }

        // 4. import per articolo: varianti (barcode) + giacenze
        $stat = ['prodotti' => 0, 'varianti' => 0, 'errori' => 0, 'senza_varianti' => 0, 'pezzi' => 0];
        $depositiVisti = [];
        $cambiGiacenza = [];   // id prodotto → true: è cambiata la giacenza di almeno una variante
        $cambiAnagrafica = []; // id prodotto → true: prodotto nuovo o con dati/prezzi cambiati
        $bar = $this->output->createProgressBar(count($conPrezzo));
        $bar->start();

        // Una conferma ricevuta durante la lettura delle giacenze vale dal giro successivo.
        $confermate = OrdineRiga::where('impegno', Impegno::InAttesa)->pluck('id')->flip()->all();
        foreach ($conPrezzo as $a) {
            $codice = (string) $a['CODICE'];

            try {
                $varianti = $driver->getBarcodeTaglieColori($codice);
                $giacenze = $this->giacenze($driver->getGiacenze($codice), $depositi, $depositiVisti);

                DB::transaction(function () use ($a, $codice, $varianti, $giacenze, $stagioni, $gruppi, $pacchetti, $coloriWm, $impegni, $confermate, &$stat, &$cambiGiacenza, &$cambiAnagrafica) {
                    $prodotto = Prodotto::updateOrCreate(['codice' => $codice], [
                        'nome' => $a['DESCRIZIONE'] ?? $codice,
                        'descrizione' => $a['DESCRIZIONEWEB'] ?? null,
                        'composizione' => isset($a['COMPOSIZIONE']) ? trim((string) $a['COMPOSIZIONE']) : null,
                        'pacchetto' => $pacchetti[$a['CODPACCHETTO'] ?? ''] ?? null,
                        'linea' => Linea::fromWinMino($a['CODLINEA'] ?? null),
                        'tipo' => 'variabile',
                        'unita' => $a['UM'] ?? null,
                        'categoria_id' => $this->categoriaId($gruppi[$a['CODGRUPPOMERCEOLOGICO'] ?? ''] ?? null),
                        'stagione_id' => $this->stagioneId($a['CODSTAGIONE'] ?? null, $stagioni),
                        'prezzo_base' => $a['_PREZZO'],
                        // 'attivo' NON toccato: è il flag "pubblica sul portale" gestito dal pannello
                    ]);

                    // ogni coppia stagione + linea diventa una collezione, in pronto consegna finché non la si segna programmata
                    if ($prodotto->stagione_id && $prodotto->linea) {
                        Collezione::firstOrCreate(['stagione_id' => $prodotto->stagione_id, 'linea' => $prodotto->linea->value]);
                    }

                    if ($prodotto->wasRecentlyCreated || $prodotto->wasChanged()) {
                        $cambiAnagrafica[$prodotto->id] = true;
                    }

                    if ($varianti === []) {
                        $stat['senza_varianti']++;
                    }

                    $perSku = collect($varianti)->keyBy(fn ($v) => (string) ($v['BARCODE'] ?? '')
                        ?: implode('|', [$codice, $v['CODCOLORE'] ?? '', $v['TAGLIA'] ?? '']));
                    $esistenti = VarianteProdotto::whereIn('sku', $perSku->keys()->map(fn ($sku) => (string) $sku))
                        ->orderBy('id')->lockForUpdate()->get()->keyBy('sku');
                    $riservati = $impegni->pezziRiservati($esistenti, $confermate);

                    foreach ($perSku as $sku => $v) {
                        $codColore = (string) ($v['CODCOLORE'] ?? '');
                        $taglia = (string) ($v['TAGLIA'] ?? '');
                        $variante = $esistenti->get($sku) ?? new VarianteProdotto(['sku' => (string) $sku]);
                        $netto = $giacenze[$codColore.'|'.$taglia] ?? 0; // WinMino omette gli esauriti
                        $qta = max(0, $netto - $riservati->get($variante->id, 0));
                        $variante->fill([
                            'prodotto_id' => $prodotto->id,
                            'colore_id' => $this->coloreId($codColore, $coloriWm),
                            'taglia_id' => $this->tagliaId($taglia),
                            'prezzo' => $a['_PREZZO'],
                            'quantita' => $qta,
                            'disponibile_winmino' => $netto,
                            'barcode' => $v['BARCODE'] ?? null,
                        ]);

                        if (! $variante->exists) {
                            $cambiAnagrafica[$prodotto->id] = true;
                        } else {
                            if ($variante->isDirty('quantita')) {
                                $cambiGiacenza[$prodotto->id] = true;
                            }
                            if ($variante->isDirty(['prezzo', 'colore_id', 'taglia_id'])) {
                                $cambiAnagrafica[$prodotto->id] = true;
                            }
                        }
                        VarianteProdotto::withoutEvents(fn () => $variante->save());

                        $stat['varianti']++;
                        $stat['pezzi'] += $qta;
                    }

                    $stat['prodotti']++;
                });
            } catch (\Throwable $e) {
                $stat['errori']++;
                $this->newLine();
                $this->error("{$codice}: ".strtok($e->getMessage(), "\n"));
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->table(['Prodotti', 'Varianti', 'Pezzi disponibili', 'Senza varianti', 'Errori'], [[
            $stat['prodotti'], $stat['varianti'], $stat['pezzi'], $stat['senza_varianti'], $stat['errori'],
        ]]);
        if ($depositiVisti !== []) {
            arsort($depositiVisti);
            $this->line('Depositi in GetGiacenze (disponibile = esistenza − impegnata): '
                .collect($depositiVisti)->map(fn ($q, $d) => "{$d}={$q}")->implode(', ')
                .($depositi ? ' · sommati: '.implode(',', $depositi) : ' · sommati: TUTTI'));
        }

        if ($this->option('push')) {
            $this->accodaPush($cambiGiacenza, $cambiAnagrafica);
        }

        return $stat['errori'] > 0 && $stat['prodotti'] === 0 ? self::FAILURE : self::SUCCESS;
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Verso gli e-commerce va solo ciò che è cambiato in questo import, e solo per i prodotti che
     * CDM ha già mandato su Shopify (con il pulsante "Invia a Shopify"): i nuovi non partono da soli.
     *  - dati/prezzi/varianti cambiati → push completo
     *  - solo la giacenza cambiata → push delle sole giacenze (molto più leggero)
     * La rete di sicurezza notturna (sync:giacenze) riallinea comunque le giacenze.
     *
     * @param  array<string,bool>  $cambiGiacenza
     * @param  array<string,bool>  $cambiAnagrafica
     */
    private function accodaPush(array $cambiGiacenza, array $cambiAnagrafica): void
    {
        if (app(ChannelManager::class)->enabled()->isEmpty()) {
            $this->warn('Nessun canale e-commerce abilitato: nessun push accodato.');

            return;
        }

        $completi = array_keys($cambiAnagrafica);
        $soloGiacenze = array_diff(array_keys($cambiGiacenza), $completi);

        $giaSuShopify = fn (array $ids) => Prodotto::where('attivo', true)
            ->whereNotNull('shopify_product_id')->whereIn('id', $ids)->pluck('id');

        $nCompleti = 0;
        foreach ($giaSuShopify($completi) as $id) {
            SyncProdottoEcommerce::dispatch($id, null, 'full');
            $nCompleti++;
        }
        $nGiacenze = 0;
        foreach ($giaSuShopify($soloGiacenze) as $id) {
            SyncProdottoEcommerce::dispatch($id, null, 'inventory');
            $nGiacenze++;
        }

        $this->info("Push accodato (solo prodotti già su Shopify): {$nCompleti} completi (dati o prezzi cambiati), {$nGiacenze} solo giacenze.");
    }

    /** @return list<array{0:string,1:string,2:string}> [linea, stagione, listino] */
    private function selezioni(string $listinoDefault): array
    {
        $out = [];
        foreach ((array) config('winmino.import.selezioni', []) as $s) {
            [$linea, $stagione, $listino] = array_pad(array_map('trim', explode(':', (string) $s, 3)), 3, '');
            if ($linea !== '' && $stagione !== '' && ($listino !== '' || $listinoDefault !== '')) {
                $out[] = [$linea, $stagione, $listino !== '' ? $listino : $listinoDefault];
            }
        }

        return $out;
    }

    /** @return array<string,string> */
    private function mappa(array $rows, string $chiave, string $valore): array
    {
        $m = [];
        foreach ($rows as $r) {
            if (isset($r[$chiave])) {
                $m[(string) $r[$chiave]] = (string) ($r[$valore] ?? $r[$chiave]);
            }
        }

        return $m;
    }

    /**
     * Giacenza netta per variante: somma (ESISTENZA − IMPEGNATA) sui depositi scelti, mai negativa.
     *
     * @param  list<string>  $depositi  vuoto = tutti
     * @param  array<string,int>  $visti  (in/out) totale per deposito, per il resoconto
     * @return array<string,int> "CODCOLORE|TAGLIA" → quantità
     */
    private function giacenze(array $rows, array $depositi, array &$visti): array
    {
        $out = [];
        foreach ($rows as $r) {
            if (! array_key_exists('ESISTENZA', $r) || ! array_key_exists('IMPEGNATA', $r)) {
                throw new \UnexpectedValueException('GetGiacenze: mancano esistenza o quantità impegnata.');
            }
            $dep = strtoupper((string) ($r['CODDEPOSITO'] ?? ''));
            $netto = (float) ($r['ESISTENZA'] ?? 0) - (float) ($r['IMPEGNATA'] ?? 0);
            $visti[$dep] = ($visti[$dep] ?? 0) + (int) round($netto);

            if ($depositi !== [] && ! in_array($dep, $depositi, true)) {
                continue;
            }
            $k = ($r['CODCOLORE'] ?? '').'|'.($r['TAGLIA'] ?? '');
            $out[$k] = ($out[$k] ?? 0) + $netto;
        }

        return array_map(fn ($q) => max(0, (int) floor($q)), $out);
    }

    private function categoriaId(?string $nome): ?string
    {
        return $nome ? Categoria::firstOrCreate(['nome' => $nome])->id : null;
    }

    private function stagioneId(?string $codice, array $nomi): ?string
    {
        if (! $codice) {
            return null;
        }
        $s = Stagione::firstOrCreate(['codice' => $codice], ['nome' => $nomi[$codice] ?? null, 'attiva' => true]);
        if ($s->nome === null && isset($nomi[$codice])) {
            $s->update(['nome' => $nomi[$codice]]);
        }

        return $s->id;
    }

    private function coloreId(string $codice, $coloriWm): ?string
    {
        if ($codice === '') {
            return null;
        }
        $wm = $coloriWm->get($codice);
        $nome = strtoupper((string) ($wm['NOME'] ?? $codice));
        $attrs = ['codice' => $codice];
        if (isset($wm['COLOREWEB']) && preg_match('/^#?[0-9A-Fa-f]{6}$/', (string) $wm['COLOREWEB'])) {
            $attrs['hex'] = '#'.strtoupper(ltrim((string) $wm['COLOREWEB'], '#'));
        }

        return Colore::updateOrCreate(['nome' => $nome], $attrs)->id;
    }

    private function tagliaId(string $nome): ?string
    {
        $nome = strtoupper(trim($nome));

        return $nome === '' ? null : Taglia::firstOrCreate(['nome' => $nome], ['codice' => $nome, 'ordine' => $this->ordineTaglia($nome)])->id;
    }

    /** Numeriche in ordine numerico (42, 44…), poi XS…XXL, poi taglia unica. */
    private function ordineTaglia(string $nome): int
    {
        if (is_numeric($nome)) {
            return (int) $nome;
        }

        return ['XXS' => 1000, 'XS' => 1001, 'S' => 1002, 'M' => 1003, 'L' => 1004, 'XL' => 1005, 'XXL' => 1006, 'XXXL' => 1007,
            'UNICA' => 2000, 'UN' => 2000, 'TU' => 2000][$nome] ?? 3000;
    }
}
