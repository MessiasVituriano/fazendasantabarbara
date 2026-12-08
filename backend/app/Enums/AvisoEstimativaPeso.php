<?php

namespace App\Enums;

/** Limitações da foto apontadas pelo serviço de visão computacional (o mesmo código vai na resposta dele). */
enum AvisoEstimativaPeso: string
{
    use Concerns;

    case DESFOCADA = 'DESFOCADA';
    case ESCURA = 'ESCURA';
    case SUPEREXPOSTA = 'SUPEREXPOSTA';
    case RESOLUCAO_BAIXA = 'RESOLUCAO_BAIXA';
    case ANIMAL_CORTADO = 'ANIMAL_CORTADO';
    case ANIMAL_PEQUENO = 'ANIMAL_PEQUENO';
    case ANGULO_OBLIQUO = 'ANGULO_OBLIQUO';
    case OCLUSAO_PARCIAL = 'OCLUSAO_PARCIAL';
    case VARIOS_ANIMAIS = 'VARIOS_ANIMAIS';
    case FORA_DA_FAIXA_DO_MODELO = 'FORA_DA_FAIXA_DO_MODELO';
    case PLACA_PEQUENA = 'PLACA_PEQUENA';
    case PLACA_INCLINADA = 'PLACA_INCLINADA';

    public function label(): string
    {
        return match ($this) {
            self::DESFOCADA => 'Foto tremida ou desfocada',
            self::ESCURA => 'Pouca luz',
            self::SUPEREXPOSTA => 'Luz forte demais (foto estourada)',
            self::RESOLUCAO_BAIXA => 'Resolução da foto baixa',
            self::ANIMAL_CORTADO => 'Parte do animal ficou fora da foto',
            self::ANIMAL_PEQUENO => 'Animal longe demais da câmera',
            self::ANGULO_OBLIQUO => 'Animal fora do ângulo lateral (de frente ou de traseira)',
            self::OCLUSAO_PARCIAL => 'Algo cobre parte do animal (cerca, pessoa, outro animal)',
            self::VARIOS_ANIMAIS => 'Mais de um animal na foto',
            self::FORA_DA_FAIXA_DO_MODELO => 'Peso fora da faixa em que o modelo foi validado',
            self::PLACA_PEQUENA => 'Placa de referência pequena na foto: chegue um pouco mais perto',
            self::PLACA_INCLINADA => 'Placa de referência vista de lado: fotografe de frente para a cerca',
        };
    }

    /**
     * Código e texto para exibição; códigos novos do serviço aparecem mesmo sem rótulo aqui.
     *
     * @return array{codigo: string, mensagem: string}
     */
    public static function descrever(string $codigo): array
    {
        return ['codigo' => $codigo, 'mensagem' => self::tryFrom($codigo)?->label() ?? "Limitação da foto: {$codigo}"];
    }
}
