<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalvarTransferenciaContaRequest;
use App\Http\Resources\TransferenciaContaResource;
use App\Models\TransferenciaConta;
use App\Services\ServicoFinanceiro;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Transferências entre contas (caixa e bancos): mudam onde o dinheiro está, não o saldo total. */
class TransferenciaContaController extends Controller
{
    private const RELACOES = ['origem:id,nome', 'destino:id,nome'];

    public function __construct(private readonly ServicoFinanceiro $financeiro) {}

    /** Filtros: conta_financeira_id (entrando ou saindo dela), inicio, fim. meta.total soma o filtro, sem canceladas. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $dados = $request->validate([
            'conta_financeira_id' => ['nullable', 'integer'],
            'inicio' => ['nullable', 'date_format:Y-m-d'],
            'fim' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:inicio'],
        ]);
        $contaId = isset($dados['conta_financeira_id']) ? (int) $dados['conta_financeira_id'] : null;

        $transferencias = TransferenciaConta::query()
            ->with(self::RELACOES)
            ->when($contaId, fn ($q, $v) => $q->daConta($v))
            ->when($dados['inicio'] ?? null, fn ($q, $v) => $q->where('data_transferencia', '>=', $v))
            ->when($dados['fim'] ?? null, fn ($q, $v) => $q->where('data_transferencia', '<=', $v))
            ->orderByDesc('data_transferencia')->orderByDesc('id')
            ->get();

        $validas = $transferencias->whereNull('cancelado_em');
        $totais = ['total' => round((float) $validas->sum('valor'), 2), 'quantidade' => $validas->count()];
        if ($contaId) {
            $entradas = round((float) $validas->where('conta_destino_id', $contaId)->sum('valor'), 2);
            $saidas = round((float) $validas->where('conta_origem_id', $contaId)->sum('valor'), 2);
            $totais += ['entradas' => $entradas, 'saidas' => $saidas, 'liquido' => round($entradas - $saidas, 2)];
        }

        return TransferenciaContaResource::collection($transferencias)->additional(['meta' => ['totais' => $totais]]);
    }

    public function store(SalvarTransferenciaContaRequest $request): TransferenciaContaResource
    {
        return new TransferenciaContaResource(
            $this->financeiro->registrarTransferencia($request->validated())->load(self::RELACOES),
        );
    }

    public function cancelar(Request $request, TransferenciaConta $transferencia): TransferenciaContaResource
    {
        $motivo = $request->validate(['motivo' => ['required', 'string', 'max:255']], [], ['motivo' => 'motivo do cancelamento'])['motivo'];

        return new TransferenciaContaResource(
            $this->financeiro->cancelarTransferencia($transferencia, $motivo)->load(self::RELACOES),
        );
    }
}
