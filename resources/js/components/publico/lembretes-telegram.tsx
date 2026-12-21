import { router } from '@inertiajs/react';
import { MailCheck, Send } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';

export type Telegram = {
    /** Endereço que manda o link de ativação para o e-mail do agendamento. */
    enviar: string;
} | null;

/**
 * Botão para o cliente receber os lembretes no Telegram (24 e 2 horas antes).
 *
 * O link do bot vai para o e-mail do agendamento, e não aparece aqui: quem agendou
 * pode ter usado o e-mail de outra pessoa, e o chat fica ligado ao dono do e-mail.
 */
export function LembretesTelegram({ telegram }: { telegram: Telegram }) {
    const [estado, setEstado] = useState<'parado' | 'enviando' | 'enviado'>(
        'parado',
    );
    const [erro, setErro] = useState<string | null>(null);

    if (!telegram) {
        return null;
    }

    if (estado === 'enviado') {
        return (
            <p
                className="flex items-center justify-center gap-1.5 text-center text-sm text-muted-foreground"
                data-test="telegram-enviado"
            >
                <MailCheck className="size-4 shrink-0 text-green-600 dark:text-green-500" />
                Enviamos o link para o seu e-mail. Abra por lá e toque em
                Iniciar.
            </p>
        );
    }

    const pedir = () => {
        setErro(null);
        router.post(
            telegram.enviar,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setEstado('enviando'),
                onSuccess: () => setEstado('enviado'),
                onError: (erros) => {
                    setEstado('parado');
                    setErro(erros.telegram ?? 'Não deu para enviar agora.');
                },
            },
        );
    };

    return (
        <div className="grid gap-1.5">
            <Button
                type="button"
                variant="outline"
                className="w-full"
                disabled={estado === 'enviando'}
                onClick={pedir}
                data-test="ligar-telegram"
            >
                <Send />
                Receber lembretes no Telegram
            </Button>
            <p className="text-center text-xs text-muted-foreground">
                {erro ??
                    'Mandamos um link para o seu e-mail. Avisamos 24 horas e 2 horas antes, e você confirma ou cancela pelo Telegram.'}
            </p>
        </div>
    );
}
