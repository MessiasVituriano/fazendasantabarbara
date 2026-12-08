<?php

namespace App\Services;

use App\Enums\StatusEstimativaPeso;
use App\Exceptions\FalhaEstimativaPesoException;
use App\Exceptions\RegraNegocioException;
use App\Jobs\ProcessarEstimativaPeso;
use App\Models\Animal;
use App\Models\EstimativaPeso;
use App\Models\FotoAnimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Estimativa de peso por foto lateral: recebe a foto (idempotente pelo uuid gerado no aparelho), enfileira o
 * processamento e grava a resposta do serviço de visão. O resultado é sempre estimativa (origem FOTO_LATERAL)
 * e fica fora de `pesagens`.
 */
class ServicoEstimativaPeso
{
    public function __construct(private ProcessadorFoto $processador, private ClienteVisao $cliente) {}

    /**
     * Grava a foto e enfileira a estimativa. Reenvio do mesmo uuid devolve o registro existente sem duplicar.
     *
     * @param  array{uuid: string, capturada_em: string, metadados_camera?: array<string, mixed>|null}  $dados
     * @return array{0: EstimativaPeso, 1: bool} o registro e se ele foi criado agora
     */
    public function registrar(Animal $animal, UploadedFile $foto, array $dados, ?int $usuarioId): array
    {
        if ($existente = $this->doMesmoEnvio($animal, $dados['uuid'])) {
            return [$existente, false];
        }

        $arquivos = $this->processador->salvar($foto, "fazendas/{$animal->fazenda_id}/estimativas-peso/{$animal->id}");

        try {
            $estimativa = $animal->estimativasPeso()->create([
                ...$arquivos,
                'uuid' => $dados['uuid'],
                'usuario_id' => $usuarioId,
                'capturada_em' => $dados['capturada_em'],
                'metadados_camera' => $dados['metadados_camera'] ?? null,
            ]);
        } catch (Throwable $e) {
            FotoAnimal::disco()->delete([$arquivos['caminho'], $arquivos['caminho_miniatura']]);
            // Dois envios simultâneos do mesmo uuid: o outro gravou primeiro.
            if ($e instanceof UniqueConstraintViolationException && ($existente = $this->doMesmoEnvio($animal, $dados['uuid']))) {
                return [$existente, false];
            }
            throw $e;
        }

        $this->log()->info('estimativa_peso.recebida', $this->contexto($estimativa));
        $this->despachar($estimativa);

        return [$estimativa, true];
    }

    /** Executado pelo job, com a fazenda da estimativa ativa. Falhas passageiras sobem para o job tentar de novo. */
    public function processar(int $estimativaId): void
    {
        $estimativa = EstimativaPeso::with('animal')->find($estimativaId);
        if (! $estimativa || $estimativa->status === StatusEstimativaPeso::ESTIMADO) {
            return;
        }
        $estimativa->update(['status' => StatusEstimativaPeso::PROCESSANDO]);

        try {
            $imagem = FotoAnimal::disco()->get($estimativa->caminho)
                ?? throw new FalhaEstimativaPesoException('A foto não foi encontrada no servidor. Tire outra foto.', 'FOTO_AUSENTE');
            $resultado = $this->cliente->estimar($imagem, $estimativa->uuid, $this->metadados($estimativa));
        } catch (FalhaEstimativaPesoException $e) {
            $this->marcarFalha($estimativa, $e->getMessage(), $e->codigo);

            return;
        }

        $estimativa->update([
            'status' => StatusEstimativaPeso::ESTIMADO,
            'peso_estimado_kg' => $resultado->pesoEstimadoKg,
            'confianca' => $resultado->confianca,
            'versao_modelo' => $resultado->versaoModelo,
            'avisos' => $resultado->avisos,
            'latencia_ms' => $resultado->latenciaMs,
            'motivo_falha' => null,
            'processada_em' => now(),
        ]);

        $this->log()->info('estimativa_peso.estimada', $this->contexto($estimativa));
    }

    public function marcarFalha(EstimativaPeso $estimativa, string $motivo, string $codigo): void
    {
        $estimativa->update([
            'status' => StatusEstimativaPeso::FALHOU,
            'motivo_falha' => mb_substr($motivo, 0, 255),
            'processada_em' => now(),
        ]);

        $this->log()->warning('estimativa_peso.falhou', [...$this->contexto($estimativa), 'codigo' => $codigo]);
    }

    /** Coloca de novo na fila uma estimativa que falhou (ex.: serviço estava fora do ar). */
    public function reprocessar(EstimativaPeso $estimativa): EstimativaPeso
    {
        if ($estimativa->status !== StatusEstimativaPeso::FALHOU) {
            throw new RegraNegocioException('Só é possível reprocessar uma estimativa que falhou.', 'ESTIMATIVA_NAO_FALHOU');
        }

        $estimativa->update([
            'status' => StatusEstimativaPeso::PENDENTE,
            'motivo_falha' => null,
            'processada_em' => null,
        ]);
        $this->log()->info('estimativa_peso.reprocessamento', $this->contexto($estimativa));
        $this->despachar($estimativa);

        return $estimativa->refresh();
    }

    private function doMesmoEnvio(Animal $animal, string $uuid): ?EstimativaPeso
    {
        $existente = EstimativaPeso::where('uuid', $uuid)->first();
        if ($existente && $existente->animal_id !== $animal->id) {
            throw new RegraNegocioException('Esta captura já foi enviada para outro animal.', 'CAPTURA_DE_OUTRO_ANIMAL', 409, '/uuid');
        }

        return $existente;
    }

    private function despachar(EstimativaPeso $estimativa): void
    {
        $config = config('pecuaria.estimativa_peso');

        try {
            ProcessarEstimativaPeso::dispatch($estimativa->id, $estimativa->fazenda_id)
                ->onConnection($config['fila_conexao'] ?: null)
                ->onQueue($config['fila']);
        } catch (Throwable $e) {
            // Fila síncrona (sem worker): a falha já foi gravada pelo failed() do job; o envio da foto não quebra.
            report($e);
        }
    }

    /** O que o serviço de visão recebe além da imagem: dados da câmera e do animal, sem nada que identifique pessoas. */
    private function metadados(EstimativaPeso $estimativa): array
    {
        $animal = $estimativa->animal;

        return [
            'camera' => $estimativa->metadados_camera ?? (object) [],
            'imagem' => ['largura' => $estimativa->largura, 'altura' => $estimativa->altura],
            'animal' => [
                'sexo' => $animal->sexo->value,
                'categoria' => $animal->categoria->value,
                'idade_meses' => (int) $animal->data_nascimento->diffInMonths($estimativa->capturada_em),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function contexto(EstimativaPeso $estimativa): array
    {
        return [
            'captura_id' => $estimativa->uuid,
            'estimativa_id' => $estimativa->id,
            'fazenda_id' => $estimativa->fazenda_id,
            'animal_id' => $estimativa->animal_id,
            'status' => $estimativa->status->value,
            'versao_modelo' => $estimativa->versao_modelo,
            'latencia_ms' => $estimativa->latencia_ms,
        ];
    }

    private function log(): LoggerInterface
    {
        return Log::channel('estimativas_peso');
    }
}
