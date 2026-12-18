<?php

namespace App\Http\Requests;

use App\Models\Servico;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cadastro e edição de um serviço.
 */
class SalvarServicoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $servico = $this->route('servico');

        return $servico instanceof Servico
            ? $this->user()->can('update', $servico)
            : $this->user()->can('create', Servico::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:100'],
            'descricao' => ['nullable', 'string', 'max:1000'],
            'duracao_minutos' => [
                'required',
                'integer',
                'min:'.Servico::DURACAO_MINIMA,
                'max:'.Servico::DURACAO_MAXIMA,
                'multiple_of:'.Servico::PASSO_DA_DURACAO,
            ],
            // Em reais, como o dono digita: "35", "35,5" ou "35,50". Até R$ 999.999,99.
            'preco' => ['required', 'string', 'regex:/^\d{1,6}([.,]\d{1,2})?$/'],
            // Opcional. O que o cliente paga pelo Mercado Pago para confirmar; não passa do preço.
            'sinal' => ['bail', 'nullable', 'string', 'regex:/^\d{1,6}([.,]\d{1,2})?$/', function (string $atributo, mixed $valor, \Closure $falhar) {
                $preco = $this->string('preco')->toString();

                if (is_string($valor) && Servico::precoEmCentavos($valor) > 0 && Servico::precoEmCentavos($valor) < Servico::SINAL_MINIMO) {
                    $falhar('O sinal mínimo é de R$ 1,00. Deixe em branco para não cobrar sinal.');
                }

                if (is_string($valor) && preg_match('/^\d{1,6}([.,]\d{1,2})?$/', $preco) === 1
                    && Servico::precoEmCentavos($valor) > Servico::precoEmCentavos($preco)) {
                    $falhar('O sinal não pode ser maior que o preço.');
                }
            }],
        ];
    }

    /**
     * Dados prontos para salvar, com o preço convertido para centavos.
     *
     * @return array{nome: string, descricao: string|null, duracao_minutos: int, preco_centavos: int, sinal_centavos: int}
     */
    public function dadosDoServico(): array
    {
        return [
            'nome' => $this->string('nome')->trim()->toString(),
            'descricao' => $this->filled('descricao') ? $this->string('descricao')->trim()->toString() : null,
            'duracao_minutos' => $this->integer('duracao_minutos'),
            'preco_centavos' => Servico::precoEmCentavos($this->string('preco')->toString()),
            'sinal_centavos' => $this->filled('sinal') ? Servico::precoEmCentavos($this->string('sinal')->toString()) : 0,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nome' => 'nome',
            'descricao' => 'descrição',
            'duracao_minutos' => 'duração',
            'preco' => 'preço',
            'sinal' => 'sinal',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nome.required' => 'Informe o nome do serviço.',
            'nome.max' => 'O nome pode ter até 100 caracteres.',
            'descricao.max' => 'A descrição pode ter até 1000 caracteres.',
            'duracao_minutos.required' => 'Informe a duração.',
            'duracao_minutos.integer' => 'A duração deve ser um número inteiro de minutos.',
            'duracao_minutos.min' => 'A duração mínima é de '.Servico::DURACAO_MINIMA.' minutos.',
            'duracao_minutos.max' => 'A duração máxima é de '.Servico::DURACAO_MAXIMA.' minutos (8 horas).',
            'duracao_minutos.multiple_of' => 'A duração deve ser um múltiplo de '.Servico::PASSO_DA_DURACAO.' minutos.',
            'preco.required' => 'Informe o preço. Use 0 para um serviço gratuito.',
            'preco.regex' => 'Use um valor como 35 ou 35,50, sem sinal de negativo.',
            'sinal.regex' => 'Use um valor como 10 ou 10,50, sem sinal de negativo.',
        ];
    }
}
