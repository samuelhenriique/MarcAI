import { Head, router } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarDays,
    Check,
    Clock,
    Phone,
    Store,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import AssistenteController from '@/actions/App/Http/Controllers/AssistenteController';
import {
    AssistenteDeAgendamento,
    type Conversa,
} from '@/components/publico/assistente-de-agendamento';
import RevisaoAgendamento from '@/components/publico/revisao-agendamento';
import {
    ImagemRecortada,
    type Recorte,
    type Recortes,
} from '@/components/publico/imagem-recortada';
import {
    Dialog,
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
    negocio: {
        nome: string;
        slug: string;
        telefone: string | null;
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
    horarios: Horario[];
    /** null quando o assistente de IA não está configurado. */
    assistente: Conversa | null;
};

type Painel = 'revisar' | 'reserva' | 'negocio';

// As fotos da demonstração pertencem apenas à barbearia do seeder.
const fotosExemplo = new Map([
    ['Corte masculino', 0],
    ['Avaliação de calvície', 0],
    ['Barba', 1],
    ['Corte e barba', 2],
]);
const equipeExemplo = new Map([
    ['Dono Exemplo', 0],
    ['Carlos', 1],
    ['Profissional Exemplo', 2],
]);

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
            className={retrato ? 'foto-equipe' : 'foto-servico'}
            style={{
                backgroundPosition: `${indice * 50}% ${retrato ? 100 : 50}%`,
            }}
        />
    );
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

function Equipe({
    profissionais,
    profissional,
    exemplo,
    escolher,
}: {
    profissionais: Profissional[];
    profissional?: Profissional;
    exemplo: boolean;
    escolher: (id: number | null) => void;
}) {
    const [aberta, setAberta] = useState(false);
    function selecionar(id: number | null) {
        setAberta(false);
        escolher(id);
    }
    return (
        <>
            <button
                className="trocar-equipe"
                aria-expanded={aberta}
                aria-controls="equipe"
                onClick={() => setAberta(!aberta)}
            >
                <span className="retratos">
                    {(profissional
                        ? [profissional]
                        : profissionais.slice(0, 3)
                    ).map((p) => (
                        <FotoProfissional key={p.id} p={p} exemplo={exemplo} />
                    ))}
                </span>
                {profissional?.nome ?? 'Sem preferência'}
                <span className="ml-auto underline">
                    {aberta ? 'Fechar' : 'Trocar'}
                </span>
            </button>
            <div className="equipe" id="equipe" data-aberta={aberta}>
                <button
                    aria-pressed={!profissional}
                    onClick={() => selecionar(null)}
                >
                    <Users size={17} />
                    Sem preferência
                </button>
                {profissionais.map((p) => (
                    <button
                        key={p.id}
                        aria-pressed={p.id === profissional?.id}
                        onClick={() => selecionar(p.id)}
                    >
                        <FotoProfissional p={p} exemplo={exemplo} />
                        {p.nome}
                    </button>
                ))}
            </div>
        </>
    );
}

function Dias({
    data,
    hoje,
    ultimoDia,
    escolher,
}: {
    data: string;
    hoje: string;
    ultimoDia: string;
    escolher: (dia: string) => void;
}) {
    const inicio = data > somarDias(hoje, 4) ? data : hoje;
    const dias = Array.from({ length: 5 }, (_, i) =>
        somarDias(inicio, i),
    ).filter((d) => d <= ultimoDia);
    return (
        <>
            <div className="linha">
                <h2>Escolha o dia</h2>
                <label className="outra-data">
                    Outra data
                    <input
                        id="outra-data"
                        aria-label="Outra data"
                        type="date"
                        min={hoje}
                        max={ultimoDia}
                        value={data}
                        onChange={(e) => {
                            if (e.target.value && e.target.validity.valid)
                                escolher(e.target.value);
                        }}
                    />
                </label>
            </div>
            <div className="dias">
                {dias.map((dia) => (
                    <button
                        key={dia}
                        aria-label={formatarDiaLongo(dia)}
                        aria-pressed={dia === data}
                        onClick={() => escolher(dia)}
                    >
                        {dia === hoje
                            ? 'Hoje'
                            : formatarDiaCurto(dia).split('.')[0]}
                        <b>
                            {dia.slice(8)}/{dia.slice(5, 7)}
                        </b>
                    </button>
                ))}
            </div>
        </>
    );
}

function Resumo({
    servico,
    profissional,
    data,
    horario,
}: {
    servico: Servico;
    profissional?: Profissional;
    data: string;
    horario?: Horario;
}) {
    return (
        <dl className="grid gap-3 divide-y text-sm">
            <div className="pb-3">
                <dt className="text-muted-foreground">Serviço</dt>
                <dd className="font-semibold">
                    {servico.nome} · {formatarDuracao(servico.duracao_minutos)}
                </dd>
            </div>
            <div className="pb-3">
                <dt className="text-muted-foreground">Profissional</dt>
                <dd className="font-semibold">
                    {profissional?.nome ?? 'Sem preferência'}
                </dd>
            </div>
            <div className="pb-3">
                <dt className="text-muted-foreground">Data e horário</dt>
                <dd className="font-semibold first-letter:uppercase">
                    {formatarDiaLongo(data)}
                    {horario ? ' às ' + horario.hora : ' · Sem horários livres'}
                </dd>
            </div>
            <div className="flex flex-wrap justify-between text-base font-semibold">
                <dt>Total</dt>
                <dd>{formatarPreco(servico.preco_centavos)}</dd>
            </div>
            {servico.sinal_centavos > 0 && (
                <div>
                    <dt>Sinal para reservar</dt>
                    <dd>{formatarPreco(servico.sinal_centavos)}</dd>
                </div>
            )}
        </dl>
    );
}

export default function Agendar({
    negocio,
    servicos,
    profissionais,
    selecao,
    hoje,
    ultimoDia,
    horarios,
    assistente,
}: Props) {
    const [hora, setHora] = useState<string | null>(null);
    const [painel, setPainel] = useState<Painel | null>(null);
    const [carregando, setCarregando] = useState(false);
    const [expandido, setExpandido] = useState(false);
    const exemplo = negocio.slug === 'barbearia-exemplo';
    const tema = temaAgendamento(negocio.cor);
    const servico = servicos.find((s) => s.id === selecao.servico);
    const profissional = profissionais.find(
        (p) => p.id === selecao.profissional,
    );
    const data = selecao.data ?? hoje;
    const horario = hora ? horarios.find((h) => h.valor === hora) : horarios[0];
    const resumo = servico && (
        <Resumo {...{ servico, profissional, data, horario }} />
    );

    function escolher(alteracoes: Partial<Selecao>) {
        const nova = { ...selecao, ...alteracoes };
        setCarregando(true);
        router.get(
            show.url(negocio.slug),
            {
                servico: nova.servico,
                ...(nova.profissional && { profissional: nova.profissional }),
                data: nova.data ?? hoje,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onSuccess: () => {
                    setHora(null);
                    setExpandido(false);
                },
                onFinish: () => setCarregando(false),
            },
        );
    }

    function revisar() {
        if (!horario || carregando) return;
        setHora(horario.valor);
        setPainel('revisar');
    }

    const navegacao = (
        <nav aria-label="Agendamento">
            <button
                aria-current="page"
                onClick={() =>
                    document.getElementById('servicos')?.scrollIntoView()
                }
            >
                <CalendarDays />
                Agendar
            </button>
            <button onClick={() => setPainel('reserva')}>
                <Clock />
                Minha reserva
            </button>
            <button onClick={() => setPainel('negocio')}>
                <Store />
                Estabelecimento
            </button>
        </nav>
    );

    return (
        <div className="agenda-publica" style={tema}>
            <Head title={`Agendar em ${negocio.nome}`} />
            <div className="barra">
                <div className="linha limite">
                    <strong>MarcAI</strong>
                    {navegacao}
                </div>
            </div>
            <header
                className={
                    negocio.capa
                        ? 'capa-propria'
                        : exemplo
                          ? 'capa-exemplo'
                          : ''
                }
            >
                {negocio.capa && (
                    <ImagemRecortada
                        src={negocio.capa}
                        recorte={negocio.recortes.capa}
                        mobile={negocio.recortes.capa_mobile}
                        className="absolute inset-0 size-full"
                    />
                )}
                <div className="limite relative flex items-center gap-4">
                    {negocio.logo && (
                        <ImagemRecortada
                            src={negocio.logo}
                            recorte={negocio.recortes.logo}
                            conter
                            className="size-16 shrink-0 rounded-xl bg-white p-1 md:size-24"
                        />
                    )}
                    <div>
                        <h1>{negocio.nome}</h1>
                        {negocio.telefone && (
                            <a
                                href={`tel:${negocio.telefone.replace(/[^+\d]/g, '')}`}
                            >
                                <Phone size={15} />
                                {negocio.telefone}
                            </a>
                        )}
                    </div>
                </div>
            </header>
            <main className="limite conteudo">
                <section className="min-w-0">
                    {assistente && servicos.length > 0 && (
                        <details className="mb-4">
                            <summary className="cursor-pointer py-2 text-sm font-semibold">
                                Agendar com o assistente
                            </summary>
                            <AssistenteDeAgendamento
                                conversa={assistente}
                                urls={{
                                    enviar: AssistenteController.enviarNaPagina.url(
                                        negocio.slug,
                                    ),
                                    confirmar:
                                        AssistenteController.confirmarNaPagina.url(
                                            negocio.slug,
                                        ),
                                    recomecar:
                                        AssistenteController.recomecarNaPagina.url(
                                            negocio.slug,
                                        ),
                                }}
                                saudacao={`Oi! Sou o assistente de ${negocio.nome}. Me diga o serviço e o dia que prefere, que eu procuro um horário. Se preferir, escolha abaixo.`}
                                sugestoes={[
                                    'Quais serviços vocês fazem?',
                                    'Qual o próximo horário livre?',
                                ]}
                            />
                        </details>
                    )}
                    <h2 id="servicos">Escolha o serviço</h2>
                    {!servicos.length && (
                        <p className="py-5">
                            Nenhum serviço disponível para agendamento no
                            momento.
                        </p>
                    )}
                    <fieldset
                        disabled={carregando}
                        aria-busy={carregando}
                        className="min-w-0"
                    >
                        <div className="servicos">
                            {servicos.map((item) => {
                                const foto = exemplo
                                    ? fotosExemplo.get(item.nome)
                                    : undefined;
                                return (
                                    <button
                                        key={item.id}
                                        data-test={`servico-${item.id}`}
                                        aria-pressed={
                                            item.id === selecao.servico
                                        }
                                        onClick={() =>
                                            escolher({
                                                servico: item.id,
                                                profissional: null,
                                            })
                                        }
                                    >
                                        {item.imagem ? (
                                            <ImagemRecortada
                                                src={item.imagem}
                                                recorte={item.recorte}
                                                className="foto-servico"
                                                lazy
                                            />
                                        ) : foto !== undefined ? (
                                            <FotoExemplo indice={foto} />
                                        ) : null}
                                        <span className="dados-servico">
                                            <b>{item.nome}</b>
                                            <small>
                                                {formatarPreco(
                                                    item.preco_centavos,
                                                )}{' '}
                                                ·{' '}
                                                {formatarDuracao(
                                                    item.duracao_minutos,
                                                )}
                                            </small>
                                            {item.sinal_centavos > 0 && (
                                                <small>
                                                    Sinal{' '}
                                                    {formatarPreco(
                                                        item.sinal_centavos,
                                                    )}
                                                </small>
                                            )}
                                        </span>
                                        {item.id === selecao.servico && (
                                            <Check
                                                aria-hidden="true"
                                                className="selecionado"
                                            />
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                        {servico && (
                            <>
                                {servico.descricao && (
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        {servico.descricao}
                                    </p>
                                )}
                                <Equipe
                                    key={servico.id}
                                    {...{
                                        profissionais,
                                        profissional,
                                        exemplo,
                                    }}
                                    escolher={(id) =>
                                        escolher({ profissional: id })
                                    }
                                />
                                <Dias
                                    {...{ data, hoje, ultimoDia }}
                                    escolher={(dia) => escolher({ data: dia })}
                                />
                                <div className="linha">
                                    <h2>Horários livres</h2>
                                    {horarios.length > 8 && (
                                        <button
                                            className="atalho"
                                            onClick={() =>
                                                setExpandido(!expandido)
                                            }
                                            aria-expanded={expandido}
                                        >
                                            {expandido
                                                ? 'Mostrar menos'
                                                : `Ver todos (${horarios.length})`}
                                        </button>
                                    )}
                                </div>
                                <div role="status">
                                    {carregando
                                        ? 'Atualizando horários…'
                                        : !selecao.data
                                          ? 'Selecione uma data válida.'
                                          : !horarios.length && (
                                                <>
                                                    Nenhum horário livre neste
                                                    dia.{' '}
                                                    {data < ultimoDia && (
                                                        <button
                                                            className="atalho"
                                                            onClick={() =>
                                                                escolher({
                                                                    data: somarDias(
                                                                        data,
                                                                        1,
                                                                    ),
                                                                })
                                                            }
                                                        >
                                                            Ver dia seguinte
                                                        </button>
                                                    )}
                                                </>
                                            )}
                                </div>
                                <div className="horas">
                                    {horarios
                                        .filter(
                                            (h, i) =>
                                                expandido ||
                                                i < 8 ||
                                                h.valor === hora,
                                        )
                                        .map((h) => (
                                            <button
                                                key={h.valor}
                                                data-test={`horario-${h.hora}`}
                                                aria-pressed={
                                                    horario?.valor === h.valor
                                                }
                                                onClick={() => setHora(h.valor)}
                                            >
                                                {h.hora}
                                            </button>
                                        ))}
                                </div>
                            </>
                        )}
                    </fieldset>
                </section>
                {servico && (
                    <aside>
                        <h2>Sua reserva</h2>
                        {resumo}
                        <button
                            className="acao"
                            disabled={!horario || carregando}
                            onClick={revisar}
                        >
                            Revisar <ArrowRight />
                        </button>
                        <small>Você confirma na próxima etapa.</small>
                    </aside>
                )}
            </main>
            <div className="rodape">
                {servico && horario && (
                    <div className="linha limite">
                        <div aria-live="polite">
                            <b>{formatarPreco(servico.preco_centavos)}</b>
                            <small>
                                {servico.nome} · {data.slice(8)}/
                                {data.slice(5, 7)} às {horario.hora}
                            </small>
                        </div>
                        <button
                            className="acao"
                            disabled={carregando}
                            onClick={revisar}
                        >
                            Revisar <ArrowRight />
                        </button>
                    </div>
                )}
                {navegacao}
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
                                : painel === 'revisar'
                                  ? 'Confira sua reserva'
                                  : 'Minha reserva'}
                        </DialogTitle>
                        <DialogDescription>
                            {painel === 'negocio'
                                ? (negocio.telefone ?? 'Agendamento online')
                                : painel === 'revisar'
                                  ? 'Confira os detalhes e preencha seus dados.'
                                  : 'Para consultar, remarcar ou cancelar uma reserva já feita, abra o link enviado no e-mail de confirmação.'}
                        </DialogDescription>
                    </DialogHeader>
                    {painel === 'negocio' && profissionais.length > 0 && (
                        <p>
                            Equipe para {servico?.nome}:{' '}
                            {profissionais.map((p) => p.nome).join(', ')}
                        </p>
                    )}
                    {painel === 'revisar' &&
                        (servico && horario ? (
                            <>
                                {resumo}
                                <RevisaoAgendamento
                                    slug={negocio.slug}
                                    servico={servico}
                                    profissional={profissional}
                                    horarioEscolhido={horario}
                                />
                            </>
                        ) : (
                            <p role="alert">
                                O horário não está mais disponível. Volte à
                                agenda e escolha outro.
                            </p>
                        ))}
                </DialogContent>
            </Dialog>
        </div>
    );
}
