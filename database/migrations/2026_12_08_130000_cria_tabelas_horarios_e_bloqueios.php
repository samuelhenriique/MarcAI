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
        // Semana de cada profissional. Um dia pode ter vários intervalos (manhã e tarde).
        Schema::create('horarios_atendimento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('negocio_id')->constrained('negocios')->cascadeOnDelete();
            $table->foreignId('profissional_id')->constrained('profissionais')->cascadeOnDelete();
            // 0 = domingo ... 6 = sábado (o mesmo número do Carbon)
            $table->unsignedTinyInteger('dia_semana');
            // Hora do relógio no fuso do negócio, como 09:00 (não é convertida para UTC)
            $table->time('inicio');
            $table->time('fim');
            $table->timestamp('criado_em')->nullable();
            $table->timestamp('atualizado_em')->nullable();

            $table->index(['profissional_id', 'dia_semana']);
        });

        // Folgas, feriados e outros períodos sem atendimento
        Schema::create('bloqueios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('negocio_id')->constrained('negocios')->cascadeOnDelete();
            // Vazio: vale para o negócio inteiro (feriado). Preenchido: só para o profissional (folga).
            $table->foreignId('profissional_id')->nullable()->constrained('profissionais')->cascadeOnDelete();
            // Em UTC. O fim é exclusivo: um dia inteiro vai de 00:00 até 00:00 do dia seguinte.
            $table->timestamp('inicio');
            $table->timestamp('fim');
            $table->string('motivo', 100)->nullable();
            $table->timestamp('criado_em')->nullable();
            $table->timestamp('atualizado_em')->nullable();

            $table->index(['negocio_id', 'fim']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bloqueios');
        Schema::dropIfExists('horarios_atendimento');
    }
};
