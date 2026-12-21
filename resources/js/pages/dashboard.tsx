import { Head, Link, usePage, usePoll } from '@inertiajs/react';
import { Check, Circle, Copy, ExternalLink } from 'lucide-react';
import { useState } from 'react';
import DesempenhoPainel, {
    type DiaPainel,
} from '@/components/desempenho-painel';
import './dashboard.css';
import { Button } from '@/components/ui/button';
import { formatarDiaCurto, formatarDiaLongo } from '@/lib/formatacao';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as agenda } from '@/routes/agenda';
import { index as profissionais } from '@/routes/profissionais';
import { create as novoServico } from '@/routes/servicos';

type Atendimento = {
    id: number;
    dia: string;
    hora: string;
    fim: string;
    cliente: string;
    servico: string;
    profissional: string;
    status: string;
    status_rotulo: string;
    passou: boolean;
    profissional_id: number;
    emCurso: boolean;
};

type Props = {
    /** "2026-12-21 09:40", no fuso do negócio */
    agora: string;
    ehDono: boolean;
    desempenho: DiaPainel[] | null;
    hoje: Atendimento[];
    proximos: Atendimento[];
    resumo: { restoDaSemana: number; aguardandoSinal: number };
    configuracao: {
        servicos: boolean;
        profissionais: boolean;
        horarios: boolean;
    } | null;
    urlPublica: string;
};

function saudacao(hora: number): string {
    if (hora < 12) {
        return 'Bom dia';
    }

    return hora < 18 ? 'Boa tarde' : 'Boa noite';
}

export default function Dashboard({
    agora,
    desempenho,
    ehDono,
    hoje,
    proximos,
    resumo,
    configuracao,
    urlPublica,
}: Props) {
    const { auth } = usePage().props;
    const [dia, horaAtual] = agora.split(' ');
    const primeiroNome = auth.user.nome.split(' ')[0];
    usePoll(60000);
    const [filtro, setFiltro] = useState('');
    const [ocultar, setOcultar] = useState(false);
    const equipe = new Map(
        hoje.map((a) => [String(a.profissional_id), a.profissional]),
    );
    const selecionado = equipe.has(filtro) ? filtro : '';
    const agendaHoje = hoje.filter(
        (a) => !selecionado || String(a.profissional_id) === selecionado,
    );
    const visiveis = agendaHoje.filter((a) => !ocultar || !a.passou);
    const atuais = agendaHoje.filter((a) => a.emCurso);
    const seguintes = agendaHoje.filter(
        (a) => a.status === 'confirmado' && a.hora > horaAtual,
    );
    const proximosHoje = seguintes.filter((a) => a.hora === seguintes[0].hora);
    const faltaConfigurar =
        configuracao && Object.values(configuracao).some((feito) => !feito);

    return (
        <>
            <Head title="Início" />

            <div className="painel-inicio mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-7">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-semibold tracking-tight">
                            {saudacao(Number(horaAtual.slice(0, 2)))},{' '}
                            {primeiroNome}
                        </h1>
                        <p className="mt-1 text-muted-foreground first-letter:uppercase">
                            {formatarDiaLongo(dia)}
                        </p>
                    </div>
                    {ehDono && <LinkDaPagina url={urlPublica} />}
                </header>

                {faltaConfigurar && configuracao && (
                    <PrimeirosPassos configuracao={configuracao} />
                )}

                {ehDono && desempenho && <DesempenhoPainel dias={desempenho} />}
                <section aria-labelledby="titulo-hoje" className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="titulo-hoje" className="text-lg font-semibold">
                            Agenda de hoje
                        </h2>
                        <div className="flex flex-wrap items-center gap-3">
                            {ehDono && equipe.size > 1 && (
                                <select
                                    aria-label="Profissional da agenda de hoje"
                                    value={selecionado}
                                    onChange={(e) => setFiltro(e.target.value)}
                                >
                                    <option value="">Toda a equipe</option>
                                    {[...equipe].map(([id, nome]) => (
                                        <option key={id} value={id}>
                                            {nome}
                                        </option>
                                    ))}
                                </select>
                            )}
                            <Link
                                href={agenda()}
                                className="text-sm font-medium text-primary hover:underline"
                            >
                                Abrir agenda →
                            </Link>
                        </div>
                    </div>
                    <div className="destaques">
                        <Destaque
                            titulo={'Agora · ' + horaAtual}
                            lista={atuais}
                            mostrarProfissional={ehDono}
                            vazio="Sem reserva confirmada neste horário"
                        />
                        <Destaque
                            titulo="A seguir"
                            lista={proximosHoje}
                            mostrarProfissional={ehDono}
                            vazio="Sem outros horários confirmados hoje"
                        />
                    </div>
                    <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
                        <div className="caixa">
                            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <h3>Hoje · {agendaHoje.length}</h3>
                                <button
                                    type="button"
                                    aria-pressed={ocultar}
                                    className="rounded-lg bg-muted px-3 py-2 text-xs font-medium"
                                    onClick={() => setOcultar(!ocultar)}
                                >
                                    {ocultar
                                        ? 'Mostrar anteriores'
                                        : 'Ocultar anteriores'}
                                </button>
                            </div>
                            {visiveis.length === 0 ? (
                                <p className="py-8 text-sm text-muted-foreground">
                                    {agendaHoje.length
                                        ? 'Nenhum horário restante.'
                                        : 'Nenhum atendimento hoje.'}
                                </p>
                            ) : (
                                <ol>
                                    {visiveis.map((a) => (
                                        <LinhaDeHoje
                                            key={a.id}
                                            atendimento={a}
                                            proximo={proximosHoje.includes(a)}
                                            mostrarProfissional={ehDono}
                                        />
                                    ))}
                                </ol>
                            )}
                        </div>
                        <aside className="flex flex-col gap-4">
                            <dl className="grid grid-cols-2 gap-px overflow-hidden rounded-lg border bg-border lg:grid-cols-1">
                                <Numero
                                    rotulo="No resto da semana"
                                    valor={resumo.restoDaSemana}
                                />
                                <Numero
                                    rotulo="Aguardando sinal"
                                    valor={resumo.aguardandoSinal}
                                    alerta={resumo.aguardandoSinal > 0}
                                />
                            </dl>

                            <section
                                className="caixa"
                                aria-labelledby="titulo-proximos"
                            >
                                <h2
                                    id="titulo-proximos"
                                    className="mb-3 text-lg font-semibold"
                                >
                                    Próximos dias
                                </h2>
                                {proximos.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        Nada marcado depois de hoje.
                                    </p>
                                ) : (
                                    <ul className="flex flex-col divide-y">
                                        {proximos.map((a) => (
                                            <li key={a.id} className="py-2.5">
                                                <p className="text-sm">
                                                    <time className="font-medium">
                                                        {formatarDiaCurto(
                                                            a.dia,
                                                        )}
                                                        , {a.hora}
                                                    </time>
                                                    <span className="text-muted-foreground">
                                                        {' '}
                                                        {a.cliente}
                                                    </span>
                                                </p>
                                                <p className="text-sm text-muted-foreground">
                                                    {a.servico}
                                                    {ehDono &&
                                                        `, com ${a.profissional}`}
                                                </p>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        </aside>
                    </div>
                </section>
            </div>
        </>
    );
}

function Destaque({
    titulo,
    lista,
    mostrarProfissional,
    vazio,
}: {
    titulo: string;
    lista: Atendimento[];
    mostrarProfissional: boolean;
    vazio: string;
}) {
    return (
        <div>
            <span className="text-sm text-slate-300">{titulo}</span>
            {lista.length === 0 ? (
                <p className="mt-2 text-sm">{vazio}</p>
            ) : (
                lista.map((a) => (
                    <div className="mt-2" key={a.id}>
                        <p className="font-serif text-xl">{a.cliente}</p>
                        <p className="text-sm text-slate-200">
                            {a.hora} – {a.fim} · {a.servico}
                            {mostrarProfissional && ' · ' + a.profissional}
                        </p>
                    </div>
                ))
            )}
        </div>
    );
}

function LinhaDeHoje({
    atendimento: a,
    proximo,
    mostrarProfissional,
}: {
    atendimento: Atendimento;
    proximo: boolean;
    mostrarProfissional: boolean;
}) {
    return (
        <li
            className={cn(
                'flex items-center gap-3 border-b py-3 last:border-b-0',
                a.passou && 'text-muted-foreground',
            )}
        >
            <time className="w-12 shrink-0 text-sm tabular-nums">
                <span
                    className={cn('font-semibold', proximo && 'text-primary')}
                >
                    {a.hora}
                </span>
                <span className="block text-xs text-muted-foreground">
                    {' '}
                    {a.fim}
                </span>
            </time>
            <div className="min-w-0 flex-1">
                <p className="truncate font-medium">{a.cliente}</p>
                <p className="truncate text-sm text-muted-foreground">
                    {a.servico}
                    {mostrarProfissional && `, com ${a.profissional}`}
                </p>
            </div>
            {(a.status !== 'confirmado' || a.emCurso || proximo) && (
                <span className="max-w-24 rounded-xl bg-muted px-2 py-1 text-center text-xs">
                    {a.emCurso
                        ? 'Agora'
                        : proximo
                          ? 'A seguir'
                          : a.status_rotulo}
                </span>
            )}
        </li>
    );
}

function Numero({
    rotulo,
    valor,
    alerta = false,
}: {
    rotulo: string;
    valor: number;
    alerta?: boolean;
}) {
    return (
        <div className="flex flex-col-reverse gap-0.5 bg-card px-4 py-3">
            <dt className="text-sm text-muted-foreground">{rotulo}</dt>
            <dd
                className={cn(
                    'text-2xl font-bold tabular-nums',
                    alerta && 'text-primary',
                )}
            >
                {valor}
            </dd>
        </div>
    );
}

function LinkDaPagina({ url }: { url: string }) {
    const [copiado, setCopiado] = useState(false);

    async function copiar() {
        await navigator.clipboard.writeText(url);
        setCopiado(true);
        setTimeout(() => setCopiado(false), 2000);
    }

    return (
        <div className="flex gap-2">
            <Button variant="outline" onClick={copiar}>
                {copiado ? <Check /> : <Copy />}
                {copiado ? 'Link copiado' : 'Copiar link público'}
            </Button>
            <Button variant="ghost" size="icon" asChild>
                <a
                    href={url}
                    target="_blank"
                    rel="noreferrer"
                    aria-label="Abrir a página de agendamento"
                >
                    <ExternalLink />
                </a>
            </Button>
        </div>
    );
}

function PrimeirosPassos({
    configuracao,
}: {
    configuracao: NonNullable<Props['configuracao']>;
}) {
    const passos = [
        {
            feito: configuracao.servicos,
            texto: 'Cadastre um serviço, com preço e duração',
            href: novoServico(),
        },
        {
            feito: configuracao.profissionais,
            texto: 'Diga quais profissionais fazem cada serviço',
            href: profissionais(),
        },
        {
            feito: configuracao.horarios,
            texto: 'Defina os dias e horários de atendimento',
            href: profissionais(),
        },
    ];

    return (
        <section
            className="rounded-lg border border-tinta/30 bg-accent/60 p-5"
            aria-labelledby="titulo-primeiros-passos"
        >
            <h2 id="titulo-primeiros-passos" className="font-semibold">
                Falta pouco para receber agendamentos
            </h2>
            <ol className="mt-3 flex flex-col gap-2">
                {passos.map((passo) => (
                    <li key={passo.texto} className="flex items-center gap-2">
                        {passo.feito ? (
                            <Check className="size-4 text-tinta" />
                        ) : (
                            <Circle className="size-4 text-muted-foreground" />
                        )}
                        {passo.feito ? (
                            <span className="text-muted-foreground line-through">
                                {passo.texto}
                            </span>
                        ) : (
                            <Link
                                href={passo.href}
                                className="font-medium text-primary hover:underline"
                            >
                                {passo.texto}
                            </Link>
                        )}
                    </li>
                ))}
            </ol>
        </section>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Início',
            href: dashboard(),
        },
    ],
};
