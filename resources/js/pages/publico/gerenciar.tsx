import { Form, Head, Link } from '@inertiajs/react';
import {
    CalendarClock,
    CalendarDays,
    CalendarX2,
    CheckCircle2,
    Clock,
    CreditCard,
    Info,
    TriangleAlert,
    UserRound,
} from 'lucide-react';
import AssistenteController from '@/actions/App/Http/Controllers/AssistenteController';
import GerenciarAgendamentoController from '@/actions/App/Http/Controllers/GerenciarAgendamentoController';
import PagamentoDoSinalController from '@/actions/App/Http/Controllers/PagamentoDoSinalController';
import InputError from '@/components/input-error';
import {
    AssistenteDeAgendamento,
    type Conversa,
} from '@/components/publico/assistente-de-agendamento';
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
    sinal: Sinal | null;
    aviso: Aviso | null;
    telegram: Telegram;
    /** null quando o assistente de IA não está configurado. */
    assistente: Conversa | null;
};

type Sinal = {
    valor_centavos: number;
    status:
        | 'aguardando'
        | 'aprovado'
        | 'reembolsado'
        | 'expirado'
        | 'cancelado';
    pode_pagar: boolean;
    /** "14:30": até quando o horário fica reservado */
    expira_as: string;
};

type Aviso =
    | 'cancelado'
    | 'remarcado'
    | 'reservado'
    | 'pago'
    | 'pagamento_pendente'
    | 'erro_no_pagamento';

/**
 * Página do link que o cliente recebe por e-mail: detalhes, cancelar e remarcar.
 */
export default function Gerenciar({
    negocio,
    token,
    agendamento,
    podeAlterar,
    prazo,
    sinal,
    aviso,
    telegram,
    assistente,
}: Props) {
    const cancelado = agendamento.status === 'cancelado';

    return (
        <>
            <Head title={`Seu agendamento em ${negocio.nome}`} />

            <div className="flex min-h-screen items-start justify-center bg-muted/40 px-4 py-10 sm:items-center">
                <main className="w-full max-w-md rounded-xl border bg-background p-6">
                    {aviso && <MensagemDeAviso aviso={aviso} sinal={sinal} />}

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

                    {sinal && (
                        <BlocoDoSinal
                            sinal={sinal}
                            token={token}
                            cancelado={cancelado}
                        />
                    )}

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
                                <CancelarAgendamento
                                    token={token}
                                    sinalPago={
                                        sinal?.status === 'aprovado'
                                            ? sinal.valor_centavos
                                            : null
                                    }
                                />
                            </div>
                            <p className="mt-3 text-center text-xs text-muted-foreground">
                                Dá para cancelar ou remarcar por aqui {prazo}.
                            </p>

                            {assistente && (
                                <div className="mt-5">
                                    <AssistenteDeAgendamento
                                        conversa={assistente}
                                        urls={{
                                            enviar: AssistenteController.enviarPeloLink.url(
                                                token,
                                            ),
                                            confirmar:
                                                AssistenteController.confirmarPeloLink.url(
                                                    token,
                                                ),
                                            recomecar:
                                                AssistenteController.recomecarPeloLink.url(
                                                    token,
                                                ),
                                        }}
                                        saudacao={`Oi, ${agendamento.cliente.split(' ')[0]}! Posso remarcar ou cancelar este agendamento para você. É só dizer o que precisa.`}
                                        sugestoes={[
                                            'Quero remarcar',
                                            'Quais horários tem na próxima semana?',
                                            'Quero cancelar',
                                        ]}
                                    />
                                </div>
                            )}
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

function CancelarAgendamento({
    token,
    sinalPago,
}: {
    token: string;
    /** Valor do sinal pago, que volta para o cliente. */
    sinalPago: number | null;
}) {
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
                    {sinalPago !== null &&
                        ` O sinal de ${formatarPreco(sinalPago)} será devolvido pelo Mercado Pago.`}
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

function MensagemDeAviso({
    aviso,
    sinal,
}: {
    aviso: Aviso;
    sinal: Sinal | null;
}) {
    const mensagens: Record<
        Aviso,
        { texto: string; tom: 'ok' | 'info' | 'alerta' }
    > = {
        cancelado: {
            texto: 'Agendamento cancelado. Enviamos a confirmação por e-mail.',
            tom: 'ok',
        },
        remarcado: {
            texto: 'Agendamento remarcado. Enviamos os novos dados por e-mail.',
            tom: 'ok',
        },
        reservado: {
            texto: `Horário reservado! Pague o sinal até ${sinal?.expira_as ?? ''} para confirmar.`,
            tom: 'info',
        },
        pago: {
            texto: 'Sinal pago e agendamento confirmado. Enviamos a confirmação por e-mail.',
            tom: 'ok',
        },
        pagamento_pendente: {
            texto: 'Ainda não recebemos a aprovação do pagamento. Se você já pagou, pode levar alguns instantes: recarregue a página.',
            tom: 'alerta',
        },
        erro_no_pagamento: {
            texto: 'Não deu para abrir o pagamento agora. Tente de novo em instantes.',
            tom: 'alerta',
        },
    };
    const { texto, tom } = mensagens[aviso];
    const Icone =
        tom === 'ok' ? CheckCircle2 : tom === 'info' ? Info : TriangleAlert;

    return (
        <div
            className={
                'mb-5 flex items-center gap-2 rounded-lg border p-3 text-sm ' +
                (tom === 'ok'
                    ? 'border-green-600/30 bg-green-600/10'
                    : tom === 'info'
                      ? 'border-sky-600/30 bg-sky-600/10'
                      : 'border-amber-500/40 bg-amber-500/10')
            }
            data-test="aviso"
        >
            <Icone
                className={
                    'size-4 shrink-0 ' +
                    (tom === 'ok'
                        ? 'text-green-600 dark:text-green-500'
                        : tom === 'info'
                          ? 'text-sky-600 dark:text-sky-400'
                          : 'text-amber-600 dark:text-amber-500')
                }
            />
            {texto}
        </div>
    );
}

/**
 * O sinal: botão para pagar enquanto a reserva vale, ou a situação do pagamento.
 */
function BlocoDoSinal({
    sinal,
    token,
    cancelado,
}: {
    sinal: Sinal;
    token: string;
    cancelado: boolean;
}) {
    const valor = formatarPreco(sinal.valor_centavos);

    if (sinal.pode_pagar) {
        return (
            <div className="mt-5 rounded-lg border p-4" data-test="pagar-sinal">
                <p className="font-medium">Sinal de {valor}</p>
                <p className="mt-1 text-sm text-muted-foreground">
                    Pague até as {sinal.expira_as} para confirmar o agendamento.
                    Depois disso, a reserva é cancelada e o horário fica livre.
                </p>
                <Form
                    {...PagamentoDoSinalController.pagar.form(token)}
                    className="mt-3"
                >
                    {({ processing }) => (
                        <Button
                            className="w-full"
                            disabled={processing}
                            data-test="pagar"
                        >
                            <CreditCard />
                            Pagar com Mercado Pago
                        </Button>
                    )}
                </Form>
            </div>
        );
    }

    const situacao: Record<Sinal['status'], string | null> = {
        aguardando:
            'O prazo para pagar o sinal acabou. A reserva será cancelada.',
        aprovado: `Sinal de ${valor} pago.`,
        reembolsado: `Sinal de ${valor} devolvido pelo Mercado Pago.`,
        expirado:
            'A reserva foi cancelada porque o sinal não foi pago a tempo.',
        cancelado: null,
    };
    const texto = situacao[sinal.status];

    if (!texto || (cancelado && sinal.status === 'aguardando')) {
        return null;
    }

    return (
        <p
            className="mt-4 flex items-center gap-2 text-sm text-muted-foreground"
            data-test="situacao-sinal"
        >
            <CreditCard className="size-4 shrink-0" />
            {texto}
        </p>
    );
}
