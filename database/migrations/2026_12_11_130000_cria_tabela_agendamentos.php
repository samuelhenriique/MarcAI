<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Versão mínima, para o cálculo de horários livres (#5). Os dados do cliente
        // e o link de gerenciamento entram com a página de agendamento (#6 e #7).
        Schema::create('agendamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('negocio_id')->constrained('negocios')->cascadeOnDelete();
            // Profissional e serviço nunca são excluídos, só desativados.
            $table->foreignId('profissional_id')->constrained('profissionais');
            $table->foreignId('servico_id')->constrained('servicos');
            // Em UTC. O fim é exclusivo: 09:00–09:30 e 09:30–10:00 não se sobrepõem.
            $table->timestamp('inicio');
            $table->timestamp('fim');
            // Ver App\Enums\StatusAgendamento. Só "cancelado" libera o horário.
            $table->string('status', 20)->default('pendente');
            $table->timestamp('criado_em')->nullable();
            $table->timestamp('atualizado_em')->nullable();

            $table->index(['profissional_id', 'inicio']);
            $table->index(['negocio_id', 'inicio']);
        });

        // Garantia no banco: dois agendamentos ativos do mesmo profissional nunca se sobrepõem,
        // nem se dois clientes confirmarem ao mesmo tempo. Só existe no PostgreSQL; os testes
        // usam SQLite e confiam na verificação feita pelo código.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
            DB::statement(<<<'SQL'
                ALTER TABLE agendamentos
                ADD CONSTRAINT agendamentos_sem_sobreposicao
                EXCLUDE USING gist (
                    profissional_id WITH =,
                    tsrange(inicio, fim, '[)') WITH &&
                )
                WHERE (status <> 'cancelado')
                SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agendamentos');
    }
};
