<?php

namespace App\Services;

/** Resposta do serviço de visão para uma foto lateral. */
final readonly class ResultadoEstimativaPeso
{
    /** @param  list<string>  $avisos */
    public function __construct(
        public float $pesoEstimadoKg,
        public float $confianca,
        public string $versaoModelo,
        public array $avisos,
        public int $latenciaMs,
    ) {}
}
