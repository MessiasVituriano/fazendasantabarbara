<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraNegocioException;
use App\Http\Controllers\Controller;
use App\Http\Requests\EnviarEstimativaPesoRequest;
use App\Http\Resources\EstimativaPesoResource;
use App\Models\Animal;
use App\Models\EstimativaPeso;
use App\Services\ServicoEstimativaPeso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Estimativa de peso por foto lateral: assíncrona, separada das pesagens de balança. */
class EstimativaPesoController extends Controller
{
    public function index(Request $request, Animal $animal): AnonymousResourceCollection
    {
        return EstimativaPesoResource::collection(
            $animal->estimativasPeso()
                ->orderByDesc('capturada_em')
                ->orderByDesc('id')
                ->paginate(min((int) $request->query('por_pagina', 20), 100)),
        );
    }

    /**
     * 202: a foto foi recebida e o peso será estimado em segundo plano (acompanhe pelo GET).
     * 200: o mesmo uuid já tinha sido recebido (reenvio da fila offline); nada é duplicado.
     */
    public function store(EnviarEstimativaPesoRequest $request, Animal $animal, ServicoEstimativaPeso $servico): JsonResponse
    {
        if (! config('pecuaria.estimativa_peso.ativa')) {
            throw new RegraNegocioException('A estimativa de peso por foto não está ativada neste servidor.', 'ESTIMATIVA_DESATIVADA');
        }

        [$estimativa, $criada] = $servico->registrar($animal, $request->file('foto'), $request->dados(), $request->user()?->id);

        return (new EstimativaPesoResource($estimativa->refresh()))
            ->response()
            ->setStatusCode($criada ? 202 : 200);
    }

    public function show(Animal $animal, EstimativaPeso $estimativa): EstimativaPesoResource
    {
        $this->exigirDoAnimal($animal, $estimativa);

        return new EstimativaPesoResource($estimativa);
    }

    public function reprocessar(Animal $animal, EstimativaPeso $estimativa, ServicoEstimativaPeso $servico): JsonResponse
    {
        $this->exigirDoAnimal($animal, $estimativa);

        return (new EstimativaPesoResource($servico->reprocessar($estimativa)))->response()->setStatusCode(202);
    }

    /** A estimativa da URL precisa ser deste animal (o filtro por fazenda já vem do PertenceAFazenda). */
    private function exigirDoAnimal(Animal $animal, EstimativaPeso $estimativa): void
    {
        abort_unless($estimativa->animal_id === $animal->id, 404);
    }
}
