<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Exclusão lógica: o lançamento sai de listas, totais e saldos, mas fica guardado (consultável como "excluído").
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->softDeletes();
            $table->string('motivo_exclusao', 255)->nullable()->after('motivo_cancelamento');
            $table->foreignId('excluido_por')->nullable()->after('atualizado_por')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lancamentos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('excluido_por');
            $table->dropColumn(['motivo_exclusao', 'deleted_at']);
        });
    }
};
