import { Form, Head, Link, router } from '@inertiajs/react';
import {
    CheckCheck,
    CreditCard,
    ChevronLeft,
    ChevronRight,
    ExternalLink,
} from 'lucide-react';
import AgendaController from '@/actions/App/Http/Controllers/AgendaController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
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
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatarDiaCurto, formatarDiaLongo } from '@/lib/formatacao';
import { cn } from '@/lib/utils';
import { index } from '@/routes/agenda';

type Status = 'pendente' | 'confirmado' | 'cancelado' | 'concluido' | 'faltou';

type Agendamento = {
    id: number;
    /** "AAAA-MM-DD" no fuso do negócio */
    dia: string;
    hora: string;
    fim: string;
    status: Status;
    status_rotulo: string;
    servico: string;
    profissional: string;
    cliente: { nome: string; email: string; telefone: string };
    /** O cliente confirmou pelo lembrete do Telegram */
    presenca_confirmada: boolean;
    /** Situação do sinal, quando o serviço cobra um */
    sinal: { status: string; rotulo: string } | null;
    /** Só o dono, e só antes do horário */
    pode_cancelar: boolean;
};

type Visao = 'dia' | 'semana';

type Props = {
    visao: Visao;
    data: string;
    dias: string[];
    hoje: string;
    anterior: string;
    proximo: string;
    agendamentos: Agendamento[];
    podeFiltrar: boolean;
    profissionais: { id: number; nome: string }[];
    profissionalSelecionado: number | null;
    urlPublica: string;
};

const VARIANTE_DO_STATUS: Record<
    Status,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    confirmado: 'default',
    pendente: 'secondary',
    concluido: 'secondary',
    cancelado: 'outline',
    faltou: 'destructive',
};

export default function Agenda({
    visao,
    data,
    dias,
    hoje,
    anterior,
    proximo,
    agendamentos,
    podeFiltrar,
    profissionais,
    profissionalSelecionado,
    urlPublica,
}: Props) {
    function irPara(alteracoes: {
        data?: string;
        visao?: Visao;
        profissional?: number | null;
    }) {
        const profissional =
            alteracoes.profissional !== undefined
                ? alteracoes.profissional
                : profissionalSelecionado;

        router.get(
            index.url(),
            {
                data: alteracoes.data ?? data,
                visao: alteracoes.visao ?? visao,
                ...(profissional && { profissional }),
            },
            { preserveState: true, preserveScroll: true },
        );
    }

    const titulo =
        visao === 'dia'
            ? formatarDiaLongo(data)
            : `${formatarDiaCurto(dias[0])} a ${formatarDiaCurto(dias[dias.length - 1])}`;

    return (
        <>
            <Head title="Agenda" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Agenda"
                        description={
                            podeFiltrar
                                ? 'Os agendamentos de todos os profissionais'
                                : 'Os seus agendamentos'
                        }
                    />

                    <Button asChild variant="outline">
                        <a href={urlPublica} target="_blank" rel="noreferrer">
                            <ExternalLink />
                            Página de agendamento
                        </a>
                    </Button>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <div className="flex items-center gap-1">
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => irPara({ data: anterior })}
                            aria-label={
                                visao === 'dia'
                                    ? 'Dia anterior'
                                    : 'Semana anterior'
                            }
                        >
                            <ChevronLeft />
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => irPara({ data: hoje })}
                        >
                            Hoje
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => irPara({ data: proximo })}
                            aria-label={
                                visao === 'dia'
                                    ? 'Próximo dia'
                                    : 'Próxima semana'
                            }
                        >
                            <ChevronRight />
                        </Button>
                    </div>

                    <div className="flex rounded-md border p-0.5">
                        {(['dia', 'semana'] as const).map((opcao) => (
                            <button
                                key={opcao}
                                type="button"
                                onClick={() => irPara({ visao: opcao })}
                                aria-pressed={visao === opcao}
                                className={cn(
                                    'rounded px-3 py-1 text-sm capitalize',
                                    visao === opcao
                                        ? 'bg-primary text-primary-foreground'
                                        : 'hover:bg-accent',
                                )}
                            >
                                {opcao}
                            </button>
                        ))}
                    </div>

                    {podeFiltrar && (
                        <Select
                            value={
                                profissionalSelecionado
                                    ? String(profissionalSelecionado)
                                    : 'todos'
                            }
                            onValueChange={(valor) =>
                                irPara({
                                    profissional:
                                        valor === 'todos'
                                            ? null
                                            : Number(valor),
                                })
                            }
                        >
                            <SelectTrigger className="w-52">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="todos">
                                    Todos os profissionais
                                </SelectItem>
                                {profissionais.map((profissional) => (
                                    <SelectItem
                                        key={profissional.id}
                                        value={String(profissional.id)}
                                    >
                                        {profissional.nome}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </div>

                <h2 className="text-lg font-medium first-letter:uppercase">
                    {titulo}
                </h2>

                {visao === 'dia' ? (
                    <ListaDoDia
                        agendamentos={agendamentos}
                        mostrarProfissional={podeFiltrar}
                    />
                ) : (
                    <div className="grid gap-4 lg:grid-cols-7">
                        {dias.map((dia) => (
                            <section key={dia} className="min-w-0">
                                <Link
                                    href={index.url({
                                        query: {
                                            data: dia,
                                            visao: 'dia',
                                            ...(profissionalSelecionado && {
                                                profissional:
                                                    profissionalSelecionado,
                                            }),
                                        },
                                    })}
                                    className={cn(
                                        'mb-2 block text-sm font-medium capitalize hover:underline',
                                        dia === hoje && 'text-primary',
                                    )}
                                >
                                    {formatarDiaCurto(dia)}
                                </Link>
                                <ListaDoDia
                                    agendamentos={agendamentos.filter(
                                        (a) => a.dia === dia,
                                    )}
                                    mostrarProfissional={podeFiltrar}
                                    compacta
                                />
                            </section>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

function ListaDoDia({
    agendamentos,
    mostrarProfissional,
    compacta = false,
}: {
    agendamentos: Agendamento[];
    mostrarProfissional: boolean;
    compacta?: boolean;
}) {
    if (agendamentos.length === 0) {
        return (
            <div
                className={cn(
                    'rounded-xl border border-dashed text-center text-sm text-muted-foreground',
                    compacta ? 'p-3' : 'p-10',
                )}
            >
                {compacta ? 'Livre' : 'Nenhum agendamento neste dia.'}
            </div>
        );
    }

    return (
        <ul className="divide-y rounded-xl border">
            {agendamentos.map((agendamento) => (
                <li
                    key={agendamento.id}
                    className={cn(
                        'flex gap-3',
                        compacta ? 'flex-col p-2.5' : 'flex-wrap p-4',
                        agendamento.status === 'cancelado' && 'opacity-60',
                    )}
                    data-test={`agendamento-${agendamento.id}`}
                >
                    <div className={cn(!compacta && 'w-24 shrink-0')}>
                        <p className="font-medium tabular-nums">
                            {agendamento.hora}
                        </p>
                        <p className="text-xs text-muted-foreground tabular-nums">
                            até {agendamento.fim}
                        </p>
                    </div>
                    <div className="min-w-0 flex-1">
                        <p
                            className={cn(
                                'font-medium',
                                agendamento.status === 'cancelado' &&
                                    'line-through',
                            )}
                        >
                            {agendamento.cliente.nome}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {agendamento.servico}
                            {mostrarProfissional &&
                                ` · ${agendamento.profissional}`}
                        </p>
                        {agendamento.sinal &&
                            (agendamento.status !== 'cancelado' ||
                                agendamento.sinal.status === 'reembolsado') && (
                                <p
                                    className={
                                        'mt-0.5 flex items-center gap-1 text-xs ' +
                                        (agendamento.sinal.status === 'aprovado'
                                            ? 'text-green-700 dark:text-green-500'
                                            : 'text-amber-700 dark:text-amber-500')
                                    }
                                    data-test="sinal"
                                >
                                    <CreditCard className="size-3.5" />
                                    {agendamento.sinal.rotulo}
                                </p>
                            )}
                        {agendamento.presenca_confirmada &&
                            agendamento.status !== 'cancelado' && (
                                <p className="mt-0.5 flex items-center gap-1 text-xs text-green-700 dark:text-green-500">
                                    <CheckCheck className="size-3.5" />
                                    Presença confirmada
                                </p>
                            )}
                        {!compacta && (
                            <p className="mt-0.5 text-sm break-all text-muted-foreground">
                                {agendamento.cliente.telefone} ·{' '}
                                {agendamento.cliente.email}
                            </p>
                        )}
                    </div>
                    <div className="flex items-start gap-2">
                        <Badge variant={VARIANTE_DO_STATUS[agendamento.status]}>
                            {agendamento.status_rotulo}
                        </Badge>
                        {agendamento.pode_cancelar && !compacta && (
                            <CancelarNoPainel agendamento={agendamento} />
                        )}
                    </div>
                </li>
            ))}
        </ul>
    );
}

function CancelarNoPainel({ agendamento }: { agendamento: Agendamento }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    className="h-6 px-2 text-xs"
                    data-test={`cancelar-${agendamento.id}`}
                >
                    Cancelar
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Cancelar o agendamento?</DialogTitle>
                <DialogDescription>
                    {agendamento.cliente.nome}, {agendamento.servico} às{' '}
                    {agendamento.hora}. O horário fica livre e o cliente recebe
                    um e-mail avisando.
                </DialogDescription>
                <Form
                    {...AgendaController.cancelar.form(agendamento.id)}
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

Agenda.layout = {
    breadcrumbs: [{ title: 'Agenda', href: index() }],
};
