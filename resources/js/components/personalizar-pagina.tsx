import { router } from '@inertiajs/react';
import { ExternalLink, ImagePlus, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import NegocioController from '@/actions/App/Http/Controllers/Settings/NegocioController';
import InputError from '@/components/input-error';
import EditorRecorte, { PreviaCapa } from '@/components/editor-recorte';
import {
    ImagemRecortada,
    centralizado,
    type Recortes,
} from '@/components/publico/imagem-recortada';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { temaAgendamento } from '@/lib/tema-agendamento';
import { show } from '@/routes/publico';

export type DadosPagina = {
    aparencia: {
        cor: string;
        imagens: Record<string, string>;
        recortes: Recortes;
    };
    servicos: { id: number; nome: string; ativo: boolean }[];
};

const cores = {
    Marinho: '#172846',
    Cobalto: '#274BD6',
    Cereja: '#B31849',
    Petróleo: '#00747D',
    Mel: '#EEB641',
};

export default function PersonalizarPagina({
    negocio,
    aparencia,
    servicos,
}: DadosPagina & {
    negocio: { nome: string; slug: string; telefone: string | null };
}) {
    const [cor, setCor] = useState(aparencia.cor);
    const [arquivos, setArquivos] = useState<Record<string, File | null>>({});
    const [erros, setErros] = useState<Record<string, string>>({});
    const [salvando, setSalvando] = useState(false);
    const [editor, setEditor] = useState<{
        campo: string;
        nome: string;
        src: string;
    } | null>(null);
    const [ajustes, setAjustes] = useState<Recortes>({});
    const recortes = { ...aparencia.recortes, ...ajustes };
    const urls = useRef(new Map<string, string>());
    useEffect(() => {
        const objetos = urls.current;
        return () => {
            objetos.forEach((url) => URL.revokeObjectURL(url));
        };
    }, []);

    function alterar(campo: string, arquivo: File | null) {
        const antiga = urls.current.get(campo);
        if (antiga) URL.revokeObjectURL(antiga);
        urls.current.delete(campo);
        if (arquivo) urls.current.set(campo, URL.createObjectURL(arquivo));
        setArquivos((atual) => ({ ...atual, [campo]: arquivo }));
        setAjustes((prev) => ({
            ...prev,
            [campo]: centralizado,
            ...(campo === 'capa' ? { capa_mobile: centralizado } : {}),
        }));
        setErros((atual) => ({ ...atual, ['imagens.' + campo]: '' }));
    }

    function imagem(campo: string) {
        return campo in arquivos
            ? urls.current.get(campo)
            : aparencia.imagens[campo];
    }

    function escolher(campo: string, nome: string) {
        const foto = imagem(campo);
        return (
            <div className="space-y-1" key={campo}>
                <div className="flex items-center gap-3">
                    {foto ? (
                        <ImagemRecortada
                            recorte={recortes[campo]}
                            conter={campo === 'logo'}
                            src={foto}
                            className="size-14 shrink-0 rounded-lg border bg-white"
                        />
                    ) : (
                        <div className="grid size-14 shrink-0 place-items-center rounded-lg border border-dashed">
                            <ImagePlus className="size-5 text-muted-foreground" />
                        </div>
                    )}
                    <div className="min-w-0 flex-1">
                        <span className="block text-sm font-medium break-words">
                            {nome}
                        </span>
                        <label className="inline-flex min-h-9 cursor-pointer items-center text-sm underline underline-offset-4 focus-within:ring-2">
                            {foto ? 'Trocar imagem' : 'Enviar imagem'}
                            <input
                                type="file"
                                className="sr-only"
                                aria-label={nome}
                                accept="image/jpeg,image/png,image/webp"
                                onChange={(e) => {
                                    const file = e.target.files?.[0];
                                    e.target.value = '';
                                    if (!file) return;
                                    if (
                                        file.size > 2 * 1024 * 1024 ||
                                        ![
                                            'image/jpeg',
                                            'image/png',
                                            'image/webp',
                                        ].includes(file.type)
                                    ) {
                                        setErros((prev) => ({
                                            ...prev,
                                            ['imagens.' + campo]:
                                                'Use JPG, PNG ou WebP de até 2 MB.',
                                        }));
                                        return;
                                    }
                                    alterar(campo, file);
                                }}
                            />
                        </label>
                        {arquivos[campo] === null &&
                            aparencia.imagens[campo] && (
                                <span className="block text-xs">
                                    Será removida ao salvar
                                </span>
                            )}
                    </div>
                    {foto && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            aria-label={'Ajustar ' + nome}
                            onClick={() =>
                                setEditor({ campo, nome, src: foto })
                            }
                        >
                            Ajustar
                        </Button>
                    )}
                    {foto && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={'Remover imagem de ' + nome}
                            onClick={() => alterar(campo, null)}
                        >
                            <Trash2 />
                        </Button>
                    )}
                </div>
                <InputError message={erros['imagens.' + campo]} />
            </div>
        );
    }

    function limpar() {
        urls.current.forEach((url) => URL.revokeObjectURL(url));
        urls.current.clear();
        setArquivos({});
        setAjustes({});
        setErros({});
    }

    function salvar() {
        const dados = new FormData();
        dados.set('cor', cor);
        for (const [chave, recorte] of Object.entries(ajustes)) {
            if (!imagem(chave === 'capa_mobile' ? 'capa' : chave)) continue;
            for (const [eixo, valor] of Object.entries(recorte)) {
                dados.set(`recortes[${chave}][${eixo}]`, String(valor));
            }
        }
        for (const [campo, arquivo] of Object.entries(arquivos)) {
            if (arquivo) dados.append(`imagens[${campo}]`, arquivo);
            else if (aparencia.imagens[campo])
                dados.append(`remover[${campo}]`, '1');
        }
        setSalvando(true);
        router.post(NegocioController.personalizar.url(), dados, {
            preserveScroll: true,
            onSuccess: limpar,
            onError: (errors) => setErros(errors),
            onFinish: () => setSalvando(false),
        });
    }

    const capa = imagem('capa'),
        logo = imagem('logo');
    const alterada =
        cor !== aparencia.cor ||
        Object.keys(arquivos).length > 0 ||
        Object.keys(ajustes).length > 0;
    return (
        <details className="group rounded-xl border">
            <summary className="cursor-pointer p-4 font-medium">
                Personalizar página pública
                <span className="mt-1 block text-sm font-normal text-muted-foreground">
                    Capa, logotipo, cor principal e fotos dos serviços
                </span>
            </summary>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    salvar();
                }}
            >
                <fieldset
                    disabled={salvando}
                    className="min-w-0 space-y-5 px-4 pb-4"
                >
                    <div
                        style={temaAgendamento(cor)}
                        className="overflow-hidden rounded-xl border"
                    >
                        {capa ? (
                            <div className="grid gap-2 p-3 text-xs font-medium">
                                Desktop
                                <PreviaCapa
                                    src={capa}
                                    mobile={false}
                                    {...{ negocio, logo, recortes }}
                                />
                                Celular
                                <div className="mx-auto w-full max-w-[390px]">
                                    <PreviaCapa
                                        src={capa}
                                        mobile
                                        {...{ negocio, logo, recortes }}
                                    />
                                </div>
                            </div>
                        ) : (
                            <div className="relative flex min-h-32 items-center gap-3 bg-[var(--marca)] p-4 text-[color:var(--sobre-marca)]">
                                {logo && (
                                    <ImagemRecortada
                                        className="relative size-14 shrink-0 rounded-lg bg-white p-1"
                                        src={logo}
                                        conter
                                        recorte={recortes.logo}
                                    />
                                )}
                                <span className="relative font-serif text-2xl break-all">
                                    {negocio.nome}
                                </span>
                            </div>
                        )}
                        <div className="flex items-center justify-between gap-2 p-3 text-sm">
                            <span>Prévia das cores</span>
                            <span className="rounded-lg bg-[var(--marca)] px-4 py-2 font-medium text-[color:var(--sobre-marca)]">
                                Revisar →
                            </span>
                        </div>
                    </div>
                    <div className="space-y-3">
                        <Label htmlFor="cor-principal">Cor principal</Label>
                        <div className="flex flex-wrap items-center gap-2">
                            <Input
                                id="cor-principal"
                                type="color"
                                className="h-10 w-14 cursor-pointer p-1"
                                value={
                                    /^#[0-9a-f]{6}$/i.test(cor)
                                        ? cor
                                        : cores.Marinho
                                }
                                onChange={(e) =>
                                    setCor(e.target.value.toUpperCase())
                                }
                            />
                            <Input
                                className="w-28 font-mono"
                                aria-label="Código hexadecimal"
                                required
                                pattern="#[a-fA-F0-9]{6}"
                                maxLength={7}
                                value={cor}
                                onChange={(e) =>
                                    setCor(e.target.value.toUpperCase())
                                }
                            />
                            {Object.entries(cores).map(([nome, valor]) => (
                                <button
                                    key={nome}
                                    type="button"
                                    title={nome}
                                    aria-label={nome}
                                    aria-pressed={cor === valor}
                                    onClick={() => setCor(valor)}
                                    className="size-7 rounded-full border aria-pressed:ring-2 aria-pressed:ring-foreground aria-pressed:ring-offset-2"
                                    style={{ backgroundColor: valor }}
                                />
                            ))}
                        </div>
                        <InputError message={erros.cor} />
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Use JPG, PNG ou WebP de até 2 MB cada. Envie até 10
                        imagens por vez. Prefira uma capa panorâmica e um
                        logotipo quadrado.
                    </p>
                    {escolher('capa', 'Foto de capa')}
                    {escolher('logo', 'Logotipo')}
                    <div className="space-y-3 border-t pt-4">
                        <h3 className="font-medium">Imagens dos serviços</h3>
                        {servicos.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                Cadastre um serviço para adicionar uma foto.
                            </p>
                        )}
                        {servicos.map((s) =>
                            escolher(
                                'servico_' + s.id,
                                s.nome + (s.ativo ? '' : ' (inativo)'),
                            ),
                        )}
                    </div>
                    <InputError message={erros.imagens ?? erros.remover} />
                    <InputError
                        message={
                            Object.entries(erros).find(([k]) =>
                                k.startsWith('recortes'),
                            )?.[1]
                        }
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        <Button disabled={!alterada || salvando}>
                            {salvando ? 'Salvando…' : 'Salvar aparência'}
                        </Button>
                        {alterada && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    limpar();
                                    setCor(aparencia.cor);
                                }}
                            >
                                Descartar
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <a
                                href={show.url(negocio.slug)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                Ver página pública <ExternalLink />
                            </a>
                        </Button>
                    </div>
                </fieldset>
            </form>
            {editor && (
                <EditorRecorte
                    {...editor}
                    {...{ negocio, logo, recortes }}
                    fechar={() => setEditor(null)}
                    aplicar={(novos) => {
                        setAjustes((prev) => ({ ...prev, ...novos }));
                        setEditor(null);
                    }}
                />
            )}
        </details>
    );
}
