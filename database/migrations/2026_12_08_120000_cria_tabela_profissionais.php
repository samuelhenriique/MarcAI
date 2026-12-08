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
        Schema::create('profissionais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('negocio_id')->constrained('negocios')->cascadeOnDelete();
            // Opcional: nem todo profissional entra no painel. Se a conta for excluída, o profissional continua.
            // Único: um usuário é no máximo um profissional.
            $table->foreignId('usuario_id')->nullable()->unique()->constrained('usuarios')->nullOnDelete();
            $table->string('nome', 100);
            // Caminho no disco "public", como "profissionais/abc.jpg"
            $table->string('foto_caminho')->nullable();
            // Profissional nunca é excluído, só desativado (os agendamentos antigos apontam para ele)
            $table->boolean('ativo')->default(true);
            $table->timestamp('criado_em')->nullable();
            $table->timestamp('atualizado_em')->nullable();

            $table->index(['negocio_id', 'ativo']);
        });

        // Quais serviços cada profissional faz
        Schema::create('profissional_servico', function (Blueprint $table) {
            $table->foreignId('profissional_id')->constrained('profissionais')->cascadeOnDelete();
            $table->foreignId('servico_id')->constrained('servicos')->cascadeOnDelete();

            $table->primary(['profissional_id', 'servico_id']);
            $table->index('servico_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('profissional_servico');
        Schema::dropIfExists('profissionais');
    }
};
