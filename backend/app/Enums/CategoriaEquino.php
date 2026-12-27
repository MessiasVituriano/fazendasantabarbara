<?php

namespace App\Enums;

enum CategoriaEquino: string
{
    use Concerns;

    case POTRO = 'POTRO';
    case POTRA = 'POTRA';
    case EGUA = 'EGUA';
    case GARANHAO = 'GARANHAO';
    case CASTRADO = 'CASTRADO';

    public function label(): string
    {
        return match ($this) {
            self::POTRO => 'Potro',
            self::POTRA => 'Potra',
            self::EGUA => 'Égua',
            self::GARANHAO => 'Garanhão',
            self::CASTRADO => 'Castrado',
        };
    }
}
