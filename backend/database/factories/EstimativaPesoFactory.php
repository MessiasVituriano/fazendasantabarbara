<?php

namespace Database\Factories;

use App\Models\Animal;
use App\Models\EstimativaPeso;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<EstimativaPeso> */
class EstimativaPesoFactory extends Factory
{
    protected $model = EstimativaPeso::class;

    public function definition(): array
    {
        $nome = Str::uuid();

        return [
            'uuid' => (string) Str::uuid(),
            'animal_id' => Animal::factory(),
            'capturada_em' => now()->subHour(),
            'caminho' => "estimativas/{$nome}.webp",
            'caminho_miniatura' => "estimativas/{$nome}_mini.webp",
            'largura' => 1600,
            'altura' => 1200,
        ];
    }

    public function estimada(float $pesoKg = 412.5, float $confianca = 0.72): static
    {
        return $this->state([
            'status' => 'ESTIMADO',
            'peso_estimado_kg' => $pesoKg,
            'confianca' => $confianca,
            'versao_modelo' => 'lateral-linear-teste',
            'avisos' => [],
            'latencia_ms' => 350,
            'processada_em' => now(),
        ]);
    }

    public function falhou(string $motivo = 'Nenhum bovino encontrado na foto.'): static
    {
        return $this->state(['status' => 'FALHOU', 'motivo_falha' => $motivo, 'processada_em' => now()]);
    }
}
