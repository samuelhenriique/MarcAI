import { Head, Link, usePage } from '@inertiajs/react';
import { Check, Circle, Copy, ExternalLink } from 'lucide-react';
import { useState } from 'react';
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
};

type Props = {
    /** "2026-12-21 09:40", no fuso do negócio */
    agora: string;
    ehDono: boolean;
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
    // O próximo atendimento de hoje leva o marca-texto
    const proximoDeHoje = hoje.find((a) => !a.passou)?.id;
    const faltaConfigurar =
        configuracao && Object.values(configuracao).some((feito) => !feito);

    return (
        <>
            <Head title="Início" />

            <div className="mx-auto flex w-full max-w-5xl flex-col gap-8 p-4 md:p-8">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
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

                <div className="grid gap-8 lg:grid-cols-[1fr_18rem]">
                    <section aria-labelledby="titulo-hoje">
                        <div className="mb-3 flex items-baseline justify-between">
                            <h2
                                id="titulo-hoje"
                                className="text-lg font-semibold"
                            >
                                Hoje
                                <span className="ml-2 text-sm font-normal text-muted-foreground">
                                    {hoje.length === 1
                                        ? '1 atendimento'
                                        : `${hoje.length} atendimentos`}
                                </span>
                            </h2>
                            <Link
                                href={agenda()}
                                className="text-sm font-medium text-primary hover:underline"
                            >
                                Abrir a agenda
                            </Link>
                        </div>

                        <div className="rounded-lg border bg-card">
                            {hoje.length === 0 ? (
                                <div className="flex flex-col items-start gap-1 px-5 py-10">
                                    <p className="font-medium">
                                        Nenhum atendimento hoje.
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        Os agendamentos feitos pelo link
                                        aparecem aqui assim que o cliente
                                        confirma.
                                    </p>
                                </div>
                            ) : (
                                <ol>
                                    {hoje.map((atendimento) => (
                                        <LinhaDeHoje
                                            key={atendimento.id}
                                            atendimento={atendimento}
                                            proximo={
                                                atendimento.id === proximoDeHoje
                                            }
                                            mostrarProfissional={ehDono}
                                        />
                                    ))}
                                </ol>
                            )}
                        </div>
                    </section>

                    <aside className="flex flex-col gap-8">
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

                        <section aria-labelledby="titulo-proximos">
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
                                                    {formatarDiaCurto(a.dia)},{' '}
                                                    {a.hora}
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
            </div>
        </>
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
                'flex items-center gap-4 border-b px-5 py-3 last:border-b-0',
                a.passou && 'text-muted-foreground',
            )}
        >
            <time className="w-24 shrink-0 text-sm tabular-nums">
                <span
                    className={cn(
                        'font-semibold',
                        proximo && 'marca-texto px-1',
                    )}
                >
                    {a.hora}
                </span>
                <span className="text-muted-foreground"> {a.fim}</span>
            </time>
            <div className="min-w-0 flex-1">
                <p className="truncate font-medium">{a.cliente}</p>
                <p className="truncate text-sm text-muted-foreground">
                    {a.servico}
                    {mostrarProfissional && `, com ${a.profissional}`}
                </p>
            </div>
            {a.status !== 'confirmado' && (
                <span className="shrink-0 rounded-full border px-2 py-0.5 text-xs">
                    {a.status_rotulo}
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
                    alerta && 'text-tinta',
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
                {copiado ? 'Link copiado' : 'Copiar o link da página'}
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
