<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Até quanto tempo antes do horário o cliente pode cancelar ou reagendar pelo link. 1440 = 24 horas.
        Schema::table('negocios', function (Blueprint $table) {
            $table->unsignedSmallInteger('prazo_alteracao_minutos')->default(1440)->after('intervalo_horarios_minutos');
        });

        // Token secreto do link de gerenciamento, enviado por e-mail ao cliente
        Schema::table('agendamentos', function (Blueprint $table) {
            $table->string('token', 64)->nullable()->after('status');
        });

        // Os agendamentos que já existem também ganham um link
        DB::table('agendamentos')->whereNull('token')->orderBy('id')->each(function (object $agendamento) {
            DB::table('agendamentos')->where('id', $agendamento->id)->update(['token' => Str::random(48)]);
        });

        Schema::table('agendamentos', function (Blueprint $table) {
            $table->string('token', 64)->nullable(false)->unique()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agendamentos', function (Blueprint $table) {
            $table->dropUnique(['token']);
            $table->dropColumn('token');
        });

        Schema::table('negocios', function (Blueprint $table) {
            $table->dropColumn('prazo_alteracao_minutos');
        });
    }
};
