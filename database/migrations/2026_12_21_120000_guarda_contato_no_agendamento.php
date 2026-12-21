<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nome e telefone informados em cada agendamento. Quem agenda pela página pública não
     * comprova o e-mail, então o que digita fica no agendamento e não muda o cadastro do cliente.
     */
    public function up(): void
    {
        Schema::table('agendamentos', function (Blueprint $table) {
            $table->string('nome_cliente', 100)->nullable()->after('cliente_id');
            $table->string('telefone_cliente', 20)->nullable()->after('nome_cliente');
        });

        DB::table('agendamentos')->update([
            'nome_cliente' => DB::raw('(select nome from clientes where clientes.id = agendamentos.cliente_id)'),
            'telefone_cliente' => DB::raw('(select telefone from clientes where clientes.id = agendamentos.cliente_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('agendamentos', function (Blueprint $table) {
            $table->dropColumn(['nome_cliente', 'telefone_cliente']);
        });
    }
};
