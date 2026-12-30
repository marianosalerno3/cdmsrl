<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordini_b2b', fn (Blueprint $table) => $table->timestamp('pagamento_richiesto_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('ordini_b2b', fn (Blueprint $table) => $table->dropColumn('pagamento_richiesto_at'));
    }
};
