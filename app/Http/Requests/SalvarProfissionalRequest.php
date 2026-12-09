<?php

namespace App\Http\Requests;

use App\Models\Profissional;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cadastro e edição de um profissional.
 */
class SalvarProfissionalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $profissional = $this->profissional();

        return $profissional
            ? $this->user()->can('update', $profissional)
            : $this->user()->can('create', Profissional::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $negocioId = $this->user()->negocio_id;

        return [
            'nome' => ['required', 'string', 'max:100'],
            // Usuário do mesmo negócio, que ainda não seja outro profissional
            'usuario_id' => [
                'nullable',
                'integer',
                Rule::exists('usuarios', 'id')->where('negocio_id', $negocioId),
                Rule::unique('profissionais', 'usuario_id')->ignore($this->profissional()),
            ],
            'servicos' => ['nullable', 'array'],
            'servicos.*' => [
                'integer',
                'distinct',
                Rule::exists('servicos', 'id')->where('negocio_id', $negocioId),
            ],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remover_foto' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Dados prontos para salvar (a foto e os serviços são tratados à parte).
     *
     * @return array{nome: string, usuario_id: int|null}
     */
    public function dadosDoProfissional(): array
    {
        return [
            'nome' => $this->string('nome')->trim()->toString(),
            'usuario_id' => $this->filled('usuario_id') ? $this->integer('usuario_id') : null,
        ];
    }

    /**
     * Ids dos serviços que o profissional faz.
     *
     * @return list<int>
     */
    public function idsDosServicos(): array
    {
        return array_values(array_map('intval', (array) $this->input('servicos', [])));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nome' => 'nome',
            'usuario_id' => 'acesso ao painel',
            'servicos' => 'serviços',
            'foto' => 'foto',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nome.required' => 'Informe o nome do profissional.',
            'nome.max' => 'O nome pode ter até 100 caracteres.',
            'usuario_id.exists' => 'Escolha um usuário do seu negócio.',
            'usuario_id.unique' => 'Este usuário já está ligado a outro profissional.',
            'servicos.*.exists' => 'Escolha só serviços do seu negócio.',
            'servicos.*.distinct' => 'Um serviço foi escolhido mais de uma vez.',
            'foto.image' => 'A foto deve ser uma imagem.',
            'foto.mimes' => 'Use uma foto JPG, PNG ou WebP.',
            'foto.max' => 'A foto pode ter até 2 MB.',
        ];
    }

    private function profissional(): ?Profissional
    {
        $profissional = $this->route('profissional');

        return $profissional instanceof Profissional ? $profissional : null;
    }
}
