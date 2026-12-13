<?php

namespace App\Models;

use App\Casts\Data;
use App\Enums\SituacaoLancamento;
use App\Enums\TipoContaFinanceira;
use App\Models\Concerns\Auditavel;
use App\Models\Concerns\PertenceAFazenda;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContaFinanceira extends Model
{
    use Auditavel, HasFactory, PertenceAFazenda;

    protected $table = 'contas_financeiras';

    protected $fillable = ['nome', 'tipo', 'saldo_inicial', 'data_saldo_inicial', 'ativa'];

    protected $attributes = ['ativa' => true, 'saldo_inicial' => 0];

    protected function casts(): array
    {
        return [
            'tipo' => TipoContaFinanceira::class,
            'saldo_inicial' => 'decimal:2',
            'data_saldo_inicial' => Data::class,
            'ativa' => 'boolean',
        ];
    }

    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class);
    }

    public function movimentosCapital(): HasMany
    {
        return $this->hasMany(MovimentoCapital::class);
    }

    /** Transferências que entram ou saem desta conta. */
    public function transferencias(): Builder
    {
        return TransferenciaConta::query()->daConta($this->id);
    }

    /**
     * Saldo de cada conta até a data (inclusive): saldo inicial + recebido − pago + aportes − retiradas
     * + transferências recebidas − transferências enviadas.
     * Só entra o que foi efetivamente pago (situação PAGO); previsões nunca alteram saldo.
     *
     * @return array<int, float> [conta_id => saldo]
     */
    public static function saldos(?string $ate = null): array
    {
        $movimento = Lancamento::query()
            ->where('situacao', SituacaoLancamento::PAGO->value)
            ->when($ate, fn ($q) => $q->where('data_pagamento', '<=', $ate))
            ->groupBy('conta_financeira_id')
            ->selectRaw("conta_financeira_id, SUM(CASE WHEN tipo = 'RECEITA' THEN valor_pago ELSE -valor_pago END) AS liquido")
            ->pluck('liquido', 'conta_financeira_id');

        $capital = MovimentoCapital::query()
            ->whereNull('cancelado_em')
            ->when($ate, fn ($q) => $q->where('data_movimento', '<=', $ate))
            ->groupBy('conta_financeira_id')
            ->selectRaw("conta_financeira_id, SUM(CASE WHEN tipo = 'APORTE' THEN valor ELSE -valor END) AS liquido")
            ->pluck('liquido', 'conta_financeira_id');

        $transferencias = TransferenciaConta::query()
            ->whereNull('cancelado_em')
            ->when($ate, fn ($q) => $q->where('data_transferencia', '<=', $ate));
        $recebido = (clone $transferencias)->groupBy('conta_destino_id')->selectRaw('conta_destino_id, SUM(valor) AS total')->pluck('total', 'conta_destino_id');
        $enviado = $transferencias->groupBy('conta_origem_id')->selectRaw('conta_origem_id, SUM(valor) AS total')->pluck('total', 'conta_origem_id');

        return self::query()
            ->when($ate, fn ($q) => $q->where('data_saldo_inicial', '<=', $ate))
            ->get(['id', 'saldo_inicial'])
            ->mapWithKeys(fn ($c) => [$c->id => round((float) $c->saldo_inicial + (float) ($movimento[$c->id] ?? 0) + (float) ($capital[$c->id] ?? 0)
                + (float) ($recebido[$c->id] ?? 0) - (float) ($enviado[$c->id] ?? 0), 2)])
            ->all();
    }
}
