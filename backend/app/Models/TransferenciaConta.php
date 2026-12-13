<?php

namespace App\Models;

use App\Casts\Data;
use App\Models\Concerns\Auditavel;
use App\Models\Concerns\PertenceAFazenda;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Transferência de dinheiro entre duas contas da fazenda (ex.: do Banco do Brasil para o caixa).
 * Só muda onde o dinheiro está: sai do saldo da origem e entra no da destino, e o saldo total não se altera.
 * Não é receita, despesa, aporte nem retirada. Nada é excluído nem editado: cancela-se, e a trilha fica em historico_alteracoes.
 */
class TransferenciaConta extends Model
{
    use Auditavel, PertenceAFazenda;

    protected $table = 'transferencias_contas';

    protected $fillable = [
        'conta_origem_id', 'conta_destino_id', 'valor', 'data_transferencia', 'documento', 'observacoes',
        'cancelado_em', 'motivo_cancelamento', 'criado_por', 'atualizado_por',
    ];

    protected function casts(): array
    {
        return [
            'valor' => 'decimal:2',
            'data_transferencia' => Data::class,
            'cancelado_em' => 'datetime',
        ];
    }

    public function origem(): BelongsTo
    {
        return $this->belongsTo(ContaFinanceira::class, 'conta_origem_id');
    }

    public function destino(): BelongsTo
    {
        return $this->belongsTo(ContaFinanceira::class, 'conta_destino_id');
    }

    public function scopeValidas(Builder $query): void
    {
        $query->whereNull('cancelado_em');
    }

    /** Transferências que entram ou saem da conta. */
    public function scopeDaConta(Builder $query, int $contaId): void
    {
        $query->where(fn ($q) => $q->where('conta_origem_id', $contaId)->orWhere('conta_destino_id', $contaId));
    }
}
