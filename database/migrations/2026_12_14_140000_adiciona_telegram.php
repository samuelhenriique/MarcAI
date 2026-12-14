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
        // O chat do Telegram do cliente, depois que ele toca em "Iniciar" no bot
        Schema::table('clientes', function (Blueprint $table) {
            $table->string('telegram_chat_id', 32)->nullable()->after('telefone');
            $table->timestamp('telegram_vinculado_em')->nullable()->after('telegram_chat_id');
            $table->index('telegram_chat_id');
        });

        // Controle dos lembretes (para não repetir) e da presença confirmada pelo bot
        Schema::table('agendamentos', function (Blueprint $table) {
            $table->timestamp('lembrete_24h_enviado_em')->nullable()->after('token');
            $table->timestamp('lembrete_2h_enviado_em')->nullable()->after('lembrete_24h_enviado_em');
            $table->timestamp('presenca_confirmada_em')->nullable()->after('lembrete_2h_enviado_em');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agendamentos', function (Blueprint $table) {
            $table->dropColumn(['lembrete_24h_enviado_em', 'lembrete_2h_enviado_em', 'presenca_confirmada_em']);
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->dropIndex(['telegram_chat_id']);
            $table->dropColumn(['telegram_chat_id', 'telegram_vinculado_em']);
        });
    }
};
