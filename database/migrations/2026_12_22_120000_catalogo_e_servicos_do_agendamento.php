<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('servicos', function (Blueprint $table) {
            $table->string('categoria', 60)->nullable();
            $table->boolean('destaque')->default(false);
            $table->json('componentes')->nullable();
        });
        Schema::table('agendamentos', fn (Blueprint $table) => $table->json('itens')->nullable());
    }

    public function down(): void
    {
        Schema::table('agendamentos', fn (Blueprint $table) => $table->dropColumn('itens'));
        Schema::table('servicos', fn (Blueprint $table) => $table->dropColumn(['categoria', 'destaque', 'componentes']));
    }
};
