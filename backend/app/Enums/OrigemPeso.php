<?php

namespace App\Enums;

/**
 * De onde veio um peso. Só BALANCA é pesagem aferida (GMD, engorda, abate e relatórios);
 * FOTO_LATERAL é estimativa e nunca substitui nem entra nessas contas.
 */
enum OrigemPeso: string
{
    use Concerns;

    case BALANCA = 'BALANCA';
    case FOTO_LATERAL = 'FOTO_LATERAL';

    public function label(): string
    {
        return match ($this) {
            self::BALANCA => 'Balança',
            self::FOTO_LATERAL => 'Estimativa por foto',
        };
    }

    public function estimado(): bool
    {
        return $this !== self::BALANCA;
    }
}
