<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RegrasDaFazenda;
use Illuminate\Foundation\Http\FormRequest;

class SalvarTransferenciaContaRequest extends FormRequest
{
    use RegrasDaFazenda;

    protected function prepareForValidation(): void
    {
        // Aceita "1.234,56" e "1234,56" vindos de formulário.
        $valor = $this->input('valor');
        if (is_string($valor) && str_contains($valor, ',')) {
            $this->merge(['valor' => str_replace(',', '.', str_replace('.', '', $valor))]);
        }
    }

    public function rules(): array
    {
        return [
            'conta_origem_id' => ['required', 'integer', $this->existeNaFazenda('contas_financeiras')],
            'conta_destino_id' => ['required', 'integer', 'different:conta_origem_id', $this->existeNaFazenda('contas_financeiras')],
            'valor' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999.99'],
            'data_transferencia' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'documento' => ['nullable', 'string', 'max:60'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return ['conta_origem_id' => 'conta de origem', 'conta_destino_id' => 'conta de destino', 'data_transferencia' => 'data'];
    }

    public function messages(): array
    {
        return ['conta_destino_id.different' => 'A conta de destino deve ser diferente da conta de origem.'];
    }
}
