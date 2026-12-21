import { Head, router } from '@inertiajs/react';
import {
    Brush,
    Layers,
    Scissors,
    Sparkles,
    Tag,
    ArrowRight,
    ArrowLeft,
    CalendarDays,
    Check,
    Plus,
    Star,
    X,
    ChevronLeft,
    ChevronRight,
    Clock,
    MapPin,
    Phone,
    Search,
    Store,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useRef, useState, useSyncExternalStore } from 'react';
import type { CSSProperties } from 'react';
import AssistenteController from '@/actions/App/Http/Controllers/AssistenteController';
import type { Conversa } from '@/components/publico/assistente-de-agendamento';
import { RecepcionistaFlutuante } from '@/components/publico/recepcionista-flutuante';
import RevisaoAgendamento from '@/components/publico/revisao-agendamento';
import {
    ImagemRecortada,
    type Recorte,
    type Recortes,
} from '@/components/publico/imagem-recortada';
import {
    Dialog,
    DialogTrigger,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    formatarDiaCurto,
    formatarDiaLongo,
    formatarDuracao,
    formatarPreco,
    somarDias,
} from '@/lib/formatacao';
import { temaAgendamento } from '@/lib/tema-agendamento';
import { show } from '@/routes/publico';
import './agendar.css';

type Servico = {
    categoria: string;
    destaque: boolean;
    componentes: number[];
    recorte: Recorte | null;
    imagem: string | null;
    id: number;
    nome: string;
    descricao: string | null;
    duracao_minutos: number;
    preco_centavos: number;
    /** 0 quando o serviço não cobra sinal. */
    sinal_centavos: number;
};

type Profissional = {
    id: number;
    nome: string;
    foto: string | null;
};

type Horario = {
    /** "09:30" */
    hora: string;
    /** "2026-12-14 09:30", no fuso do negócio: é o que vai no formulário. */
    valor: string;
};

type Selecao = {
    servico: number | null;
    /** null = qualquer profissional */
    profissional: number | null;
    data: string | null;
};

type Props = {
    selecionados: number[];
    negocio: {
        nome: string;
        slug: string;
        telefone: string | null;
        endereco: string | null;
        horario_funcionamento: string | null;
        capa: string | null;
        logo: string | null;
        recortes: Recortes;
        cor: string;
    };
    servicos: Servico[];
    profissionais: Profissional[];
    selecao: Selecao;
    hoje: string;
    ultimoDia: string;
    /** Dias da semana (0 = domingo) em que alguém atende a seleção. */
    diasDeAtendimento: number[];
    horarios: Horario[];
    /** null quando o assistente de IA não está configurado. */
    assistente: Conversa | null;
};

type Painel = 'reserva' | 'negocio';

// As fotos da demonstração pertencem apenas à barbearia do seeder.
const fotosExemplo = new Map([
    ['Corte masculino', 0],
    ['Avaliação de calvície', 0],
    ['Barba', 1],
    ['Corte e barba', 2],
]);
const fotosPorCategoria = new Map([
    ['Cabelo', 0],
    ['Barba', 1],
    ['Combos', 2],
    ['Cuidados', 0],
]);
const equipeExemplo = new Map([
    ['Dono Exemplo', 0],
    ['Carlos', 1],
    ['Profissional Exemplo', 2],
]);

function LocalEHorarios({ negocio }: Pick<Props, 'negocio'>) {
    if (!negocio.endereco && !negocio.horario_funcionamento) return null;
    return (
        <div className="grid min-w-0 gap-4 text-sm wrap-anywhere">
            {negocio.endereco && (
                <div className="flex items-start gap-3">
                    <MapPin aria-hidden className="mt-0.5 size-4 shrink-0" />
                    <div>
                        <b>Endereço</b>
                        <p>{negocio.endereco}</p>
                        <a
                            className="inline-block pt-1 font-medium underline underline-offset-4"
                            target="_blank"
                            rel="noreferrer"
                            href={
                                'https://www.google.com/maps/search/?api=1&query=' +
                                encodeURIComponent(negocio.endereco)
                            }
                        >
                            Como chegar
                        </a>
                    </div>
                </div>
            )}
            {negocio.horario_funcionamento && (
                <div className="flex items-start gap-3">
                    <Clock aria-hidden className="mt-0.5 size-4 shrink-0" />
                    <div>
                        <b>Horário de funcionamento</b>
                        <p className="whitespace-pre-line">
                            {negocio.horario_funcionamento}
                        </p>
                    </div>
                </div>
            )}
        </div>
    );
}

function normalizar(texto: string) {
    return texto.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();
}

function partes(s: Servico) {
    return s.componentes.length ? s.componentes : [s.id];
}

function melhorCombo(servicos: Servico[], itens: Servico[]) {
    const precos = new Map(itens.map((s) => [s.id, s.preco_centavos]));
    return servicos
        .filter(
            (s) =>
                s.componentes.length >= 2 &&
                s.componentes.every((id) => precos.has(id)),
        )
        .map((combo) => ({
            combo,
            economia:
                combo.componentes.reduce(
                    (total, id) => total + (precos.get(id) ?? 0),
                    0,
                ) - combo.preco_centavos,
        }))
        .filter((s) => s.economia > 0)
        .sort((a, b) => b.economia - a.economia)[0];
}

function quantidade(n: number) {
    return n + ' ' + (n === 1 ? 'serviço' : 'serviços');
}

function Catalogo({
    servicos,
    ids,
    exemplo,
    alternar,
}: {
    servicos: Servico[];
    ids: number[];
    exemplo: boolean;
    alternar: (s: Servico) => void;
}) {
    const [busca, setBusca] = useState('');
    const [ativa, setAtiva] = useState('');
    const lista = useRef<HTMLDivElement>(null);
    const termo = normalizar(busca);
    const grupos = new Map<string, Servico[]>();
    for (const item of servicos) {
        const grupo = grupos.get(item.categoria) ?? [];
        grupo.push(item);
        grupos.set(item.categoria, grupo);
    }
    const ordem = ['Cabelo', 'Barba', 'Combos', 'Cuidados'];
    const categorias = Array.from(grupos.keys()).sort(
        (a, b) =>
            (ordem.includes(a) ? ordem.indexOf(a) : ordem.length) -
            (ordem.includes(b) ? ordem.indexOf(b) : ordem.length),
    );
    const resultados = categorias
        .filter((categoria) => !ativa || categoria === ativa)
        .map((categoria) => ({
            categoria,
            itens: (grupos.get(categoria) ?? [])
                .filter((s) =>
                    normalizar(s.nome + ' ' + categoria).includes(termo),
                )
                .sort(
                    (a, b) =>
                        Number(b.destaque) - Number(a.destaque) || a.id - b.id,
                ),
        }))
        .filter((g) => g.itens.length);
    return (
        <>
            <h2>Escolha os serviços</h2>
            <p className="hint">
                Toque em um serviço para adicionar. Dá para escolher mais de um.
            </p>
            <div className="tools">
                <label className="field alinhado">
                    <Search />
                    <input
                        type="search"
                        aria-label="Buscar serviço"
                        placeholder="Buscar serviço"
                        value={busca}
                        onChange={(e) => {
                            setBusca(e.target.value);
                            setAtiva('');
                            if (lista.current) lista.current.scrollTop = 0;
                        }}
                    />
                </label>
            </div>
            {/* Com uma categoria só, o filtro não ajuda em nada */}
            <div
                className="cats"
                hidden={categorias.length < 2}
                aria-label="Categorias"
            >
                {['', ...categorias].map((categoria) => (
                    <button
                        key={categoria}
                        className={
                            categoria === ativa
                                ? 'alinhado current'
                                : 'alinhado'
                        }
                        aria-pressed={categoria === ativa}
                        onClick={() => {
                            setAtiva(categoria);
                            setBusca('');
                            if (lista.current) lista.current.scrollTop = 0;
                        }}
                    >
                        {categoria || 'Todos'}
                    </button>
                ))}
            </div>
            {/* Tabela de preços: as categorias se encaixam em colunas, como numa placa de barbearia */}
            <div
                className="cardapio"
                key={ativa}
                ref={lista}
                role="region"
                aria-label="Lista de serviços"
            >
                {!resultados.length && (
                    <p className="empty">
                        {servicos.length
                            ? 'Nenhum serviço encontrado. Tente outro nome.'
                            : 'Nenhum serviço disponível para agendamento no momento.'}
                    </p>
                )}
                {resultados.map(({ categoria, itens }) => (
                    <section key={categoria} data-grupo={categoria}>
                        <h3>
                            <IconeCategoria categoria={categoria} />
                            {categoria}
                        </h3>
                        <ul>
                            {itens.map((item) => {
                                const marcado = ids.includes(item.id);
                                return (
                                    <li key={item.id}>
                                        <button
                                            className="linha-servico"
                                            data-test={'servico-' + item.id}
                                            aria-pressed={marcado}
                                            onClick={() => alternar(item)}
                                        >
                                            <FotoServico
                                                item={item}
                                                exemplo={exemplo}
                                            />
                                            <span className="nome-servico">
                                                <b>
                                                    {item.nome}
                                                    {item.destaque && (
                                                        <span
                                                            className="star"
                                                            aria-label="Destaque"
                                                        >
                                                            <Star />
                                                        </span>
                                                    )}
                                                </b>
                                                <small>
                                                    {formatarDuracao(
                                                        item.duracao_minutos,
                                                    )}
                                                    {item.sinal_centavos > 0 &&
                                                        ` · sinal de ${formatarPreco(item.sinal_centavos)}`}
                                                </small>
                                                {item.descricao && (
                                                    <small className="descricao">
                                                        {item.descricao}
                                                    </small>
                                                )}
                                            </span>
                                            <span
                                                className="pontilhado"
                                                aria-hidden="true"
                                            />
                                            <span className="preco">
                                                {item.preco_centavos
                                                    ? formatarPreco(
                                                          item.preco_centavos,
                                                      )
                                                    : 'Grátis'}
                                            </span>
                                            <span className="center toggle">
                                                {marcado ? <Check /> : <Plus />}
                                            </span>
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                ))}
            </div>
        </>
    );
}

// Ícone de cada categoria; uma categoria criada pelo negócio fica com a etiqueta
const ICONES_DE_CATEGORIA: Record<string, LucideIcon> = {
    Cabelo: Scissors,
    Barba: Brush,
    Combos: Layers,
    Cuidados: Sparkles,
};

function IconeCategoria({ categoria }: { categoria: string }) {
    const Icone = ICONES_DE_CATEGORIA[categoria] ?? Tag;
    return (
        <span className="icone-categoria" aria-hidden="true">
            <Icone />
        </span>
    );
}

function FotoExemplo({
    indice,
    retrato = false,
}: {
    indice: number;
    retrato?: boolean;
}) {
    return (
        <span
            aria-hidden="true"
            className="photo"
            style={{
                backgroundPosition: `${indice * 50}% ${retrato ? 100 : 50}%`,
            }}
        />
    );
}

function FotoServico({ item, exemplo }: { item: Servico; exemplo: boolean }) {
    if (item.imagem)
        return (
            <ImagemRecortada
                src={item.imagem}
                recorte={item.recorte}
                className="photo"
                lazy
            />
        );
    const indice = exemplo
        ? (fotosExemplo.get(item.nome) ?? fotosPorCategoria.get(item.categoria))
        : undefined;
    return indice !== undefined ? <FotoExemplo indice={indice} /> : null;
}

function FotoProfissional({
    p,
    exemplo,
}: {
    p: Profissional;
    exemplo: boolean;
}) {
    const foto = exemplo ? equipeExemplo.get(p.nome) : undefined;
    if (p.foto)
        return (
            <img
                className="size-8 rounded-full object-cover"
                src={p.foto}
                alt=""
            />
        );
    if (foto !== undefined) return <FotoExemplo indice={foto} retrato />;
    return (
        <span className="inicial" aria-hidden="true">
            {p.nome.charAt(0)}
        </span>
    );
}

const telaAmpla =
    typeof window === 'undefined'
        ? undefined
        : window.matchMedia('(width > 700px)');
function observarTela(atualizar: () => void) {
    telaAmpla?.addEventListener('change', atualizar);
    return () => telaAmpla?.removeEventListener('change', atualizar);
}

const mesAno = new Intl.DateTimeFormat('pt-BR', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

function Calendario({
    data,
    hoje,
    ultimoDia,
    escolher,
    tema,
    fechado,
}: {
    data: string;
    hoje: string;
    ultimoDia: string;
    escolher: (dia: string) => void;
    fechado: (dia: string) => boolean;
    /** O diálogo abre fora da página, então recebe as cores do negócio por aqui. */
    tema: CSSProperties;
}) {
    const [aberto, setAberto] = useState(false);
    const [mes, setMes] = useState(data.slice(0, 7));
    // As datas do negócio chegam em ISO. Trabalhar em UTC evita mudar o dia no navegador.
    const primeiro = new Date(mes + '-01T00:00:00Z');
    const ano = primeiro.getUTCFullYear();
    const indice = primeiro.getUTCMonth();
    const total = new Date(Date.UTC(ano, indice + 1, 0)).getUTCDate();
    function mudar(delta: number) {
        setMes(
            new Date(Date.UTC(ano, indice + delta, 1))
                .toISOString()
                .slice(0, 7),
        );
    }
    return (
        <Dialog
            open={aberto}
            onOpenChange={(valor) => {
                if (valor) setMes(data.slice(0, 7));
                setAberto(valor);
            }}
        >
            <DialogTrigger asChild>
                <button className="abrir-calendario" id="outra-data">
                    <CalendarDays />
                    Calendário
                </button>
            </DialogTrigger>
            <DialogContent className="calendario-publico" style={tema}>
                <DialogHeader>
                    <DialogTitle>Escolha uma data</DialogTitle>
                    <DialogDescription>
                        Selecione o dia para consultar os horários livres.
                    </DialogDescription>
                </DialogHeader>
                <div className="mes">
                    <button
                        aria-label="Mês anterior"
                        disabled={mes <= hoje.slice(0, 7)}
                        onClick={() => mudar(-1)}
                    >
                        <ChevronLeft />
                    </button>
                    <b aria-live="polite">{mesAno.format(primeiro)}</b>
                    <button
                        aria-label="Próximo mês"
                        disabled={mes >= ultimoDia.slice(0, 7)}
                        onClick={() => mudar(1)}
                    >
                        <ChevronRight />
                    </button>
                </div>
                <div className="grade-mes">
                    {['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'].map(
                        (nome) => (
                            <span key={nome}>{nome}</span>
                        ),
                    )}
                    {Array.from({ length: total }, (_, i) => {
                        const dia = mes + '-' + String(i + 1).padStart(2, '0');
                        return (
                            <button
                                key={dia}
                                data-dia={dia}
                                style={
                                    i === 0
                                        ? {
                                              gridColumnStart:
                                                  primeiro.getUTCDay() + 1,
                                          }
                                        : undefined
                                }
                                disabled={dia < hoje || dia > ultimoDia}
                                aria-label={
                                    formatarDiaLongo(dia) +
                                    (fechado(dia) ? ', sem atendimento' : '')
                                }
                                data-fechado={fechado(dia) || undefined}
                                aria-current={dia === hoje ? 'date' : undefined}
                                aria-pressed={dia === data}
                                onClick={() => {
                                    setAberto(false);
                                    escolher(dia);
                                }}
                            >
                                {i + 1}
                            </button>
                        );
                    })}
                </div>
            </DialogContent>
        </Dialog>
    );
}

const PERIODOS = [
    { nome: 'Manhã', ate: '12:00' },
    { nome: 'Tarde', ate: '18:00' },
    { nome: 'Noite', ate: '24:00' },
];

/** Os horários do dia separados em Manhã, Tarde e Noite, para achar mais rápido. */
function HorariosPorPeriodo({
    horarios,
    escolhido,
    escolher,
}: {
    horarios: Horario[];
    escolhido: string | undefined;
    escolher: (valor: string) => void;
}) {
    let desde = '00:00';
    const grupos = PERIODOS.map(({ nome, ate }) => {
        const itens = horarios.filter((h) => h.hora >= desde && h.hora < ate);
        desde = ate;
        return { nome, itens };
    }).filter((g) => g.itens.length);

    return grupos.map(({ nome, itens }) => (
        <section key={nome} className="periodo" aria-label={nome}>
            <h3>{nome}</h3>
            <div className="opcoes horas">
                {itens.map((h) => (
                    <button
                        className="option"
                        key={h.valor}
                        data-test={`horario-${h.hora}`}
                        aria-pressed={escolhido === h.valor}
                        onClick={() => escolher(h.valor)}
                    >
                        {h.hora}
                    </button>
                ))}
            </div>
        </section>
    ));
}

function Dias({
    data,
    hoje,
    ultimoDia,
    escolher,
    tema,
    diasDeAtendimento,
}: {
    data: string;
    hoje: string;
    ultimoDia: string;
    escolher: (dia: string) => void;
    tema: CSSProperties;
    diasDeAtendimento: number[];
}) {
    // Só um aviso visual: bloqueios e folgas ainda podem mudar o dia, então continua clicável
    const fechado = (dia: string) =>
        !diasDeAtendimento.includes(new Date(dia + 'T00:00:00Z').getUTCDay());
    const desktop = useSyncExternalStore(
        observarTela,
        () => telaAmpla?.matches ?? false,
        () => false,
    );
    const tamanho = desktop ? 7 : 5;
    const distancia = (Date.parse(data) - Date.parse(hoje)) / 86400000;
    const inicio = somarDias(data, -(distancia % tamanho));
    const dias = Array.from({ length: tamanho }, (_, i) =>
        somarDias(inicio, i),
    ).filter((d) => d <= ultimoDia);
    return (
        <>
            <div className="between">
                <div className="data">
                    <button
                        aria-label="Dias anteriores"
                        disabled={inicio <= hoje}
                        onClick={() => escolher(somarDias(inicio, -tamanho))}
                    >
                        <ChevronLeft />
                    </button>
                    <b>{mesAno.format(new Date(data))}</b>
                    <button
                        aria-label="Próximos dias"
                        disabled={somarDias(inicio, tamanho) > ultimoDia}
                        onClick={() => escolher(somarDias(inicio, tamanho))}
                    >
                        <ChevronRight />
                    </button>
                </div>
                <Calendario
                    {...{ data, hoje, ultimoDia, escolher, tema, fechado }}
                />
            </div>
            <div className={desktop ? 'opcoes days semana' : 'opcoes days'}>
                {dias.map((dia) => (
                    <button
                        className="option"
                        key={dia}
                        aria-label={
                            formatarDiaLongo(dia) +
                            (fechado(dia) ? ', sem atendimento' : '')
                        }
                        data-fechado={fechado(dia) || undefined}
                        aria-pressed={dia === data}
                        onClick={() => escolher(dia)}
                    >
                        <small>
                            {dia === hoje
                                ? 'Hoje'
                                : formatarDiaCurto(dia).split('.')[0]}
                        </small>
                        <b>
                            {dia.slice(8)}/{dia.slice(5, 7)}
                        </b>
                    </button>
                ))}
            </div>
        </>
    );
}

// No celular o resumo fica preso embaixo e muda de altura. A lista reserva espaço para
// o último card, e a Bia flutua logo acima do resumo: as duas medidas vão na raiz.
function medirResumo(resumo: HTMLElement | null) {
    if (!resumo) return;
    const raiz = document.documentElement;
    const medir = () => {
        const preso = getComputedStyle(resumo).position === 'sticky';
        raiz.style.setProperty(
            '--altura-resumo',
            (preso ? resumo.offsetHeight : 0) + 'px',
        );
        // Distância do topo do resumo até o fim da tela (a página pode ser mais curta que ela)
        const acima = preso
            ? Math.max(0, innerHeight - resumo.getBoundingClientRect().top)
            : 0;
        raiz.style.setProperty('--acima-do-resumo', acima + 'px');
    };
    const observador = new ResizeObserver(medir);
    observador.observe(resumo);
    addEventListener('scroll', medir, { passive: true });
    addEventListener('resize', medir);
    return () => {
        observador.disconnect();
        removeEventListener('scroll', medir);
        removeEventListener('resize', medir);
        raiz.style.removeProperty('--altura-resumo');
        raiz.style.removeProperty('--acima-do-resumo');
    };
}

export default function Agendar({
    selecionados,
    negocio,
    servicos,
    profissionais,
    selecao,
    hoje,
    ultimoDia,
    diasDeAtendimento,
    horarios,
    assistente,
}: Props) {
    const [hora, setHora] = useState<string | null>(null);
    const [painel, setPainel] = useState<Painel | null>(null);
    const [carregando, setCarregando] = useState(false);

    const exemplo = negocio.slug === 'barbearia-exemplo';
    const tema = {
        ...temaAgendamento(negocio.cor),
        ...(negocio.cor && negocio.cor.toLowerCase() !== '#172846'
            ? {
                  '--accent': 'color-mix(in srgb, var(--marca) 48%, #111623)',
                  '--ice': 'color-mix(in srgb, var(--marca) 32%, #fff)',
                  '--gelo': 'color-mix(in srgb, var(--marca) 14%, #fff)',
                  '--tinta': 'color-mix(in srgb, var(--marca) 70%, #000)',
                  '--sobre-acento':
                      'color-mix(in srgb, var(--marca) 10%, #fff)',
              }
            : {}),
    };
    const [revisao, setRevisao] = useState(false);
    const [ids, setIds] = useState(selecionados);
    const [catalogo, setCatalogo] = useState(!selecionados.length);
    const [erro, setErro] = useState('');
    const itens = ids
        .map((id) => servicos.find((s) => s.id === id))
        .filter((s) => s !== undefined);
    const servico = itens.length
        ? {
              ...itens[0],
              nome: itens.map((s) => s.nome).join(' + '),
              duracao_minutos: itens.reduce((t, s) => t + s.duracao_minutos, 0),
              preco_centavos: itens.reduce((t, s) => t + s.preco_centavos, 0),
              sinal_centavos: itens.reduce((t, s) => t + s.sinal_centavos, 0),
          }
        : undefined;
    const oferta = melhorCombo(servicos, itens);
    function alternar(item: Servico) {
        if (carregando) return;
        setErro('');
        if (ids.includes(item.id)) {
            setIds(ids.filter((id) => id !== item.id));
            return;
        }
        const conflito = itens.find((s) =>
            partes(s).some((id) => partes(item).includes(id)),
        );
        if (conflito) {
            setErro(
                'Para evitar serviços repetidos, remova ' +
                    conflito.nome +
                    ' antes de adicionar ' +
                    item.nome +
                    '.',
            );
            return;
        }
        setIds([...ids, item.id]);
    }
    const profissional = profissionais.find(
        (p) => p.id === selecao.profissional,
    );
    const data = selecao.data ?? hoje;
    const horario = horarios.find((h) => h.valor === hora);
    function escolher(alteracoes: Partial<Selecao>) {
        const nova = { ...selecao, ...alteracoes };
        setCarregando(true);
        router.get(
            show.url(negocio.slug),
            {
                servicos: ids,
                ...(nova.profissional && { profissional: nova.profissional }),
                data: nova.data ?? hoje,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onError: (erros) => setErro(Object.values(erros)[0]),
                onSuccess: () => {
                    setErro('');
                    setCatalogo(false);
                    if (catalogo)
                        document.getElementById('servicos')?.scrollIntoView();
                    setHora(null);
                },
                onFinish: () => setCarregando(false),
            },
        );
    }

    const etapa = catalogo ? 0 : revisao ? 2 : 1;
    function voltar() {
        setRevisao(false);
        setCatalogo(true);
        setHora(null);
        setErro('');
    }
    const fim =
        horario && servico
            ? new Date(
                  Date.parse(horario.valor.replace(' ', 'T') + ':00Z') +
                      servico.duracao_minutos * 60000,
              )
                  .toISOString()
                  .slice(11, 16)
            : null;
    return (
        <>
            <Head title={'Agendar em ' + negocio.nome} />
            <div className="agenda-publica" style={tema}>
                <div className="between bar">
                    <button onClick={voltar}>
                        <span className="logo">MarcAI</span>
                    </button>
                    <button onClick={() => setPainel('negocio')}>
                        <Store />
                        Estabelecimento
                    </button>
                </div>
                <header
                    className={
                        'cover ' +
                        (negocio.capa ? 'propria' : exemplo ? 'exemplo' : '')
                    }
                >
                    {negocio.capa && (
                        <ImagemRecortada
                            src={negocio.capa}
                            recorte={negocio.recortes.capa}
                            mobile={negocio.recortes.capa_mobile}
                            className="capa-foto absolute inset-0 size-full"
                        />
                    )}
                    <div className="alinhado">
                        {negocio.logo && (
                            <ImagemRecortada
                                src={negocio.logo}
                                recorte={negocio.recortes.logo}
                                conter
                                className="size-12 shrink-0 rounded-lg bg-white p-1 md:size-20"
                            />
                        )}
                        <div className="campo-nome">
                            <h1>{negocio.nome}</h1>
                            {negocio.endereco ? (
                                <button
                                    className="alinhado"
                                    onClick={() => setPainel('negocio')}
                                >
                                    <MapPin />
                                    <span>{negocio.endereco}</span>
                                </button>
                            ) : (
                                negocio.telefone && (
                                    <a
                                        className="alinhado"
                                        href={
                                            'tel:' +
                                            negocio.telefone.replace(
                                                /[^+\d]/g,
                                                '',
                                            )
                                        }
                                    >
                                        <Phone />
                                        {negocio.telefone}
                                    </a>
                                )
                            )}
                        </div>
                    </div>
                </header>
                <main className={'main ' + (revisao ? 'step-review' : '')}>
                    <div id="servicos">
                        <div
                            className="steps"
                            aria-label="Etapas do agendamento"
                        >
                            {['Serviços', 'Horário', 'Revisão'].map(
                                (nome, i) => (
                                    <div key={nome} className="passo">
                                        {i > 0 && <i />}
                                        <span
                                            className={
                                                etapa === i
                                                    ? 'alinhado now'
                                                    : 'alinhado'
                                            }
                                            aria-current={
                                                etapa === i ? 'step' : undefined
                                            }
                                        >
                                            <b key={etapa}>
                                                {i < etapa ? '✓' : i + 1}
                                            </b>
                                            {nome}
                                        </span>
                                    </div>
                                ),
                            )}
                        </div>
                        <div key={etapa} className="etapa-conteudo">
                            {catalogo ? (
                                <Catalogo
                                    {...{ servicos, ids, exemplo, alternar }}
                                />
                            ) : revisao ? (
                                <>
                                    <div className="between">
                                        <h2>Revise sua reserva</h2>
                                        <button
                                            className="back"
                                            onClick={() => setRevisao(false)}
                                        >
                                            <ArrowLeft />
                                            Alterar horário
                                        </button>
                                    </div>
                                    {servico && horario ? (
                                        <>
                                            <div className="recap">
                                                <div className="quando">
                                                    <CalendarDays />
                                                    <div>
                                                        <b>
                                                            {formatarDiaLongo(
                                                                data,
                                                            )}
                                                        </b>
                                                        <span>
                                                            <Clock />{' '}
                                                            {horario.hora} –{' '}
                                                            {fim} ·{' '}
                                                            {formatarDuracao(
                                                                servico.duracao_minutos,
                                                            )}
                                                        </span>
                                                    </div>
                                                </div>
                                                <div className="detalhes">
                                                    <div>
                                                        <Store />
                                                        <div>
                                                            <small>
                                                                Estabelecimento
                                                            </small>
                                                            <b>
                                                                {negocio.nome}
                                                            </b>
                                                            {negocio.endereco && (
                                                                <small>
                                                                    {
                                                                        negocio.endereco
                                                                    }
                                                                </small>
                                                            )}
                                                        </div>
                                                    </div>
                                                    <div>
                                                        {profissional ? (
                                                            <FotoProfissional
                                                                p={profissional}
                                                                exemplo={
                                                                    exemplo
                                                                }
                                                            />
                                                        ) : (
                                                            <Users />
                                                        )}
                                                        <div>
                                                            <small>
                                                                Profissional
                                                            </small>
                                                            <b>
                                                                {profissional?.nome ??
                                                                    'Sem preferência'}
                                                            </b>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div className="resumo-mobile">
                                                    {itens.map((item) => (
                                                        <div
                                                            className="between"
                                                            key={item.id}
                                                        >
                                                            <span>
                                                                {item.nome}
                                                            </span>
                                                            <span>
                                                                {formatarPreco(
                                                                    item.preco_centavos,
                                                                )}
                                                            </span>
                                                        </div>
                                                    ))}
                                                    <div className="between">
                                                        <b>Total</b>
                                                        <b>
                                                            {formatarPreco(
                                                                servico.preco_centavos,
                                                            )}
                                                        </b>
                                                    </div>
                                                </div>
                                            </div>
                                            <div className="confirmacao">
                                                <h2>Seus dados</h2>
                                                <p className="hint">
                                                    Enviaremos a confirmação e o
                                                    link para gerenciar sua
                                                    reserva por e-mail.
                                                </p>
                                                <RevisaoAgendamento
                                                    adicionais={ids.slice(1)}
                                                    slug={negocio.slug}
                                                    servico={servico}
                                                    profissional={profissional}
                                                    horarioEscolhido={horario}
                                                />
                                            </div>
                                        </>
                                    ) : (
                                        <button
                                            className="back"
                                            onClick={() => setRevisao(false)}
                                        >
                                            Horário indisponível. Escolher outro
                                            horário
                                        </button>
                                    )}
                                </>
                            ) : (
                                <fieldset
                                    disabled={carregando}
                                    aria-busy={carregando}
                                    className="min-w-0"
                                >
                                    <div className="between">
                                        <h2>Escolha o horário</h2>
                                        <button
                                            className="back"
                                            onClick={voltar}
                                        >
                                            <ArrowLeft />
                                            Serviços
                                        </button>
                                    </div>
                                    {!profissionais.length ? (
                                        <p className="empty" role="alert">
                                            Nenhum profissional realiza todos
                                            esses serviços juntos. Altere a
                                            seleção ou faça reservas separadas.
                                        </p>
                                    ) : (
                                        servico && (
                                            <>
                                                <p className="hint">
                                                    Horários que comportam{' '}
                                                    {formatarDuracao(
                                                        servico.duracao_minutos,
                                                    )}{' '}
                                                    com o mesmo profissional.
                                                </p>
                                                <b>Profissional</b>
                                                <div className="opcoes">
                                                    <button
                                                        className="option"
                                                        aria-pressed={
                                                            !profissional
                                                        }
                                                        onClick={() =>
                                                            escolher({
                                                                profissional:
                                                                    null,
                                                            })
                                                        }
                                                    >
                                                        <span className="center avatar">
                                                            <Users />
                                                        </span>
                                                        Sem preferência
                                                    </button>
                                                    {profissionais.map((p) => (
                                                        <button
                                                            className="option"
                                                            key={p.id}
                                                            aria-pressed={
                                                                p.id ===
                                                                profissional?.id
                                                            }
                                                            onClick={() =>
                                                                escolher({
                                                                    profissional:
                                                                        p.id,
                                                                })
                                                            }
                                                        >
                                                            <FotoProfissional
                                                                p={p}
                                                                exemplo={
                                                                    exemplo
                                                                }
                                                            />
                                                            {p.nome}
                                                        </button>
                                                    ))}
                                                </div>
                                                <Dias
                                                    {...{
                                                        data,
                                                        hoje,
                                                        ultimoDia,
                                                        tema,
                                                        diasDeAtendimento,
                                                    }}
                                                    escolher={(dia) =>
                                                        escolher({ data: dia })
                                                    }
                                                />
                                                <div className="between">
                                                    <b>Horários livres</b>
                                                    {/* Sem contador enquanto carrega ou quando não há horário */}
                                                    {!carregando &&
                                                        horarios.length > 0 && (
                                                            <small>
                                                                {
                                                                    horarios.length
                                                                }{' '}
                                                                {horarios.length ===
                                                                1
                                                                    ? 'opção'
                                                                    : 'opções'}
                                                            </small>
                                                        )}
                                                </div>
                                                <div role="status">
                                                    {carregando
                                                        ? 'Atualizando horários…'
                                                        : !selecao.data
                                                          ? 'Selecione uma data válida.'
                                                          : !horarios.length && (
                                                                <>
                                                                    Nenhum
                                                                    horário
                                                                    livre neste
                                                                    dia.{' '}
                                                                    {data <
                                                                        ultimoDia && (
                                                                        <button
                                                                            className="back"
                                                                            onClick={() =>
                                                                                escolher(
                                                                                    {
                                                                                        data: somarDias(
                                                                                            data,
                                                                                            1,
                                                                                        ),
                                                                                    },
                                                                                )
                                                                            }
                                                                        >
                                                                            Ver
                                                                            dia
                                                                            seguinte
                                                                        </button>
                                                                    )}
                                                                </>
                                                            )}
                                                </div>
                                                <HorariosPorPeriodo
                                                    horarios={horarios}
                                                    escolhido={horario?.valor}
                                                    escolher={setHora}
                                                />
                                            </>
                                        )
                                    )}
                                </fieldset>
                            )}
                        </div>
                    </div>
                    <aside
                        ref={medirResumo}
                        className="basket"
                        aria-live="polite"
                    >
                        <h2>Sua reserva</h2>
                        {itens.length ? (
                            <div className="sumlist">
                                {itens.map((item) => (
                                    <div className="sumrow" key={item.id}>
                                        <span>
                                            {item.nome}
                                            <small className="desktop">
                                                {formatarDuracao(
                                                    item.duracao_minutos,
                                                )}
                                            </small>
                                        </span>
                                        <strong className="desktop">
                                            {formatarPreco(item.preco_centavos)}
                                        </strong>
                                        {catalogo && (
                                            <button
                                                className="remove center"
                                                aria-label={
                                                    'Retirar ' + item.nome
                                                }
                                                onClick={() => alternar(item)}
                                            >
                                                <X />
                                            </button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="empty desktop">
                                Os serviços que você adicionar aparecem aqui.
                            </p>
                        )}
                        {catalogo && oferta && (
                            <div className="offer">
                                O combo {oferta.combo.nome} sai por{' '}
                                {formatarPreco(oferta.combo.preco_centavos)}.
                                <button
                                    disabled={carregando}
                                    onClick={() => {
                                        setErro('');
                                        setIds([
                                            ...ids.filter(
                                                (id) =>
                                                    !oferta.combo.componentes.includes(
                                                        id,
                                                    ),
                                            ),
                                            oferta.combo.id,
                                        ]);
                                    }}
                                >
                                    Usar combo e economizar{' '}
                                    {formatarPreco(oferta.economia)}
                                </button>
                            </div>
                        )}
                        {erro && (
                            <div className="offer" role="alert">
                                {erro}
                            </div>
                        )}
                        <div className="bill">
                            <small>
                                {quantidade(ids.length)} ·{' '}
                                {formatarDuracao(servico?.duracao_minutos ?? 0)}
                            </small>
                            <div className="between">
                                <span className="desktop">Total</span>
                                <b>
                                    {servico?.preco_centavos
                                        ? formatarPreco(servico.preco_centavos)
                                        : 'R$ 0,00'}
                                </b>
                            </div>
                        </div>
                        <button
                            className="primary"
                            disabled={
                                !servico ||
                                carregando ||
                                (!catalogo && !horario)
                            }
                            onClick={() => {
                                if (catalogo) escolher({ profissional: null });
                                else if (revisao) voltar();
                                else {
                                    setRevisao(true);
                                    document
                                        .getElementById('servicos')
                                        ?.scrollIntoView({ block: 'start' });
                                }
                            }}
                        >
                            {/* Na revisão vira uma volta discreta, para não competir com Confirmar */}
                            {revisao ? (
                                <>
                                    <ArrowLeft />
                                    Alterar serviços
                                </>
                            ) : (
                                <>
                                    {catalogo
                                        ? 'Ver horários'
                                        : 'Revisar reserva'}
                                    <ArrowRight />
                                </>
                            )}
                        </button>
                    </aside>
                </main>
            </div>
            <Dialog
                open={painel !== null}
                onOpenChange={(aberto) => {
                    if (!aberto) setPainel(null);
                }}
            >
                <DialogContent
                    style={tema}
                    className="max-h-[90dvh] overflow-y-auto"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {painel === 'negocio'
                                ? negocio.nome
                                : 'Minha reserva'}
                        </DialogTitle>
                        <DialogDescription>
                            {painel === 'negocio' ? (
                                negocio.telefone ? (
                                    <a
                                        href={
                                            'tel:' +
                                            negocio.telefone.replace(
                                                /[^+\d]/g,
                                                '',
                                            )
                                        }
                                    >
                                        {negocio.telefone}
                                    </a>
                                ) : (
                                    'Agendamento online'
                                )
                            ) : (
                                'Para consultar, remarcar ou cancelar uma reserva já feita, abra o link enviado no e-mail de confirmação.'
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    {painel === 'negocio' && (
                        <>
                            <LocalEHorarios negocio={negocio} />
                            {!catalogo && profissionais.length > 0 && (
                                <p>
                                    Equipe para {servico?.nome}:{' '}
                                    {profissionais
                                        .map((p) => p.nome)
                                        .join(', ')}
                                </p>
                            )}
                            <button
                                className="text-left underline"
                                onClick={() => setPainel('reserva')}
                            >
                                Minha reserva
                            </button>
                        </>
                    )}
                </DialogContent>
            </Dialog>
            {assistente && servicos.length > 0 && (
                <RecepcionistaFlutuante
                    conversa={assistente}
                    negocio={negocio.nome}
                    urls={{
                        enviar: AssistenteController.enviarNaPagina.url(
                            negocio.slug,
                        ),
                        confirmar: AssistenteController.confirmarNaPagina.url(
                            negocio.slug,
                        ),
                        recomecar: AssistenteController.recomecarNaPagina.url(
                            negocio.slug,
                        ),
                    }}
                    convite="Oi! Prefere ser atendido por mim?"
                    saudacao={`Oi! Sou a Bia, assistente virtual de ${negocio.nome}. Me diga o serviço e o dia que prefere, que eu procuro um horário.`}
                    sugestoes={[
                        'Quais serviços vocês fazem?',
                        'Qual o próximo horário livre?',
                    ]}

                    className={
                        catalogo ? 'bia-agenda' : 'bia-agenda bia-rodape'
                    }
                />
            )}
        </>
    );
}
