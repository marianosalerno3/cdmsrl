<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('variante_prodotti', function (Blueprint $table) {
            $table->unsignedInteger('disponibile_winmino')->nullable();
        });
        Schema::table('ordini_b2b', function (Blueprint $table) {
            $table->string('documento_impegno', 80)->nullable();
            $table->timestamp('impegno_registrato_at')->nullable();
        });
        Schema::table('ordine_righe', function (Blueprint $table) {
            // Null per programmati e storico: non possiamo dedurre quali ordini siano già in WinMino.
            $table->string('impegno', 16)->nullable();
            $table->index(['impegno', 'variante_prodotto_id'], 'impegni_per_variante');
        });
    }

    public function down(): void
    {
        Schema::table('ordine_righe', function (Blueprint $table) {
            $table->dropIndex('impegni_per_variante');
            $table->dropColumn('impegno');
        });
        Schema::table('ordini_b2b', function (Blueprint $table) {
            $table->dropColumn(['documento_impegno', 'impegno_registrato_at']);
        });
        Schema::table('variante_prodotti', function (Blueprint $table) {
            $table->dropColumn('disponibile_winmino');
        });
    }
};
