<?php

namespace Tests\Support;

use App\Services\Assistente\AssistenteIndisponivel;
use App\Services\Assistente\ModeloDeLinguagem;
use App\Services\Assistente\RespostaDoModelo;

/**
 * Faz o papel do Claude nos testes: devolve as respostas do roteiro, em ordem, e
 * guarda o que recebeu em cada chamada.
 */
class ModeloRoteirizado implements ModeloDeLinguagem
{
    /** @var list<RespostaDoModelo|\Throwable> */
    public array $roteiro = [];

    /** @var list<array{instrucoes: string, mensagens: list<array<string, mixed>>, ferramentas: list<array<string, mixed>>}> */
    public array $chamadas = [];

    public bool $ativo = true;

    public function configurado(): bool
    {
        return $this->ativo;
    }

    public function responder(string $instrucoes, array $mensagens, array $ferramentas): RespostaDoModelo
    {
        $this->chamadas[] = compact('instrucoes', 'mensagens', 'ferramentas');
        $proxima = array_shift($this->roteiro) ?? throw new \LogicException('O roteiro do modelo acabou.');

        if ($proxima instanceof \Throwable) {
            throw $proxima;
        }

        return $proxima;
    }

    public function texto(string $texto): self
    {
        $this->roteiro[] = new RespostaDoModelo('end_turn', [['type' => 'text', 'text' => $texto]]);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $entrada
     */
    public function ferramenta(string $nome, array $entrada = [], string $id = 'chamada-1'): self
    {
        $this->roteiro[] = new RespostaDoModelo('tool_use', [
            ['type' => 'thinking', 'thinking' => '', 'signature' => "assinatura-{$id}"],
            ['type' => 'tool_use', 'id' => $id, 'name' => $nome, 'input' => $entrada],
        ]);

        return $this;
    }

    public function recusa(): self
    {
        $this->roteiro[] = new RespostaDoModelo('refusal', []);

        return $this;
    }

    public function foraDoAr(): self
    {
        $this->roteiro[] = new AssistenteIndisponivel('fora do ar');

        return $this;
    }

    /**
     * O último tool_result que o modelo recebeu.
     *
     * @return array<string, mixed>
     */
    public function ultimoResultado(): array
    {
        foreach (array_reverse(end($this->chamadas)['mensagens'] ?? []) as $mensagem) {
            if (is_array($mensagem['content'])) {
                foreach ($mensagem['content'] as $bloco) {
                    if (($bloco['type'] ?? null) === 'tool_result') {
                        return $bloco;
                    }
                }
            }
        }

        throw new \LogicException('Nenhum resultado de ferramenta.');
    }
}
