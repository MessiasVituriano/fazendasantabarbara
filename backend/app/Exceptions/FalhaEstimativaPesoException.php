<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Falha definitiva de uma estimativa de peso (foto sem bovino, imagem ilegível, serviço não configurado...).
 * Não adianta tentar de novo com a mesma foto: o registro vai para FALHOU com esta mensagem, legível para o usuário.
 * Falhas passageiras (rede, serviço fora do ar) não usam esta exceção: o job tenta de novo.
 */
class FalhaEstimativaPesoException extends RuntimeException
{
    public function __construct(string $message, public readonly string $codigo = 'FALHA_ESTIMATIVA')
    {
        parent::__construct($message);
    }
}
