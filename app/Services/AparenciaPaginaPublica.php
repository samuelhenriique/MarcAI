<?php

namespace App\Services;

use App\Models\Negocio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class AparenciaPaginaPublica
{
    /** @return array{cor: string, imagens: array<string, string>, recortes: array<string, array<string, int>>} */
    public function paraTela(Negocio $negocio): array
    {
        $pagina = $negocio->configuracoes['pagina_publica'] ?? [];

        return [
            'cor' => $pagina['cor'] ?? '#172846',
            'recortes' => $pagina['recortes'] ?? [],
            'imagens' => array_map(
                fn (string $caminho) => Storage::disk('public')->url($caminho),
                $pagina['imagens'] ?? [],
            ),
        ];
    }

    /**
     * @param  array<string, UploadedFile>  $imagens
     * @param  array<string, bool>  $remover
     * @param  array<string, array<string, int|string>>  $recortes
     */
    public function salvar(Negocio $negocio, string $cor, array $imagens, array $remover, array $recortes): void
    {
        $novas = [];
        $disco = Storage::disk('public');

        try {
            foreach ($imagens as $campo => $arquivo) {
                $caminho = $arquivo->store("paginas/{$negocio->id}", 'public');
                if (! $caminho) {
                    throw ValidationException::withMessages(["imagens.{$campo}" => 'Não foi possível salvar a imagem.']);
                }
                $novas[$campo] = $caminho;
            }

            // Releia as configurações sob bloqueio para preservar alterações de outras abas.
            $antigas = DB::transaction(function () use ($negocio, $cor, $novas, $remover, $recortes) {
                $atual = Negocio::query()->lockForUpdate()->findOrFail($negocio->id);
                $config = $atual->configuracoes ?? [];
                $anteriores = $config['pagina_publica']['imagens'] ?? [];
                $imagens = $novas + array_diff_key($anteriores, array_filter($remover));
                // Os dois enquadramentos da capa compartilham o mesmo arquivo.
                $ajustes = [];
                foreach (array_keys($imagens) as $campo) {
                    foreach ($campo === 'capa' ? ['capa', 'capa_mobile'] : [$campo] as $chave) {
                        if (isset($recortes[$chave])) {
                            $ajustes[$chave] = array_map('intval', $recortes[$chave]);
                        } elseif (! isset($novas[$campo]) && isset($config['pagina_publica']['recortes'][$chave])) {
                            $ajustes[$chave] = $config['pagina_publica']['recortes'][$chave];
                        }
                    }
                }
                $config['pagina_publica'] = ['cor' => strtoupper($cor), 'imagens' => $imagens, 'recortes' => $ajustes];
                $atual->update(['configuracoes' => $config]);

                return array_values(array_diff($anteriores, $imagens));
            });
        } catch (Throwable $erro) {
            $disco->delete(array_values($novas));
            throw $erro;
        }

        if ($antigas) {
            DB::afterCommit(fn () => $disco->delete($antigas));
        }
    }
}
