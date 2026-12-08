<?php

namespace App\Services;

use App\Exceptions\FalhaEstimativaPesoException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP do serviço de visão computacional (pasta visao/). Contrato:
 *
 *   POST {VISAO_URL}/v1/estimativas  multipart: imagem (arquivo), metadados (JSON); cabeçalho X-Captura-Id
 *   200 {peso_estimado_kg, confianca (0 a 1), versao_modelo, avisos: [CODIGO...], latencia_ms}
 *   422 {codigo, mensagem}  foto sem condição de estimar: falha definitiva
 *   401/403                 token errado (VISAO_TOKEN diferente nos dois lados): falha definitiva
 *   5xx / sem resposta      passageira: lança ConnectionException/RequestException para o job tentar de novo
 */
class ClienteVisao
{
    /**
     * @param  array<string, mixed>  $metadados
     *
     * @throws FalhaEstimativaPesoException
     * @throws ConnectionException
     * @throws RequestException
     */
    public function estimar(string $imagem, string $capturaId, array $metadados): ResultadoEstimativaPeso
    {
        $config = config('services.visao');
        if (blank($config['url'])) {
            throw new FalhaEstimativaPesoException('O serviço de estimativa por foto não está configurado no servidor.', 'SERVICO_NAO_CONFIGURADO');
        }

        $resposta = Http::baseUrl(rtrim($config['url'], '/'))
            ->connectTimeout(5)
            ->timeout($config['timeout'])
            ->acceptJson()
            ->when($config['token'], fn ($http, $token) => $http->withToken($token))
            ->withHeaders(['X-Captura-Id' => $capturaId])
            ->attach('imagem', $imagem, "{$capturaId}.webp", ['Content-Type' => 'image/webp'])
            ->post('/v1/estimativas', ['metadados' => json_encode($metadados)]);

        if ($resposta->unauthorized() || $resposta->forbidden()) {
            throw new FalhaEstimativaPesoException('O serviço de estimativa está mal configurado no servidor. Avise o suporte.', 'SERVICO_MAL_CONFIGURADO');
        }
        if ($resposta->clientError()) {
            throw new FalhaEstimativaPesoException(
                $resposta->json('mensagem') ?: 'O serviço de estimativa recusou a foto.',
                $resposta->json('codigo') ?: 'FOTO_RECUSADA',
            );
        }
        $resposta->throw();

        return $this->interpretar($resposta->json() ?? []);
    }

    /** @param  array<string, mixed>  $dados */
    private function interpretar(array $dados): ResultadoEstimativaPeso
    {
        $peso = $dados['peso_estimado_kg'] ?? null;
        $confianca = $dados['confianca'] ?? null;
        $avisos = $dados['avisos'] ?? [];

        $valido = is_numeric($peso) && $peso > 0 && $peso < 10000
            && is_numeric($confianca) && $confianca >= 0 && $confianca <= 1
            && is_string($dados['versao_modelo'] ?? null) && $dados['versao_modelo'] !== ''
            && is_array($avisos) && array_all($avisos, fn ($aviso) => is_string($aviso));

        if (! $valido) {
            throw new FalhaEstimativaPesoException('O serviço de estimativa devolveu uma resposta inválida.', 'RESPOSTA_INVALIDA');
        }

        return new ResultadoEstimativaPeso(
            pesoEstimadoKg: round((float) $peso, 2),
            confianca: round((float) $confianca, 3),
            versaoModelo: mb_substr($dados['versao_modelo'], 0, 60),
            avisos: array_values(array_unique($avisos)),
            latenciaMs: (int) ($dados['latencia_ms'] ?? 0),
        );
    }
}
