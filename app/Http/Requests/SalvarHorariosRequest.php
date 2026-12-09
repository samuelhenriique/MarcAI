<?php

namespace App\Http\Requests;

use App\Models\HorarioAtendimento;
use App\Models\Profissional;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A semana inteira de um profissional: a lista enviada substitui a anterior.
 */
class SalvarHorariosRequest extends FormRequest
{
    public function authorize(): bool
    {
        $profissional = $this->route('profissional');

        return $profissional instanceof Profissional
            && $this->user()->can('update', $profissional);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Lista vazia é válida: o profissional fica sem horários e não pode ser agendado
            'intervalos' => ['present', 'array', 'max:'.(7 * HorarioAtendimento::MAXIMO_DE_INTERVALOS_POR_DIA)],
            'intervalos.*.dia_semana' => ['required', 'integer', 'between:0,6'],
            'intervalos.*.inicio' => ['required', 'date_format:H:i'],
            'intervalos.*.fim' => ['required', 'date_format:H:i'],
        ];
    }

    /**
     * Regras que olham vários campos juntos: início antes do fim, passo de 5 minutos,
     * limite por dia e intervalos sem sobreposição.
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

                $porDia = [];

                foreach ($this->intervalos() as $indice => $intervalo) {
                    $inicio = self::emMinutos($intervalo['inicio']);
                    $fim = self::emMinutos($intervalo['fim']);

                    if ($inicio % HorarioAtendimento::PASSO_EM_MINUTOS !== 0) {
                        $validator->errors()->add("intervalos.{$indice}.inicio", 'Use horários de 5 em 5 minutos, como 09:00 ou 09:05.');
                    }

                    if ($fim % HorarioAtendimento::PASSO_EM_MINUTOS !== 0) {
                        $validator->errors()->add("intervalos.{$indice}.fim", 'Use horários de 5 em 5 minutos, como 18:00 ou 18:05.');
                    }

                    if ($fim <= $inicio) {
                        $validator->errors()->add("intervalos.{$indice}.fim", 'O fim deve ser depois do início.');

                        continue;
                    }

                    $porDia[$intervalo['dia_semana']][] = ['indice' => $indice, 'inicio' => $inicio, 'fim' => $fim];
                }

                foreach ($porDia as $dia => $intervalos) {
                    $nomeDoDia = mb_strtolower(HorarioAtendimento::DIAS_DA_SEMANA[$dia]);

                    if (count($intervalos) > HorarioAtendimento::MAXIMO_DE_INTERVALOS_POR_DIA) {
                        $validator->errors()->add(
                            "intervalos.{$intervalos[0]['indice']}.inicio",
                            'Use no máximo '.HorarioAtendimento::MAXIMO_DE_INTERVALOS_POR_DIA." intervalos na {$nomeDoDia}.",
                        );
                    }

                    usort($intervalos, fn (array $a, array $b) => $a['inicio'] <=> $b['inicio']);

                    // Encostar é permitido (09:00–12:00 e 12:00–13:00); passar por cima, não
                    for ($i = 1; $i < count($intervalos); $i++) {
                        if ($intervalos[$i]['inicio'] < $intervalos[$i - 1]['fim']) {
                            $validator->errors()->add(
                                "intervalos.{$intervalos[$i]['indice']}.inicio",
                                "Este intervalo se sobrepõe a outro na {$nomeDoDia}.",
                            );
                        }
                    }
                }
            },
        ];
    }

    /**
     * Intervalos ordenados por dia e início, prontos para salvar.
     *
     * @return list<array{dia_semana: int, inicio: string, fim: string}>
     */
    public function intervalosOrdenados(): array
    {
        $intervalos = array_values($this->intervalos());

        usort($intervalos, fn (array $a, array $b) => [$a['dia_semana'], $a['inicio']] <=> [$b['dia_semana'], $b['inicio']]);

        return $intervalos;
    }

    /**
     * @return array<int|string, array{dia_semana: int, inicio: string, fim: string}>
     */
    private function intervalos(): array
    {
        return array_map(fn (array $intervalo) => [
            'dia_semana' => (int) $intervalo['dia_semana'],
            'inicio' => (string) $intervalo['inicio'],
            'fim' => (string) $intervalo['fim'],
        ], (array) $this->input('intervalos', []));
    }

    private static function emMinutos(string $hora): int
    {
        [$horas, $minutos] = explode(':', $hora);

        return (int) $horas * 60 + (int) $minutos;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'intervalos.present' => 'Envie a lista de intervalos, mesmo que vazia.',
            'intervalos.max' => 'Intervalos demais na semana.',
            'intervalos.*.dia_semana.*' => 'Dia da semana inválido.',
            'intervalos.*.inicio.required' => 'Informe o início.',
            'intervalos.*.inicio.date_format' => 'Use o formato 09:00.',
            'intervalos.*.fim.required' => 'Informe o fim.',
            'intervalos.*.fim.date_format' => 'Use o formato 18:00.',
        ];
    }
}
