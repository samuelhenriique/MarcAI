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
        // Regras usadas no cálculo dos horários livres (#5). Cada negócio ajusta as suas.
        Schema::table('negocios', function (Blueprint $table) {
            // Quanto tempo antes, no mínimo, o cliente pode agendar. 120 = 2 horas.
            $table->unsignedSmallInteger('antecedencia_minima_minutos')->default(120)->after('fuso_horario');
            // Até quantos dias à frente o cliente pode agendar (hoje + N dias).
            $table->unsignedSmallInteger('limite_dias_futuro')->default(60)->after('antecedencia_minima_minutos');
            // De quanto em quanto tempo os horários são oferecidos: 09:00, 09:15, 09:30...
            $table->unsignedSmallInteger('intervalo_horarios_minutos')->default(15)->after('limite_dias_futuro');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('negocios', function (Blueprint $table) {
            $table->dropColumn(['antecedencia_minima_minutos', 'limite_dias_futuro', 'intervalo_horarios_minutos']);
        });
    }
};
