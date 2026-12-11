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
        // Quem agenda pela página pública, sem conta. Um registro por e-mail em cada negócio.
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('negocio_id')->constrained('negocios')->cascadeOnDelete();
            $table->string('nome', 100);
            // Sempre em minúsculas, para "Ana@Email.com" e "ana@email.com" serem o mesmo cliente
            $table->string('email');
            $table->string('telefone', 20);
            $table->timestamp('criado_em')->nullable();
            $table->timestamp('atualizado_em')->nullable();

            $table->unique(['negocio_id', 'email']);
        });

        // Todo agendamento é de um cliente. A tabela ainda não tem dados fora do ambiente local.
        Schema::table('agendamentos', function (Blueprint $table) {
            $table->foreignId('cliente_id')->after('servico_id')->constrained('clientes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agendamentos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cliente_id');
        });

        Schema::dropIfExists('clientes');
    }
};
