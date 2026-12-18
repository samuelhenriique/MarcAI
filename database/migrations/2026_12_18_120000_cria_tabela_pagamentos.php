<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sinal opcional, em centavos; 0 = o serviço não cobra sinal
        Schema::table('servicos', function (Blueprint $table) {
            $table->unsignedInteger('sinal_centavos')->default(0)->after('preco_centavos');
        });

        // O sinal de um agendamento, pago pelo Mercado Pago (ver docs/regras-de-negocio.md, seção 12)
        Schema::create('pagamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agendamento_id')->unique()->constrained('agendamentos')->cascadeOnDelete();
            $table->unsignedInteger('valor_centavos');
            $table->string('status', 20)->default('aguardando')->index();
            // Até quando o horário fica reservado esperando o pagamento
            $table->timestamp('expira_em');
            $table->string('mp_preferencia_id')->nullable();
            $table->text('mp_link')->nullable();
            $table->string('mp_pagamento_id')->nullable()->index();
            $table->timestamp('pago_em')->nullable();
            $table->timestamp('reembolsado_em')->nullable();
            $table->timestamp('criado_em')->nullable();
            $table->timestamp('atualizado_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagamentos');

        Schema::table('servicos', function (Blueprint $table) {
            $table->dropColumn('sinal_centavos');
        });
    }
};
