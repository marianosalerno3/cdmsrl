<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clienti di altri paesi:
 *  - lingua: it | en, per le email e i documenti destinati al cliente (la sceglie lui in registrazione o dal portale)
 *  - iva_perc: aliquota IVA applicata ai totali dei suoi ordini sul portale. Vuoto = aliquota standard (Configurazioni → Regole
 *    commerciali). Per i clienti con sede fuori dall'Italia la imposta il backoffice all'approvazione (22%, 0% reverse charge/export…).
 * La nazione (ISO 3166, 2 lettere) esiste già in anagrafica.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clienti', function (Blueprint $table) {
            $table->string('lingua', 2)->default('it')->after('nazione');
            $table->decimal('iva_perc', 5, 2)->nullable()->after('lingua');
            // fuori dall'Italia al posto della sigla di provincia c'è lo stato/regione ("Baden-Württemberg", "California"…)
            $table->string('provincia', 60)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('clienti', function (Blueprint $table) {
            $table->dropColumn(['lingua', 'iva_perc']);
            $table->string('provincia', 4)->nullable()->change();
        });
    }
};
