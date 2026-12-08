<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estimativas de peso por foto lateral. Ficam fora de `pesagens` de propósito: pesagem é sempre balança
 * (fonte oficial do GMD, da engorda e dos relatórios), e nenhuma consulta existente precisa filtrar origem.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estimativas_peso', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fazenda_id')->constrained('fazendas');
            $table->uuid('uuid')->unique(); // gerado no aparelho na captura: idempotência do envio offline
            $table->foreignId('animal_id')->constrained('animais')->cascadeOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('origem', 20)->default('FOTO_LATERAL');
            $table->string('status', 20)->default('PENDENTE');
            $table->timestamp('capturada_em');
            $table->string('caminho');
            $table->string('caminho_miniatura');
            $table->unsignedSmallInteger('largura');
            $table->unsignedSmallInteger('altura');
            $table->json('metadados_camera')->nullable();
            $table->decimal('peso_estimado_kg', 6, 2)->nullable();
            $table->decimal('confianca', 4, 3)->nullable(); // 0.000 a 1.000
            $table->string('versao_modelo', 60)->nullable();
            $table->json('avisos')->nullable();
            $table->string('motivo_falha')->nullable();
            $table->unsignedInteger('latencia_ms')->nullable();
            $table->timestamp('processada_em')->nullable();
            $table->timestamps();

            $table->index(['animal_id', 'capturada_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estimativas_peso');
    }
};
