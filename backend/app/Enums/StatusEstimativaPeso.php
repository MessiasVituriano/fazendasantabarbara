<?php

namespace App\Enums;

/** Andamento de uma estimativa de peso por foto no servidor (a fila do aparelho tem os estados anteriores ao envio). */
enum StatusEstimativaPeso: string
{
    use Concerns;

    case PENDENTE = 'PENDENTE';
    case PROCESSANDO = 'PROCESSANDO';
    case ESTIMADO = 'ESTIMADO';
    case FALHOU = 'FALHOU';

    public function label(): string
    {
        return match ($this) {
            self::PENDENTE => 'Na fila de processamento',
            self::PROCESSANDO => 'Processando',
            self::ESTIMADO => 'Estimado',
            self::FALHOU => 'Falhou',
        };
    }

    public function emAndamento(): bool
    {
        return $this === self::PENDENTE || $this === self::PROCESSANDO;
    }
}
