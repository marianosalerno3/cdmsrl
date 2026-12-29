<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordini_b2b', function (Blueprint $table) {
            $table->uuid('invio_id')->nullable();
            $table->char('invio_hash', 64)->nullable();
            $table->unique(['cliente_id', 'invio_id', 'programmato'], 'invio_per_tipo');
            $table->timestamp('pagamento_scade_at')->nullable()->index();
            $table->timestamp('email_backoffice_at')->nullable();
        });
        Schema::table('carrelli', function (Blueprint $table) {
            $table->uuid('invio_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('carrelli', fn (Blueprint $table) => $table->dropColumn('invio_id'));
        Schema::table('ordini_b2b', function (Blueprint $table) {
            $table->dropUnique('invio_per_tipo');
            $table->dropIndex(['pagamento_scade_at']);
            $table->dropColumn(['invio_id', 'invio_hash', 'pagamento_scade_at', 'email_backoffice_at']);
        });
    }
};
