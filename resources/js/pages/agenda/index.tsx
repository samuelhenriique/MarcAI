import { Form, Head, router, usePoll } from '@inertiajs/react';
import {
    CheckCheck,
    CreditCard,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ExternalLink,
} from 'lucide-react';
import AgendaController from '@/actions/App/Http/Controllers/AgendaController';
import { useInitials } from '@/hooks/use-initials';
import InputError from '@/components/input-error';
import './agenda.css';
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
import { NovoAgendamento, LinkDoSinal, type Manual } from './novo-agendamento';

type Status = 'pendente' | 'confirmado' | 'cancelado' | 'concluido' | 'faltou';

type Agendamento = {
    id: number;
    /** "AAAA-MM-DD" no fuso do negócio */
    dia: string;
    hora: string;
    fim: string;
    emCurso: boolean;
    status: Status;
    status_rotulo: string;
    servico: string;
    profissional: string;
    cliente: { nome: string; email: string; telefone: string };
    /** O cliente confirmou pelo lembrete do Telegram */
    presenca_confirmada: boolean;
    /** Situação do sinal, quando o serviço cobra um */
    sinal: {
        status: string;
        rotulo: string;
        link: string | null;
        prazo: string;
    } | null;
    /** Só o dono, e só antes do horário */
    pode_cancelar: boolean;
};

type Visao = 'dia' | 'semana';

type Props = {
    manual: Manual | null;
    reservaCriada: number | null;
    visao: Visao;
    data: string;
    dias: string[];
    hoje: string;
    horaAtual: string;
    anterior: string;
    proximo: string;
    agendamentos: Agendamento[];
    podeFiltrar: boolean;
    profissionais: { id: number; nome: string }[];
    profissionalSelecionado: number | null;
    urlPublica: string;
};

const cores: Record<Status, string> = {
    confirmado: 'text-emerald-700 dark:text-emerald-300',
    pendente: 'text-amber-700 dark:text-amber-300',
    cancelado: 'text-muted-foreground',
    concluido: 'text-muted-foreground',
    faltou: 'text-destructive',
};

function total(reservas: Agendamento[]) {
    const quantidade = reservas.filter((a) => a.status !== 'cancelado').length;
    return quantidade === 1 ? '1 reserva' : `${quantidade} reservas`;
}

const mesAno = new Intl.DateTimeFormat('pt-BR', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

export default function Agenda({
    manual,
    reservaCriada,
    visao,
    data,
    dias,
    hoje,
    horaAtual,
    anterior,
    proximo,
    agendamentos,
    podeFiltrar,
    profissionais,
    profissionalSelecionado,
    urlPublica,
}: Props) {
    usePoll(60000);
    const criada = agendamentos.find((a) => a.id === reservaCriada);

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

    const diaria = visao === 'dia';
    const abrirDia = (dia: string) => irPara({ data: dia, visao: 'dia' });
    const titulo = diaria
        ? data === hoje
            ? formatarDiaLongo(data).replace(/^[^,]+/, 'Hoje')
            : formatarDiaLongo(data)
        : `${formatarDiaCurto(dias[0])} a ${formatarDiaCurto(dias[6])}`;

    return (
        <>
            <Head title="Agenda" />
            <div className="agenda mx-auto w-full max-w-7xl p-3 sm:p-5 lg:p-8">
                <div className="controles">
                    <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                        Agenda
                    </h1>
                    <div className="publica">
                        <Button asChild variant="outline">
                            <a
                                href={urlPublica}
                                target="_blank"
                                rel="noreferrer"
                                aria-label="Página de agendamento"
                            >
                                <ExternalLink />
                                <span className="hidden sm:inline">
                                    Página de agendamento
                                </span>
                            </a>
                        </Button>
                        {manual && (
                            <NovoAgendamento
                                manual={manual}
                                data={data}
                                hoje={hoje}
                                filtro={profissionalSelecionado}
                            />
                        )}
                    </div>
                    <div className="periodo flex items-center gap-1">
                        <Button
                            variant="outline"
                            onClick={() => abrirDia(hoje)}
                        >
                            Hoje
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            onClick={() => irPara({ data: anterior })}
                            aria-label="Semana anterior"
                        >
                            <ChevronLeft />
                        </Button>
                        <span className="text-sm font-semibold first-letter:uppercase">
                            {mesAno.format(new Date(data))}
                        </span>
                        <Button
                            variant="ghost"
                            size="icon"
                            onClick={() => irPara({ data: proximo })}
                            aria-label="Próxima semana"
                        >
                            <ChevronRight />
                        </Button>
                    </div>
                    <div className="visao flex rounded-xl bg-muted p-1 dark:bg-[#101012]">
                        {(['dia', 'semana'] as const).map((opcao) => (
                            <button
                                key={opcao}
                                type="button"
                                onClick={() => irPara({ visao: opcao })}
                                aria-pressed={visao === opcao}
                                className="cursor-pointer rounded-lg px-3 py-2 text-sm capitalize hover:bg-accent aria-pressed:bg-card aria-pressed:font-semibold aria-pressed:shadow-sm dark:aria-pressed:bg-muted"
                            >
                                {opcao === 'dia' ? 'Dia' : 'Semana'}
                            </button>
                        ))}
                    </div>
                    {podeFiltrar && (
                        <Select
                            value={String(profissionalSelecionado ?? 'todos')}
                            onValueChange={(valor) =>
                                irPara({
                                    profissional:
                                        valor === 'todos'
                                            ? null
                                            : Number(valor),
                                })
                            }
                        >
                            <SelectTrigger
                                aria-label="Profissional"
                                className="filtro min-w-0 bg-card"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="todos">
                                    Toda a equipe
                                </SelectItem>
                                {profissionais.map((p) => (
                                    <SelectItem key={p.id} value={String(p.id)}>
                                        {p.nome}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                    {diaria && (
                        <div className="dias grid grid-cols-7 gap-1 rounded-2xl border bg-card p-1 sm:p-1.5">
                            {dias.map((dia) => (
                                <button
                                    type="button"
                                    key={dia}
                                    onClick={() => abrirDia(dia)}
                                    aria-label={formatarDiaLongo(dia)}
                                    aria-pressed={dia === data}
                                    aria-current={
                                        dia === hoje ? 'date' : undefined
                                    }
                                    className="cursor-pointer rounded-xl py-2 text-xs text-muted-foreground capitalize hover:bg-accent aria-pressed:bg-primary aria-pressed:text-primary-foreground dark:aria-pressed:text-[#172846]"
                                >
                                    {formatarDiaCurto(dia).slice(0, 3)}
                                    <span className="block text-lg font-semibold tabular-nums">
                                        {dia.slice(-2)}
                                    </span>
                                </button>
                            ))}
                        </div>
                    )}
                    <div className="resumo" aria-live="polite">
                        <h2 className="font-semibold tracking-tight first-letter:uppercase sm:text-lg">
                            {titulo}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {total(agendamentos)}
                            {diaria && data === hoje && ' · ' + horaAtual}
                        </p>
                    </div>
                </div>
                {criada && (
                    <div
                        role="status"
                        className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-accent p-4 text-sm wrap-anywhere"
                    >
                        <span>
                            {criada.cliente.nome} · {criada.hora} ·{' '}
                            {criada.sinal?.link
                                ? 'Aguardando sinal'
                                : criada.status_rotulo}
                        </span>
                        {criada.sinal?.link && (
                            <LinkDoSinal
                                link={criada.sinal.link}
                                prazo={criada.sinal.prazo}
                            />
                        )}
                    </div>
                )}
                <ul className="mt-3 divide-y overflow-hidden rounded-2xl border bg-card">
                    {diaria ? (
                        agendamentos.length ? (
                            agendamentos.map((a) => (
                                <Reserva
                                    key={a.id}
                                    agendamento={a}
                                    mostrarProfissional={podeFiltrar}
                                />
                            ))
                        ) : (
                            <li className="p-10 text-center text-sm text-muted-foreground">
                                Nenhum agendamento neste dia.
                            </li>
                        )
                    ) : (
                        dias.map((dia) => (
                            <li key={dia}>
                                <button
                                    type="button"
                                    className="flex w-full cursor-pointer items-center gap-3 p-4 text-left text-sm hover:bg-muted"
                                    onClick={() => abrirDia(dia)}
                                >
                                    <span className="flex-1 font-medium first-letter:uppercase">
                                        {formatarDiaLongo(dia)}
                                        {dia === hoje && ' · Hoje'}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {total(
                                            agendamentos.filter(
                                                (a) => a.dia === dia,
                                            ),
                                        )}
                                    </span>
                                    <ChevronRight className="size-4" />
                                </button>
                            </li>
                        ))
                    )}
                </ul>
            </div>
        </>
    );
}

function Reserva({
    agendamento: a,
    mostrarProfissional,
}: {
    agendamento: Agendamento;
    mostrarProfissional: boolean;
}) {
    const iniciais = useInitials();
    return (
        <li data-test={`agendamento-${a.id}`}>
            <details className="group">
                <summary
                    className={cn(
                        'reserva cursor-pointer text-sm',
                        a.emCurso
                            ? 'bg-accent shadow-[inset_3px_0_var(--painel-detalhe)]'
                            : 'hover:bg-muted',
                    )}
                >
                    <span className="font-semibold tabular-nums">
                        {a.hora}
                        <span className="sub">{a.fim}</span>
                    </span>
                    <span>
                        <span
                            className={cn(
                                'font-semibold',
                                a.status === 'cancelado' && 'line-through',
                            )}
                        >
                            {a.cliente.nome}
                        </span>
                        <span className="sub">
                            {a.servico}
                            {mostrarProfissional && (
                                <span className="no-celular">
                                    {' '}
                                    · {a.profissional}
                                </span>
                            )}
                        </span>
                    </span>
                    {mostrarProfissional && (
                        <span className="profissional items-center gap-2">
                            <span className="grid size-8 shrink-0 place-items-center rounded-full bg-muted text-xs font-semibold">
                                {iniciais(a.profissional)}
                            </span>
                            {a.profissional}
                        </span>
                    )}
                    <span
                        className={cn(
                            'estado flex items-center gap-1.5 text-xs font-medium',
                            a.emCurso
                                ? 'text-(--painel-detalhe)'
                                : cores[a.status],
                        )}
                    >
                        <span className="size-1.5 rounded-full bg-current" />
                        {a.emCurso ? 'Agora' : a.status_rotulo}
                    </span>
                    <ChevronDown className="seta size-4 text-muted-foreground group-open:rotate-180" />
                </summary>
                <div className="flex flex-wrap items-center gap-4 bg-background p-4 text-sm">
                    <div className="min-w-0 break-all">
                        <p>{a.cliente.telefone}</p>
                        <p className="text-muted-foreground">
                            {a.cliente.email}
                        </p>
                    </div>
                    <div className="grid gap-1 text-xs">
                        {a.sinal &&
                            (a.status !== 'cancelado' ||
                                a.sinal.status === 'reembolsado') && (
                                <p
                                    data-test="sinal"
                                    className={cn(
                                        'flex items-center gap-1',
                                        a.sinal.status === 'aprovado'
                                            ? cores.confirmado
                                            : cores.pendente,
                                    )}
                                >
                                    <CreditCard className="size-4" />
                                    {a.sinal.rotulo}
                                </p>
                            )}
                        {a.presenca_confirmada && a.status !== 'cancelado' && (
                            <p
                                className={cn(
                                    'flex items-center gap-1',
                                    cores.confirmado,
                                )}
                            >
                                <CheckCheck className="size-4" />
                                Presença confirmada
                            </p>
                        )}
                    </div>
                    {a.sinal?.link && (
                        <LinkDoSinal
                            link={a.sinal.link}
                            prazo={a.sinal.prazo}
                        />
                    )}
                    {a.pode_cancelar && <CancelarNoPainel agendamento={a} />}
                </div>
            </details>
        </li>
    );
}

function CancelarNoPainel({ agendamento }: { agendamento: Agendamento }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    className="ml-auto text-destructive"
                    data-test={`cancelar-${agendamento.id}`}
                >
                    Cancelar reserva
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
