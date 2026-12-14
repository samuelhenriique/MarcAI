<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // A conta Google que o usuário do painel conectou (uma por usuário)
        Schema::create('contas_google', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->unique()->constrained('usuarios')->cascadeOnDelete();
            $table->string('email');
            // Guardados criptografados (cast "encrypted" no model)
            $table->text('access_token');
            $table->text('refresh_token');
            $table->timestamp('expira_em');
            $table->string('calendario_id')->default('primary');
            $table->timestamp('criado_em')->nullable();
            $table->timestamp('atualizado_em')->nullable();
        });

        // O evento do Google que corresponde ao agendamento, e em qual conta ele está
        Schema::table('agendamentos', function (Blueprint $table) {
            $table->string('google_evento_id')->nullable()->after('presenca_confirmada_em');
            $table->foreignId('conta_google_id')->nullable()->after('google_evento_id')
                ->constrained('contas_google')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agendamentos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conta_google_id');
            $table->dropColumn('google_evento_id');
        });

        Schema::dropIfExists('contas_google');
    }
};
