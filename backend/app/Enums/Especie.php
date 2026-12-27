<?php

namespace App\Enums;

enum Especie: string
{
    use Concerns;

    case BOVINO = 'BOVINO';
    case EQUINO = 'EQUINO';
    case SUINO = 'SUINO';

    public function label(): string
    {
        return match ($this) {
            self::BOVINO => 'Bovino',
            self::EQUINO => 'Equino',
            self::SUINO => 'Suíno',
        };
    }
}
