import { Form, Head, Link } from '@inertiajs/react';
import {
    CalendarClock,
    CalendarDays,
    CalendarX2,
    CheckCircle2,
    Clock,
    UserRound,
} from 'lucide-react';
import GerenciarAgendamentoController from '@/actions/App/Http/Controllers/GerenciarAgendamentoController';
import InputError from '@/components/input-error';
import {
    LembretesTelegram,
    type Telegram,
} from '@/components/publico/lembretes-telegram';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    formatarDiaLongo,
    formatarDuracao,
    formatarPreco,
} from '@/lib/formatacao';
import { remarcar } from '@/routes/gerenciar';
import { show } from '@/routes/publico';

type Props = {
    negocio: { nome: string; slug: string; telefone: string | null };
    token: string;
    agendamento: {
        servico: string;
        profissional: string;
        data: string;
        hora: string;
        duracao_minutos: number;
        preco_centavos: number;
        cliente: string;
        status: string;
        status_rotulo: string;
    };
    podeAlterar: boolean;
    /** "até 24 horas antes do horário" */
    prazo: string;
    aviso: 'cancelado' | 'remarcado' | null;
    telegram: Telegram;
};

/**
 * Página do link que o cliente recebe por e-mail: detalhes, cancelar e remarcar.
 */
export default function Gerenciar({
    negocio,
    token,
    agendamento,
    podeAlterar,
    prazo,
    aviso,
    telegram,
}: Props) {
    const cancelado = agendamento.status === 'cancelado';

    return (
        <>
            <Head title={`Seu agendamento em ${negocio.nome}`} />

            <div className="flex min-h-screen items-start justify-center bg-muted/40 px-4 py-10 sm:items-center">
                <main className="w-full max-w-md rounded-xl border bg-background p-6">
                    {aviso && (
                        <div
                            className="mb-5 flex items-center gap-2 rounded-lg border border-green-600/30 bg-green-600/10 p-3 text-sm"
                            data-test="aviso"
                        >
                            <CheckCircle2 className="size-4 shrink-0 text-green-600 dark:text-green-500" />
                            {aviso === 'cancelado'
                                ? 'Agendamento cancelado. Enviamos a confirmação por e-mail.'
                                : 'Agendamento remarcado. Enviamos os novos dados por e-mail.'}
                        </div>
                    )}

                    <div className="flex items-start justify-between gap-3">
                        <div>
                            <p className="text-sm text-muted-foreground">
                                {negocio.nome}
                            </p>
                            <h1 className="text-xl font-semibold">
                                Seu agendamento
                            </h1>
                        </div>
                        <Badge variant={cancelado ? 'destructive' : 'outline'}>
                            {agendamento.status_rotulo}
                        </Badge>
                    </div>

                    <dl
                        className={
                            'mt-5 grid gap-3 rounded-lg bg-muted p-4 text-sm' +
                            (cancelado ? ' opacity-60' : '')
                        }
                    >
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

                    {podeAlterar ? (
                        <>
                            <div className="mt-5 grid gap-2 sm:grid-cols-2">
                                <Button asChild>
                                    <Link
                                        href={remarcar(token)}
                                        data-test="remarcar"
                                    >
                                        <CalendarClock />
                                        Remarcar
                                    </Link>
                                </Button>
                                <CancelarAgendamento token={token} />
                            </div>
                            <p className="mt-3 text-center text-xs text-muted-foreground">
                                Dá para cancelar ou remarcar por aqui {prazo}.
                            </p>
                        </>
                    ) : (
                        <p className="mt-5 text-sm text-muted-foreground">
                            {cancelado
                                ? 'Este agendamento foi cancelado.'
                                : agendamento.status === 'confirmado' ||
                                    agendamento.status === 'pendente'
                                  ? `O prazo para alterar por aqui já passou (${prazo}).`
                                  : 'Este agendamento não pode mais ser alterado.'}
                            {negocio.telefone &&
                                !cancelado &&
                                ` Para mudar algo, fale com ${negocio.nome} pelo telefone ${negocio.telefone}.`}
                        </p>
                    )}

                    {!cancelado && (
                        <div className="mt-4">
                            <LembretesTelegram telegram={telegram} />
                        </div>
                    )}

                    {cancelado && (
                        <Button
                            asChild
                            variant="outline"
                            className="mt-5 w-full"
                        >
                            <Link href={show(negocio.slug)}>
                                Agendar outro horário
                            </Link>
                        </Button>
                    )}
                </main>
            </div>
        </>
    );
}

function CancelarAgendamento({ token }: { token: string }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="outline" data-test="cancelar">
                    <CalendarX2 />
                    Cancelar
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Cancelar o agendamento?</DialogTitle>
                <DialogDescription>
                    O horário fica livre para outra pessoa. Se mudar de ideia,
                    será preciso agendar de novo.
                </DialogDescription>
                <Form
                    {...GerenciarAgendamentoController.cancelar.form(token)}
                    options={{ preserveScroll: true }}
                >
                    {({ processing, errors }) => (
                        <>
                            <InputError message={errors.agendamento} />
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button variant="secondary" type="button">
                                        Voltar
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                    data-test="confirmar-cancelamento"
                                >
                                    Cancelar agendamento
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
