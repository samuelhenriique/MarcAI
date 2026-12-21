import { X } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    AssistenteDeAgendamento,
    type Conversa,
} from '@/components/publico/assistente-de-agendamento';
import {
    AvatarRecepcionista,
    NOME_DA_RECEPCIONISTA,
} from '@/components/publico/avatar-recepcionista';
import { cn } from '@/lib/utils';

type Props = {
    conversa: Conversa;
    urls: { enviar: string; confirmar: string; recomecar: string };
    negocio: string;
    /** O convite do balão, antes de abrir. */
    convite: string;
    saudacao: string;
    sugestoes: string[];
    /** Posição do botão, para ficar acima de barras fixas da página (no celular). */
    className?: string;
};

/** Quem fechou o convite não o vê de novo nesta visita. */
const CHAVE_DO_CONVITE = 'marcai:convite-da-recepcionista-fechado';

/**
 * A assistente de IA como uma recepcionista no canto inferior esquerdo, no estilo dos
 * botões de WhatsApp: o rosto, um balão de convite e, ao tocar, o chat num painel.
 * A Bia é fictícia, e o painel diz que é uma assistente virtual.
 */
export function RecepcionistaFlutuante({
    conversa,
    urls,
    negocio,
    convite,
    saudacao,
    sugestoes,
    className,
}: Props) {
    const emAndamento = conversa.mensagens.length > 0;
    const [aberto, setAberto] = useState(false);
    const [mostrarConvite, setMostrarConvite] = useState(false);

    // O convite aparece depois de um instante, se o cliente ainda não conversou nem fechou
    useEffect(() => {
        if (emAndamento || sessionStorage.getItem(CHAVE_DO_CONVITE)) {
            return;
        }

        const aparece = window.setTimeout(() => setMostrarConvite(true), 1500);
        // Some sozinho depois de um tempo, para não ficar cobrindo a página
        const some = window.setTimeout(() => setMostrarConvite(false), 12000);

        return () => {
            window.clearTimeout(aparece);
            window.clearTimeout(some);
        };
    }, [emAndamento]);

    useEffect(() => {
        if (!aberto) {
            return;
        }

        const aoTeclar = (evento: KeyboardEvent) => {
            if (evento.key === 'Escape') {
                setAberto(false);
            }
        };

        window.addEventListener('keydown', aoTeclar);

        return () => window.removeEventListener('keydown', aoTeclar);
    }, [aberto]);

    function abrir() {
        setMostrarConvite(false);
        setAberto(true);
    }

    function fecharConvite() {
        setMostrarConvite(false);
        sessionStorage.setItem(CHAVE_DO_CONVITE, '1');
    }

    return (
        <>
            {/* O painel fica sempre montado (só escondido), para a conversa não se perder ao fechar */}
            <div
                role="dialog"
                aria-modal="false"
                aria-label={`Conversa com ${NOME_DA_RECEPCIONISTA}, assistente virtual de ${negocio}`}
                hidden={!aberto}
                className={cn(
                    'fixed z-50 flex flex-col overflow-hidden border bg-background text-foreground shadow-2xl',
                    // Celular: folha que sobe de baixo. Computador: janela no canto
                    'inset-x-0 bottom-0 h-[85dvh] rounded-t-2xl',
                    'sm:inset-x-auto sm:right-4 sm:bottom-4 sm:h-[min(620px,calc(100dvh-32px))] sm:w-[380px] sm:rounded-2xl',
                    !aberto && 'hidden',
                )}
                data-test="painel-da-recepcionista"
            >
                <div className="flex items-center gap-3 border-b px-4 py-3">
                    <span className="relative">
                        <AvatarRecepcionista className="size-10" />
                        <span className="absolute right-0 bottom-0 size-2.5 rounded-full bg-green-500 ring-2 ring-background" />
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="font-semibold">{NOME_DA_RECEPCIONISTA}</p>
                        <p className="truncate text-xs text-muted-foreground">
                            Assistente virtual de {negocio}
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={() => setAberto(false)}
                        className="rounded-md p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                        aria-label="Fechar a conversa"
                    >
                        <X className="size-5" />
                    </button>
                </div>
                <AssistenteDeAgendamento
                    variante="painel"
                    conversa={conversa}
                    urls={urls}
                    saudacao={saudacao}
                    sugestoes={sugestoes}
                    avatar={<AvatarRecepcionista className="size-6" />}
                />
            </div>

            {!aberto && (
                <div
                    className={cn(
                        'fixed right-3 bottom-3 z-40 flex flex-row-reverse items-end gap-2 sm:right-4 sm:bottom-4',
                        className,
                    )}
                >
                    <button
                        type="button"
                        onClick={abrir}
                        className="relative shrink-0 rounded-full shadow-lg ring-2 ring-background transition-transform hover:scale-105 focus-visible:ring-primary focus-visible:outline-none sm:ring-4"
                        aria-label={`Conversar com ${NOME_DA_RECEPCIONISTA}, a assistente virtual`}
                        data-test="abrir-recepcionista"
                    >
                        <AvatarRecepcionista className="size-12 sm:size-14" />
                        <span className="absolute right-0 bottom-0 size-3 rounded-full bg-green-500 ring-2 ring-background sm:size-3.5" />
                    </button>

                    {mostrarConvite && (
                        <div
                            className="relative mb-1 max-w-[200px] rounded-2xl rounded-br-sm border bg-background py-2 pr-7 pl-3 text-xs text-foreground shadow-lg motion-safe:animate-in motion-safe:fade-in motion-safe:slide-in-from-bottom-2 sm:mb-2 sm:max-w-[250px] sm:p-3 sm:pr-8 sm:text-sm"
                            data-test="convite-da-recepcionista"
                        >
                            <button
                                type="button"
                                onClick={abrir}
                                className="text-left"
                            >
                                <span className="block font-semibold">
                                    {NOME_DA_RECEPCIONISTA}
                                </span>
                                {convite}
                            </button>
                            <button
                                type="button"
                                onClick={fecharConvite}
                                className="absolute top-2 right-2 rounded p-0.5 text-muted-foreground hover:text-foreground"
                                aria-label="Fechar o convite"
                            >
                                <X className="size-3.5" />
                            </button>
                        </div>
                    )}
                </div>
            )}
        </>
    );
}
