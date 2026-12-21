import { useId, useState } from 'react';
import { formatarDiaCurto } from '@/lib/formatacao';

export type DiaPainel = {
    dia: string;
    valor: number;
    reservas: number;
    sinais: number;
    devolucoes: number;
    servicos: Record<string, number>;
};

const moeda = new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
});
const reais = (centavos: number) => moeda.format(centavos / 100);
const indicadores = {
    valor: 'Valor da agenda',
    sinais: 'Sinais aprovados',
    reservas: 'Reservas',
    ticket: 'Ticket estimado',
};
type Indicador = keyof typeof indicadores;
function valor(d: DiaPainel, k: Indicador) {
    return k === 'ticket' ? (d.reservas ? d.valor / d.reservas : 0) : d[k];
}
function formato(n: number, k: Indicador) {
    return k === 'reservas' ? String(n) : reais(n);
}

function Tendencia({
    valores,
    indice,
}: {
    valores: number[];
    indice?: number;
}) {
    const id = useId();
    const altura = indice === undefined ? 36 : 150;
    const max = Math.max(...valores, 1);
    const pontos = valores.map((n, i) => [
        valores.length === 1 ? 200 : (i * 400) / (valores.length - 1),
        altura - 4 - ((altura - 10) * n) / max,
    ]);
    const linha = 'M' + pontos.map((p) => p.join(',')).join(' L');
    return (
        <svg
            aria-hidden="true"
            width="100%"
            height={altura}
            viewBox={`0 0 400 ${altura}`}
            preserveAspectRatio="none"
            className="overflow-visible"
        >
            <defs>
                <linearGradient id={id} x1="0" y1="0" x2="0" y2="1">
                    <stop stopColor="currentColor" stopOpacity=".22" />
                    <stop
                        offset="1"
                        stopColor="currentColor"
                        stopOpacity=".015"
                    />
                </linearGradient>
            </defs>
            {indice !== undefined &&
                [6, altura / 2, altura - 4].map((y) => (
                    <path
                        key={y}
                        d={`M0 ${y}H400`}
                        stroke="currentColor"
                        opacity=".14"
                        strokeDasharray="3 4"
                    />
                ))}
            {valores.length > 1 && (
                <path
                    d={linha + ' L400 ' + altura + ' H0Z'}
                    fill={`url(#${id})`}
                />
            )}
            <path
                d={linha}
                fill="none"
                stroke="currentColor"
                strokeWidth={indice === undefined ? 1.6 : 2.4}
                vectorEffect="non-scaling-stroke"
                strokeLinejoin="round"
            />
            {indice !== undefined && (
                <line
                    x1={pontos[indice][0]}
                    x2={pontos[indice][0]}
                    y1={pontos[indice][1]}
                    y2={altura - 4}
                    stroke="currentColor"
                    opacity=".4"
                />
            )}
        </svg>
    );
}

export default function DesempenhoPainel({ dias }: { dias: DiaPainel[] }) {
    const [periodo, setPeriodo] = useState('7');
    const [metrica, setMetrica] = useState<Indicador>('valor');
    const [dia, setDia] = useState<string>();
    const mes = dias[dias.length - 1].dia.slice(0, 7);
    const serie =
        periodo === 'mes'
            ? dias.filter((d) => d.dia.startsWith(mes))
            : dias.slice(-Number(periodo));
    const soma = (k: 'valor' | 'reservas' | 'sinais' | 'devolucoes') =>
        serie.reduce((total, d) => total + d[k], 0);
    const reservas = soma('reservas');
    const totais = {
        valor: soma('valor'),
        sinais: soma('sinais'),
        reservas,
        ticket: reservas ? soma('valor') / reservas : 0,
    };
    const notas = {
        valor: 'Preços atuais dos serviços',
        sinais: reais(soma('devolucoes')) + ' devolvidos',
        reservas: 'Confirmadas e concluídas',
        ticket: 'Por reserva',
    };
    const servicos = new Map<string, number>();
    for (const d of serie)
        for (const [nome, q] of Object.entries(d.servicos))
            servicos.set(nome, (servicos.get(nome) ?? 0) + q);
    const ranking = [...servicos].sort((a, b) => b[1] - a[1]).slice(0, 5);
    const indice = serie.findIndex((d) => d.dia === dia);
    const ativo = indice < 0 ? serie.length - 1 : indice;
    const valores = serie.map((d) => valor(d, metrica));
    const pico = Math.max(...valores);
    const x = serie.length === 1 ? 50 : (ativo * 100) / (serie.length - 1);
    const periodoTexto =
        serie[0].dia.slice(8) +
        '/' +
        serie[0].dia.slice(5, 7) +
        ' a ' +
        serie.at(-1)!.dia.slice(8) +
        '/' +
        serie.at(-1)!.dia.slice(5, 7);

    return (
        <section aria-label="Desempenho do negócio" className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold tracking-tight">
                    Visão geral{' '}
                    <span className="ml-1 text-sm font-normal text-muted-foreground">
                        {periodoTexto}
                    </span>
                </h2>
                <select
                    aria-label="Período de desempenho"
                    value={periodo}
                    onChange={(e) => {
                        setPeriodo(e.target.value);
                        setDia(undefined);
                    }}
                >
                    <option value="7">Últimos 7 dias</option>
                    <option value="30">Últimos 30 dias</option>
                    <option value="mes">Este mês</option>
                </select>
            </div>
            <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                {(Object.keys(indicadores) as Indicador[]).map((k) => (
                    <button
                        key={k}
                        type="button"
                        className="indicador"
                        aria-pressed={metrica === k}
                        onClick={() => setMetrica(k)}
                    >
                        <span className="text-sm font-medium">
                            {indicadores[k]}
                        </span>
                        <strong className="my-1 block text-xl tracking-tight tabular-nums sm:text-2xl">
                            {k === 'ticket' && !reservas
                                ? '—'
                                : formato(totais[k], k)}
                        </strong>
                        <span className="block text-xs opacity-80">
                            {notas[k]}
                        </span>
                        <Tendencia valores={serie.map((d) => valor(d, k))} />
                    </button>
                ))}
            </div>
            <div className="grid gap-4 lg:grid-cols-[minmax(0,1.65fr)_minmax(240px,1fr)]">
                <div className="caixa min-w-0">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <h3>{indicadores[metrica]}</h3>
                        <output className="text-sm tabular-nums">
                            {formatarDiaCurto(serie[ativo].dia)} ·{' '}
                            <b>
                                {metrica === 'ticket' && !serie[ativo].reservas
                                    ? '—'
                                    : formato(valores[ativo], metrica)}
                            </b>
                        </output>
                    </div>
                    <div className="mt-4 text-xs text-muted-foreground">
                        Pico diário · {formato(pico, metrica)}
                    </div>
                    <div
                        className="relative mx-1 text-(--painel-detalhe)"
                        onPointerMove={(e) => {
                            if (e.pointerType !== 'mouse') return;
                            const rect =
                                e.currentTarget.getBoundingClientRect();
                            const i = Math.round(
                                Math.min(
                                    1,
                                    Math.max(
                                        0,
                                        (e.clientX - rect.left) / rect.width,
                                    ),
                                ) *
                                    (serie.length - 1),
                            );
                            setDia(serie[i].dia);
                        }}
                    >
                        <Tendencia valores={valores} indice={ativo} />
                        <span
                            aria-hidden="true"
                            className="absolute size-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-card bg-current"
                            style={{
                                left: x + '%',
                                top:
                                    146 -
                                    (140 * valores[ativo]) / Math.max(1, pico),
                            }}
                        />
                        <input
                            type="range"
                            className="absolute inset-0 h-full w-full cursor-crosshair opacity-0"
                            min={0}
                            max={serie.length - 1}
                            value={ativo}
                            aria-label="Consultar dia no gráfico"
                            aria-valuetext={
                                formatarDiaCurto(serie[ativo].dia) +
                                ' ' +
                                formato(valores[ativo], metrica)
                            }
                            onChange={(e) =>
                                setDia(serie[Number(e.target.value)].dia)
                            }
                        />
                    </div>
                    <div className="mt-2 flex justify-between text-xs text-muted-foreground">
                        {serie
                            .filter(
                                (_, i) =>
                                    i === 0 ||
                                    i === serie.length - 1 ||
                                    (serie.length >= 5 &&
                                        i %
                                            Math.ceil(
                                                (serie.length - 1) / 4,
                                            ) ===
                                            0),
                            )
                            .map((d) => (
                                <span key={d.dia}>
                                    {d.dia.slice(8)}/{d.dia.slice(5, 7)}
                                </span>
                            ))}
                    </div>
                </div>
                <div className="caixa">
                    <h3>Serviços mais agendados</h3>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Participação nas reservas do período
                    </p>
                    {ranking.length === 0 ? (
                        <p className="mt-8 text-sm text-muted-foreground">
                            Sem reservas confirmadas ou concluídas neste
                            período.
                        </p>
                    ) : (
                        <ol className="mt-4 grid gap-4">
                            {ranking.map(([nome, q]) => (
                                <li key={nome}>
                                    <div className="mb-1 flex items-baseline justify-between gap-2 text-sm">
                                        <span className="wrap-anywhere">
                                            {nome}
                                        </span>
                                        <b>{q}</b>
                                    </div>
                                    <div className="h-2 rounded-full bg-muted">
                                        <div
                                            className="h-full rounded-full bg-(--painel-detalhe)"
                                            style={{
                                                width:
                                                    (q * 100) / reservas + '%',
                                            }}
                                        />
                                    </div>
                                </li>
                            ))}
                        </ol>
                    )}
                </div>
            </div>
            <p className="text-xs text-muted-foreground">
                Valor da agenda e ticket estimados pelos preços atuais. Os
                sinais são contabilizados pela data do pagamento e as devoluções
                pela data do reembolso.
            </p>
        </section>
    );
}
