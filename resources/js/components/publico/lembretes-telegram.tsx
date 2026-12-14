import { BellRing, Send } from 'lucide-react';
import { Button } from '@/components/ui/button';

export type Telegram = {
    /** Abre o bot já com o código do agendamento; null se o bot não estiver configurado. */
    link: string | null;
    /** O cliente já ligou o Telegram neste negócio. */
    ativo: boolean;
};

/**
 * Botão para o cliente ligar o Telegram e receber os lembretes (24 e 2 horas antes).
 */
export function LembretesTelegram({ telegram }: { telegram: Telegram }) {
    if (telegram.ativo) {
        return (
            <p
                className="flex items-center justify-center gap-1.5 text-sm text-muted-foreground"
                data-test="telegram-ativo"
            >
                <BellRing className="size-4 text-green-600 dark:text-green-500" />
                Lembretes ativos no Telegram
            </p>
        );
    }

    if (!telegram.link) {
        return null;
    }

    return (
        <div className="grid gap-1.5">
            <Button asChild variant="outline" className="w-full">
                <a
                    href={telegram.link}
                    target="_blank"
                    rel="noreferrer"
                    data-test="ligar-telegram"
                >
                    <Send />
                    Receber lembretes no Telegram
                </a>
            </Button>
            <p className="text-center text-xs text-muted-foreground">
                Abre o Telegram: toque em Iniciar. Avisamos 24 horas e 2 horas
                antes, e você confirma ou cancela por lá.
            </p>
        </div>
    );
}
