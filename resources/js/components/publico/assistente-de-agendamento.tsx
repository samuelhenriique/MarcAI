import { router } from '@inertiajs/react';
import { Bot, RotateCcw, Send, Sparkles } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

export type Conversa = {
    mensagens: { autor: 'cliente' | 'assistente'; texto: string }[];
    /** O que o assistente propôs; só o botão "Confirmar" executa. */
    proposta: {
        tipo: 'agendar' | 'remarcar' | 'cancelar';
        resumo: string[];
    } | null;
    limiteAtingido: boolean;
};

type Props = {
    conversa: Conversa;
    urls: { enviar: string; confirmar: string; recomecar: string };
    /** Primeira mensagem do assistente, antes de o cliente escrever. */
    saudacao: string;
    sugestoes: string[];
    /** "cartao": bloco na página. "painel": dentro da janela flutuante, sem título. */
    variante?: 'cartao' | 'painel';
    /** Rosto ao lado das mensagens do assistente (o padrão é um ícone). */
    avatar?: ReactNode;
};

const ROTULO_DO_BOTAO = {
    agendar: 'Confirmar agendamento',
    remarcar: 'Confirmar nova data',
    cancelar: 'Confirmar cancelamento',
} as const;

/**
 * Chat com o assistente de IA. A conversa fica na sessão do servidor; aqui só
 * mostramos os textos e o resumo da proposta com o botão de confirmar.
 */
export function AssistenteDeAgendamento({
    conversa: inicial,
    urls,
    saudacao,
    sugestoes,
    variante = 'cartao',
    avatar,
}: Props) {
    const painel = variante === 'painel';
    const [conversa, setConversa] = useState<Conversa>(inicial);
    const [texto, setTexto] = useState('');
    const [enviando, setEnviando] = useState(false);
    const [erro, setErro] = useState<string | null>(null);
    const fim = useRef<HTMLDivElement>(null);

    useEffect(() => {
        fim.current?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }, [conversa, enviando]);

    async function postar(url: string, corpo?: object) {
        const resposta = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': tokenCsrf(),
            },
            credentials: 'same-origin',
            body: JSON.stringify(corpo ?? {}),
        });
        const dados = await resposta.json().catch(() => ({}));

        if (!resposta.ok) {
            throw new Error(
                dados.erro ??
                    dados.errors?.mensagem?.[0] ??
                    (resposta.status === 429
                        ? 'Muitas mensagens seguidas. Espere um minuto.'
                        : 'Não foi possível falar com o assistente agora.'),
            );
        }

        return dados;
    }

    async function enviar(mensagem: string) {
        const limpa = mensagem.trim();

        if (!limpa || enviando) {
            return;
        }

        setErro(null);
        setEnviando(true);
        setTexto('');
        // Mostra a mensagem do cliente na hora; a resposta traz a conversa inteira
        setConversa((atual) => ({
            ...atual,
            mensagens: [...atual.mensagens, { autor: 'cliente', texto: limpa }],
        }));

        try {
            setConversa(await postar(urls.enviar, { mensagem: limpa }));
        } catch (e) {
            setErro((e as Error).message);
            setConversa((atual) => ({
                ...atual,
                mensagens: atual.mensagens.slice(0, -1),
            }));
            setTexto(limpa);
        } finally {
            setEnviando(false);
        }
    }

    async function confirmar() {
        setErro(null);
        setEnviando(true);

        try {
            const { redirecionar } = await postar(urls.confirmar);
            router.visit(redirecionar);
        } catch (e) {
            setErro((e as Error).message);
            setEnviando(false);
        }
    }

    async function recomecar() {
        setErro(null);
        setConversa(await postar(urls.recomecar).catch(() => inicial));
    }

    function aoEnviar(evento: FormEvent) {
        evento.preventDefault();
        void enviar(texto);
    }

    const vazia = conversa.mensagens.length === 0;

    return (
        <section
            className={cn(
                'flex flex-col gap-3',
                painel
                    ? 'min-h-0 flex-1 p-4'
                    : 'rounded-xl border bg-background p-4',
            )}
            data-test="assistente"
        >
            <div
                className={cn(
                    'flex items-center justify-between gap-2',
                    painel && (vazia ? 'hidden' : 'justify-end'),
                )}
            >
                {!painel && (
                    <h2 className="flex items-center gap-2 font-medium">
                        <Sparkles className="size-4 text-primary" />
                        Prefere conversar?
                    </h2>
                )}
                {!vazia && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={recomecar}
                        disabled={enviando}
                    >
                        <RotateCcw className="size-3.5" />
                        Recomeçar
                    </Button>
                )}
            </div>

            <div
                className={cn(
                    'flex flex-col gap-2 overflow-y-auto',
                    painel ? 'min-h-0 flex-1' : 'max-h-96',
                )}
                aria-live="polite"
            >
                <Balao autor="assistente" texto={saudacao} avatar={avatar} />
                {conversa.mensagens.map((mensagem, i) => (
                    <Balao key={i} {...mensagem} avatar={avatar} />
                ))}
                {enviando && (
                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                        <Spinner /> Pensando…
                    </p>
                )}
                <div ref={fim} />
            </div>

            {conversa.proposta && !enviando && (
                <div
                    className="flex flex-col gap-3 rounded-lg border border-primary/40 bg-primary/5 p-3"
                    data-test="proposta"
                >
                    <ul className="flex flex-col gap-1 text-sm">
                        {conversa.proposta.resumo.map((linha) => (
                            <li key={linha}>{linha}</li>
                        ))}
                    </ul>
                    <Button
                        type="button"
                        onClick={confirmar}
                        variant={
                            conversa.proposta.tipo === 'cancelar'
                                ? 'destructive'
                                : 'default'
                        }
                    >
                        {ROTULO_DO_BOTAO[conversa.proposta.tipo]}
                    </Button>
                </div>
            )}

            {vazia && (
                <div className="flex flex-wrap gap-2">
                    {sugestoes.map((sugestao) => (
                        <Button
                            key={sugestao}
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => enviar(sugestao)}
                            disabled={enviando}
                        >
                            {sugestao}
                        </Button>
                    ))}
                </div>
            )}

            {erro && (
                <p className="text-sm text-destructive" role="alert">
                    {erro}
                </p>
            )}

            {conversa.limiteAtingido ? (
                <p className="text-sm text-muted-foreground">
                    Esta conversa chegou ao limite de mensagens. Toque em
                    “Recomeçar” ou use o formulário.
                </p>
            ) : (
                <form onSubmit={aoEnviar} className="flex gap-2">
                    <Input
                        value={texto}
                        onChange={(e) => setTexto(e.target.value)}
                        placeholder="Escreva sua mensagem"
                        maxLength={1000}
                        disabled={enviando}
                        aria-label="Mensagem para o assistente"
                    />
                    <Button
                        type="submit"
                        size="icon"
                        disabled={enviando || !texto.trim()}
                        aria-label="Enviar"
                    >
                        <Send className="size-4" />
                    </Button>
                </form>
            )}

            <p className="text-xs text-muted-foreground">
                Assistente com IA: confira o resumo antes de confirmar.
            </p>
        </section>
    );
}

function Balao({
    autor,
    texto,
    avatar,
}: Conversa['mensagens'][number] & { avatar?: ReactNode }) {
    const doCliente = autor === 'cliente';

    return (
        <div
            className={cn(
                'flex max-w-[85%] gap-2 rounded-lg px-3 py-2 text-sm whitespace-pre-line',
                doCliente
                    ? 'self-end bg-primary text-primary-foreground'
                    : 'self-start bg-muted',
            )}
        >
            {!doCliente &&
                (avatar ?? <Bot className="mt-0.5 size-4 shrink-0" />)}
            <span>{texto}</span>
        </div>
    );
}

/** O Laravel manda o token CSRF no cookie XSRF-TOKEN. */
function tokenCsrf(): string {
    const cookie = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.split('=')[1]) : '';
}
