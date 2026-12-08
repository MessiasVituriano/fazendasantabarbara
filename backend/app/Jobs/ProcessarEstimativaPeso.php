<?php

namespace App\Jobs;

use App\Enums\StatusEstimativaPeso;
use App\Models\EstimativaPeso;
use App\Models\Fazenda;
use App\Services\ContextoFazenda;
use App\Services\ServicoEstimativaPeso;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Envia a foto ao serviço de visão e grava o peso estimado. Recebe só ids: o model com PertenceAFazenda
 * não pode ser restaurado no worker antes de a fazenda estar ativa.
 *
 * Foto ruim (sem bovino, ilegível) falha na hora, sem nova tentativa. Rede ou serviço fora do ar: tenta de novo
 * com espera crescente e, esgotadas as tentativas, marca FALHOU, sem travar a fila.
 */
class ProcessarEstimativaPeso implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [15, 60, 180];

    /** Maior que o tempo limite do serviço (services.visao.timeout + conexão) e menor que o retry_after da fila (90 s). */
    public int $timeout = 80;

    public function __construct(public int $estimativaId, public int $fazendaId) {}

    public function handle(ContextoFazenda $contexto, ServicoEstimativaPeso $servico): void
    {
        $fazenda = Fazenda::find($this->fazendaId);
        if (! $fazenda) {
            return;
        }

        $contexto->executarEm($fazenda, fn () => $servico->processar($this->estimativaId));
    }

    public function failed(?Throwable $exception): void
    {
        $fazenda = Fazenda::find($this->fazendaId);
        if (! $fazenda) {
            return;
        }

        app(ContextoFazenda::class)->executarEm($fazenda, function () {
            $estimativa = EstimativaPeso::find($this->estimativaId);
            if ($estimativa && $estimativa->status !== StatusEstimativaPeso::ESTIMADO) {
                app(ServicoEstimativaPeso::class)->marcarFalha(
                    $estimativa,
                    'O serviço de estimativa não respondeu. Tente de novo mais tarde.',
                    'SERVICO_INDISPONIVEL',
                );
            }
        });
    }
}
