<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Foto lateral para estimar o peso (multipart). O `uuid` é gerado no aparelho na hora da captura e torna o envio
 * idempotente: a fila offline pode reenviar sem duplicar. `metadados_camera` chega como texto JSON.
 */
class EnviarEstimativaPesoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'foto' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('pecuaria.estimativa_peso.tamanho_maximo_kb')],
            'uuid' => ['required', 'uuid'],
            // Tolerância de um dia para o relógio do celular adiantado.
            'capturada_em' => ['required', 'date', 'before:+1 day'],
            'metadados_camera' => ['nullable', 'json', 'max:4000'],
        ];
    }

    public function messages(): array
    {
        return [
            'foto.uploaded' => 'A foto excede o tamanho máximo aceito pelo servidor.',
            'foto.image' => 'O arquivo enviado não é uma imagem.',
            'foto.mimes' => 'Formato não suportado. Envie JPG, PNG ou WebP.',
            'foto.max' => 'A foto deve ter no máximo :max KB.',
            'capturada_em.before' => 'A data da captura está no futuro. Confira o relógio do celular.',
        ];
    }

    /** @return array{uuid: string, capturada_em: string, metadados_camera: array<string, mixed>|null} */
    public function dados(): array
    {
        $metadados = json_decode((string) $this->validated('metadados_camera'), true);

        return [
            'uuid' => strtolower($this->validated('uuid')),
            'capturada_em' => $this->validated('capturada_em'),
            'metadados_camera' => is_array($metadados) ? $metadados : null,
        ];
    }
}
