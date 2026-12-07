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
        Schema::table('usuarios', function (Blueprint $table) {
            // Todo usuário do painel pertence a um negócio. Se o negócio for apagado, os usuários dele também são.
            $table->foreignId('negocio_id')->after('id')->constrained('negocios')->cascadeOnDelete();
            $table->string('papel', 20)->after('negocio_id')->default('dono');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('negocio_id');
            $table->dropColumn('papel');
        });
    }
};
