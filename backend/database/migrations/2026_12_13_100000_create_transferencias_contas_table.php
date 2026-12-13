<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Transferência entre contas da própria fazenda: muda onde o dinheiro está, não quanto há.
        // Tira do saldo da origem e põe no da destino; não é receita, despesa, aporte nem retirada.
        Schema::create('transferencias_contas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fazenda_id')->constrained('fazendas')->restrictOnDelete();
            $table->foreignId('conta_origem_id')->constrained('contas_financeiras')->restrictOnDelete();
            $table->foreignId('conta_destino_id')->constrained('contas_financeiras')->restrictOnDelete();
            $table->decimal('valor', 14, 2);
            $table->date('data_transferencia');
            $table->string('documento', 60)->nullable();
            $table->text('observacoes')->nullable();
            $table->timestamp('cancelado_em')->nullable();
            $table->string('motivo_cancelamento', 255)->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('atualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['fazenda_id', 'data_transferencia']);
            $table->index(['conta_origem_id', 'data_transferencia']);
            $table->index(['conta_destino_id', 'data_transferencia']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transferencias_contas');
    }
};
