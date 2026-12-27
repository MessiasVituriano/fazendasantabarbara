<?php

namespace App\Http\Requests;

use App\Enums\Aptidao;
use App\Enums\Categoria;
use App\Enums\CategoriaEquino;
use App\Enums\CategoriaSuino;
use App\Enums\Especie;
use App\Enums\Sexo;
use App\Enums\StatusGeral;
use App\Enums\StatusReprodutivo;
use App\Http\Requests\Concerns\RegrasDaFazenda;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalvarAnimalRequest extends FormRequest
{
    use RegrasDaFazenda;

    public function rules(): array
    {
        $animal = $this->route('animal');
        $obrigatorio = $animal ? 'sometimes' : 'required';
        $especie = Especie::tryFrom($this->input('especie', $animal?->especie?->value ?? 'BOVINO'));

        $categoriaEnum = match ($especie) {
            Especie::EQUINO => CategoriaEquino::class,
            Especie::SUINO => CategoriaSuino::class,
            default => Categoria::class,
        };

        return [
            'especie' => [$obrigatorio, Rule::enum(Especie::class)],
            'brinco' => [$obrigatorio, 'string', 'max:50', $this->unicoNaFazenda('animais', 'brinco')->where('especie', $especie->value)->ignore($animal)],
            'nome' => ['nullable', 'string', 'max:100'],
            'sexo' => [$obrigatorio, Rule::enum(Sexo::class)],
            'data_nascimento' => [$obrigatorio, 'date', 'before_or_equal:today'],
            'aptidao' => [$especie === Especie::BOVINO ? $obrigatorio : 'nullable', Rule::enum(Aptidao::class)->nullable()],
            'categoria' => [$obrigatorio, Rule::enum($categoriaEnum)],
            'status_reprodutivo' => ['sometimes', Rule::enum(StatusReprodutivo::class)],
            'status_geral' => ['sometimes', Rule::enum(StatusGeral::class)],
            'mae_id' => [
                'nullable', 'integer',
                $this->existeNaFazenda('animais')->where('sexo', Sexo::F->value),
                Rule::notIn([$animal?->id]),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'mae_id.exists' => 'A mãe informada não existe ou não é fêmea.',
            'mae_id.not_in' => 'Um animal não pode ser mãe de si mesmo.',
        ];
    }
}
