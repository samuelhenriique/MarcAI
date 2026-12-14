import { Head, Link } from '@inertiajs/react';
import { CalendarDays, CheckCircle2, Clock, UserRound } from 'lucide-react';
import {
    LembretesTelegram,
    type Telegram,
} from '@/components/publico/lembretes-telegram';
import { Button } from '@/components/ui/button';
import {
    formatarDiaLongo,
    formatarDuracao,
    formatarPreco,
} from '@/lib/formatacao';
import { show } from '@/routes/publico';

type Props = {
    negocio: { nome: string; slug: string; telefone: string | null };
    agendamento: {
        servico: string;
        profissional: string;
        data: string;
        hora: string;
        duracao_minutos: number;
        preco_centavos: number;
        cliente: string;
    };
    linkDeGerenciamento: string;
    telegram: Telegram;
};

export default function Confirmacao({
    negocio,
    agendamento,
    linkDeGerenciamento,
    telegram,
}: Props) {
    return (
        <>
            <Head title="Agendamento confirmado" />

            <div className="flex min-h-screen items-start justify-center bg-muted/40 px-4 py-10 sm:items-center">
                <main className="w-full max-w-md rounded-xl border bg-background p-6 text-center">
                    <CheckCircle2 className="mx-auto size-12 text-green-600 dark:text-green-500" />
                    <h1 className="mt-3 text-xl font-semibold">
                        Agendamento confirmado!
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {agendamento.cliente}, seu horário em {negocio.nome}{' '}
                        está reservado.
                    </p>

                    <dl className="mt-6 grid gap-3 rounded-lg bg-muted p-4 text-left text-sm">
                        <div>
                            <dt className="text-muted-foreground">Serviço</dt>
                            <dd className="font-medium">
                                {agendamento.servico} ·{' '}
                                {formatarPreco(agendamento.preco_centavos)}
                            </dd>
                        </div>
                        <div className="flex items-center gap-2">
                            <CalendarDays className="size-4 text-muted-foreground" />
                            <dd className="first-letter:uppercase">
                                {formatarDiaLongo(agendamento.data)}, às{' '}
                                {agendamento.hora}
                            </dd>
                        </div>
                        <div className="flex items-center gap-2">
                            <Clock className="size-4 text-muted-foreground" />
                            <dd>
                                {formatarDuracao(agendamento.duracao_minutos)}
                            </dd>
                        </div>
                        <div className="flex items-center gap-2">
                            <UserRound className="size-4 text-muted-foreground" />
                            <dd>com {agendamento.profissional}</dd>
                        </div>
                    </dl>

                    <p className="mt-4 text-sm text-muted-foreground">
                        Enviamos a confirmação por e-mail, com um link para ver,
                        cancelar ou remarcar.
                    </p>

                    <Button asChild className="mt-6 w-full">
                        <a href={linkDeGerenciamento}>
                            Ver ou alterar agendamento
                        </a>
                    </Button>

                    <div className="mt-2">
                        <LembretesTelegram telegram={telegram} />
                    </div>

                    <Button asChild variant="outline" className="mt-2 w-full">
                        <Link href={show(negocio.slug)}>
                            Fazer outro agendamento
                        </Link>
                    </Button>
                </main>
            </div>
        </>
    );
}
