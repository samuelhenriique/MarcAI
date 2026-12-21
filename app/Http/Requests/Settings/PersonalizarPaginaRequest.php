<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class PersonalizarPaginaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->user()->negocio);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $campos = ['capa', 'logo'];
        foreach ($this->user()->negocio->servicos()->pluck('id') as $id) {
            $campos[] = "servico_{$id}";
        }
        $permitidos = 'array:'.implode(',', $campos);

        return [
            'cor' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'imagens' => ['sometimes', $permitidos, 'max:10'],
            'imagens.*' => ['bail', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000'],
            'remover' => ['sometimes', $permitidos],
            'remover.*' => ['boolean'],
            'recortes' => ['sometimes', $permitidos.',capa_mobile'],
            'recortes.*' => ['array:x,y,zoom'],
            'recortes.*.x' => ['required', 'integer', 'between:0,100'],
            'recortes.*.y' => ['required', 'integer', 'between:0,100'],
            'recortes.*.zoom' => ['required', 'integer', 'between:100,400'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'cor.regex' => 'Informe uma cor no formato #172846.',
            'imagens.max' => 'Envie até 10 imagens por vez.',
            'imagens.*.image' => 'Selecione um arquivo de imagem.',
            'imagens.*.mimes' => 'Use JPG, PNG ou WebP.',
            'imagens.*.max' => 'Cada imagem pode ter até 2 MB.',
            'imagens.*.dimensions' => 'Use uma imagem de até 6000 pixels por lado.',
        ];
    }
}
