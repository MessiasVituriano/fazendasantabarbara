<?php

namespace App\Enums;

enum CategoriaSuino: string
{
    use Concerns;

    case LEITAO = 'LEITAO';
    case LEITOA = 'LEITOA';
    case MARRA = 'MARRA';
    case PORCA = 'PORCA';
    case CACHACO = 'CACHACO';
    case TERMINACAO = 'TERMINACAO';

    public function label(): string
    {
        return match ($this) {
            self::LEITAO => 'Leitão',
            self::LEITOA => 'Leitoa',
            self::MARRA => 'Marrã',
            self::PORCA => 'Porca',
            self::CACHACO => 'Cachaço',
            self::TERMINACAO => 'Terminação',
        };
    }
}
