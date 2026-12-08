<?php

namespace App\Http\Requests;

use App\Models\Bloqueio;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Cadastro de um bloqueio. As datas e horas chegam no fuso do negócio e são salvas em UTC.
 */
class SalvarBloqueioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Bloqueio::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Vazio: vale para o negócio inteiro
            'profissional_id' => [
                'nullable',
                'integer',
                Rule::exists('profissionais', 'id')->where('negocio_id', $this->user()->negocio_id),
            ],
            'data_inicio' => ['required', 'date_format:Y-m-d'],
            'data_fim' => ['required', 'date_format:Y-m-d', 'after_or_equal:data_inicio'],
            'dia_inteiro' => ['required', 'boolean'],
            // Com "dia inteiro" marcado, as horas são ignoradas
            'hora_inicio' => [Rule::excludeIf(fn () => $this->boolean('dia_inteiro')), 'required', 'date_format:H:i'],
            'hora_fim' => [Rule::excludeIf(fn () => $this->boolean('dia_inteiro')), 'required', 'date_format:H:i'],
            'motivo' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * O fim precisa ser depois do início e ainda não pode ter passado.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                [$inicio, $fim] = $this->periodo();

                if ($fim <= $inicio) {
                    $validator->errors()->add('hora_fim', 'O fim deve ser depois do início.');
                } elseif ($fim <= now()) {
                    $validator->errors()->add('data_fim', 'Este período já passou.');
                }
            },
        ];
    }

    /**
     * Dados prontos para salvar, com início e fim em UTC.
     *
     * @return array{profissional_id: int|null, inicio: CarbonImmutable, fim: CarbonImmutable, motivo: string|null}
     */
    public function dadosDoBloqueio(): array
    {
        [$inicio, $fim] = $this->periodo();

        return [
            'profissional_id' => $this->filled('profissional_id') ? $this->integer('profissional_id') : null,
            'inicio' => $inicio->utc(),
            'fim' => $fim->utc(),
            'motivo' => $this->filled('motivo') ? $this->string('motivo')->trim()->toString() : null,
        ];
    }

    /**
     * Início e fim no fuso do negócio. Dia inteiro vai de 00:00 até 00:00 do dia seguinte ao último.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function periodo(): array
    {
        $fuso = $this->user()->negocio->fuso_horario;

        if ($this->boolean('dia_inteiro')) {
            return [
                CarbonImmutable::createFromFormat('Y-m-d', $this->string('data_inicio')->toString(), $fuso)->startOfDay(),
                CarbonImmutable::createFromFormat('Y-m-d', $this->string('data_fim')->toString(), $fuso)->startOfDay()->addDay(),
            ];
        }

        return [
            CarbonImmutable::createFromFormat('Y-m-d H:i', $this->input('data_inicio').' '.$this->input('hora_inicio'), $fuso)->startOfMinute(),
            CarbonImmutable::createFromFormat('Y-m-d H:i', $this->input('data_fim').' '.$this->input('hora_fim'), $fuso)->startOfMinute(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'profissional_id.exists' => 'Escolha um profissional do seu negócio.',
            'data_inicio.required' => 'Informe a data de início.',
            'data_inicio.date_format' => 'Data de início inválida.',
            'data_fim.required' => 'Informe a data de fim.',
            'data_fim.date_format' => 'Data de fim inválida.',
            'data_fim.after_or_equal' => 'A data de fim não pode ser antes da data de início.',
            'hora_inicio.required' => 'Informe a hora de início, ou marque "Dia inteiro".',
            'hora_inicio.date_format' => 'Use o formato 09:00.',
            'hora_fim.required' => 'Informe a hora de fim, ou marque "Dia inteiro".',
            'hora_fim.date_format' => 'Use o formato 18:00.',
            'motivo.max' => 'O motivo pode ter até 100 caracteres.',
        ];
    }
}
