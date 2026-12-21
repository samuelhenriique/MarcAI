<?php

namespace App\Http\Requests\Settings;

use App\Models\Negocio;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AtualizarNegocioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->user()->negocio);
    }

    /**
     * O endereço é sempre salvo em minúsculas e com hífens.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('slug'))) {
            $this->merge(['slug' => Str::slug($this->input('slug'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'min:3',
                'max:60',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique(Negocio::class)->ignore($this->user()->negocio_id),
            ],
            'telefone' => ['nullable', 'string', 'max:20'],
            'endereco' => ['nullable', 'string', 'max:255'],
            'horario_funcionamento' => ['nullable', 'string', 'max:400'],
            'fuso_horario' => ['required', 'timezone:per_country,BR'],
            'antecedencia_minima_minutos' => ['required', 'integer', Rule::in(Negocio::ANTECEDENCIAS_MINIMAS)],
            'limite_dias_futuro' => ['required', 'integer', 'min:1', 'max:'.Negocio::LIMITE_DIAS_FUTURO_MAXIMO],
            'intervalo_horarios_minutos' => ['required', 'integer', Rule::in(Negocio::INTERVALOS_DE_HORARIOS)],
            'prazo_alteracao_minutos' => ['required', 'integer', Rule::in(Negocio::PRAZOS_DE_ALTERACAO)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nome' => 'nome',
            'slug' => 'endereço da página',
            'telefone' => 'telefone',
            'endereco' => 'endereço do estabelecimento',
            'horario_funcionamento' => 'horário de funcionamento',
            'fuso_horario' => 'fuso horário',
            'antecedencia_minima_minutos' => 'antecedência mínima',
            'limite_dias_futuro' => 'limite de dias',
            'intervalo_horarios_minutos' => 'intervalo entre horários',
            'prazo_alteracao_minutos' => 'prazo para cancelar ou remarcar',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.unique' => 'Esse endereço já está em uso por outro negócio.',
            'slug.regex' => 'Use só letras minúsculas, números e hífens.',
        ];
    }
}
