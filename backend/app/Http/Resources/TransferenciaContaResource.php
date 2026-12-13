<?php

namespace App\Http\Resources;

use App\Models\TransferenciaConta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TransferenciaConta */
class TransferenciaContaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conta_origem_id' => $this->conta_origem_id,
            'conta_origem' => $this->origem?->nome,
            'conta_destino_id' => $this->conta_destino_id,
            'conta_destino' => $this->destino?->nome,
            'valor' => (float) $this->valor,
            'data_transferencia' => $this->data_transferencia->toDateString(),
            'documento' => $this->documento,
            'observacoes' => $this->observacoes,
            'cancelado' => $this->cancelado_em !== null,
            'motivo_cancelamento' => $this->motivo_cancelamento,
        ];
    }
}
