<?php

namespace App\Http\Requests;

use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Services\SelecaoServicos;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pedido de agendamento feito pelo cliente na página pública. Não exige login.
 */
class AgendarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $negocio = $this->negocio();

        return [
            // Só serviços e profissionais ativos do negócio da página
            'servico_id' => ['required', 'integer', Rule::exists('servicos', 'id')->where('negocio_id', $negocio->id)->where('ativo', true)],
            'adicionais' => ['sometimes', 'array', 'list', 'max:'.(SelecaoServicos::MAXIMO - 1)],
            'adicionais.*' => ['required', 'integer', 'distinct', 'different:servico_id'],
            'profissional_id' => ['nullable', 'integer', Rule::exists('profissionais', 'id')->where('negocio_id', $negocio->id)->where('ativo', true)],
            'inicio' => ['required', 'date_format:Y-m-d H:i'],
            'nome' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'telefone' => ['required', 'string', 'max:20', 'regex:/^[0-9()+\-\s]{8,20}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'servico_id' => 'serviço',
            'profissional_id' => 'profissional',
            'inicio' => 'horário',
            'nome' => 'nome',
            'email' => 'e-mail',
            'telefone' => 'telefone',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'telefone.regex' => 'Informe um telefone válido, como (48) 99999-9999.',
        ];
    }

    public function negocio(): Negocio
    {
        /** @var Negocio $negocio */
        $negocio = $this->route('negocio');

        return $negocio;
    }

    public function servico(): Servico|SelecaoServicos
    {
        $ids = [$this->integer('servico_id'), ...array_map('intval', $this->array('adicionais'))];
        $itens = Servico::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('negocio_id', $this->negocio()->id)->ativos()->whereIn('id', $ids)->get()->keyBy('id');
        if ($itens->count() !== count($ids)) {
            throw ValidationException::withMessages(['servico_id' => 'Verifique os serviços selecionados.']);
        }

        $ordenados = [];
        foreach ($ids as $id) {
            $ordenados[] = $itens->get($id) ?? throw new \LogicException('Serviço ausente na seleção validada.');
        }

        return SelecaoServicos::montar($ordenados);
    }

    public function profissional(): ?Profissional
    {
        return $this->filled('profissional_id')
            ? Profissional::withoutGlobalScope(EscopoDoNegocio::class)->findOrFail($this->integer('profissional_id'))
            : null;
    }

    /**
     * O horário escolhido, no fuso do negócio.
     */
    public function inicio(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', $this->string('inicio')->toString(), $this->negocio()->fuso_horario)
            ?: throw new \InvalidArgumentException('Horário inválido.');
    }

    /**
     * @return array{nome: string, email: string, telefone: string}
     */
    public function dadosDoCliente(): array
    {
        return [
            'nome' => trim($this->string('nome')->toString()),
            'email' => $this->string('email')->toString(),
            'telefone' => trim($this->string('telefone')->toString()),
        ];
    }
}
