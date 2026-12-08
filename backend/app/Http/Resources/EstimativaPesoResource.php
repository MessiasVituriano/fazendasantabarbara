<?php

namespace App\Http\Resources;

use App\Enums\AvisoEstimativaPeso;
use App\Models\EstimativaPeso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Estimativa de peso por foto. `estimado: true` e `origem: FOTO_LATERAL` sempre: o front mostra como
 * estimativa, nunca como pesagem de balança.
 *
 * @mixin EstimativaPeso
 */
class EstimativaPesoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'animal_id' => $this->animal_id,
            'origem' => $this->origem->value,
            'origem_label' => $this->origem->label(),
            'estimado' => $this->origem->estimado(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'capturada_em' => $this->capturada_em->toIso8601String(),
            'peso_estimado_kg' => $this->peso_estimado_kg === null ? null : (float) $this->peso_estimado_kg,
            'confianca' => $this->confianca === null ? null : (float) $this->confianca,
            'nivel_confianca' => $this->nivelConfianca(),
            'versao_modelo' => $this->versao_modelo,
            'ficticia' => $this->ficticia(),
            'avisos' => array_map(AvisoEstimativaPeso::descrever(...), $this->avisos ?? []),
            'motivo_falha' => $this->motivo_falha,
            'processada_em' => $this->processada_em?->toIso8601String(),
            'imagem_url' => $this->urlImagem(),
            'miniatura_url' => $this->urlMiniatura(),
            'created_at' => $this->created_at,
        ];
    }
}
