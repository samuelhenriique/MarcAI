import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ArrowUpRight,
    Check,
    RotateCcw,
    CalendarCheck,
    CalendarOff,
    CreditCard,
    Link2,
    Plus,
    Send,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { useState } from 'react';
import type { CSSProperties } from 'react';
import {
    AvatarRecepcionista,
    NOME_DA_RECEPCIONISTA,
} from '@/components/publico/avatar-recepcionista';
import './welcome.css';
import { dashboard, login, register } from '@/routes';
import { formatarPreco, formatarDuracao } from '@/lib/formatacao';
import { show } from '@/routes/publico';

type Props = {
    /** Slug da barbearia do seed, quando ela existe. */
    exemplo: string | null;
};

const PASSOS = [
    {
        titulo: 'Configure sua agenda',
        texto: 'Defina serviços, preços e horários de cada profissional.',
        Miniatura: MiniaturaPainel,
    },
    {
        titulo: 'Compartilhe seu link',
        texto: 'Coloque sua página na bio do Instagram ou envie pelo WhatsApp.',
        Miniatura: MiniaturaLink,
    },
    {
        titulo: 'Receba as reservas',
        texto: 'O horário entra na sua agenda e o cliente recebe a confirmação por e-mail.',
        Miniatura: MiniaturaAgenda,
    },
];

const RECURSOS: { icone: LucideIcon; titulo: string; texto: string }[] = [
    {
        icone: Link2,
        titulo: 'Remarcar sem ligar',
        texto: 'Cada agendamento tem um link para o cliente remarcar ou cancelar, dentro do prazo que você define.',
    },
    {
        icone: Send,
        titulo: 'Lembretes no Telegram',
        texto: 'O cliente recebe um aviso no dia anterior e duas horas antes, e confirma por lá.',
    },
    {
        icone: CalendarCheck,
        titulo: 'Google Agenda',
        texto: 'Os atendimentos aparecem na agenda de cada profissional, e os compromissos dele bloqueiam horários.',
    },
    {
        icone: CreditCard,
        titulo: 'Sinal pelo Mercado Pago',
        texto: 'Opcional em cada serviço. O horário fica reservado por 30 minutos enquanto o cliente paga.',
    },
    {
        icone: CalendarOff,
        titulo: 'Folgas e bloqueios',
        texto: 'Férias, feriados e intervalos deixam de aparecer para os clientes.',
    },
];

const DUVIDAS = [
    {
        pergunta: 'Quanto custa?',
        resposta:
            'Nada por enquanto. O MarcAI está em fase de testes, e o uso é grátis nesse período.',
    },
    {
        pergunta: 'Meu cliente precisa criar uma conta?',
        resposta:
            'Não. Ele abre o seu link, escolhe o horário e informa nome, e-mail e telefone.',
    },
    {
        pergunta: 'O cliente precisa usar o Telegram?',
        resposta:
            'Não. A confirmação e o link para remarcar chegam por e-mail. O Telegram é opcional, para quem quer receber os lembretes por lá.',
    },
    {
        pergunta: 'Como funciona o sinal?',
        resposta:
            'Você escolhe em quais serviços cobrar e o valor. O cliente paga pelo Mercado Pago, e o horário fica reservado por 30 minutos enquanto isso.',
    },
    {
        pergunta: 'E se o cliente quiser cancelar?',
        resposta:
            'Ele cancela ou remarca pelo próprio link, até o prazo que você definir. O horário volta a ficar livre e, se houve sinal, o valor é devolvido.',
    },
];

const servicos = [
    {
        nome: 'Corte',
        minutos: 30,
        preco: 4000,
        horarios: ['09:00', '10:30', '14:00', '16:30'],
    },
    {
        nome: 'Barba',
        minutos: 20,
        preco: 2500,
        horarios: ['09:00', '11:00', '14:30', '17:00'],
    },
    {
        nome: 'Corte e barba',
        minutos: 50,
        preco: 6000,
        horarios: ['10:30', '13:00', '15:00', '16:30'],
    },
];

// Cores que o negócio pode escolher em "Personalizar página"
const CORES = [
    { nome: 'Azul', valor: '#2b5591' },
    { nome: 'Verde', valor: '#0f766e' },
    { nome: 'Vinho', valor: '#8e2747' },
    { nome: 'Âmbar', valor: '#b45f0a' },
];

type Modo = 'tela' | 'conversa' | 'concluida';

function Demonstracao() {
    const [servico, setServico] = useState(servicos[0]);
    const [hora, setHora] = useState(servicos[0].horarios[1]);
    const [modo, setModo] = useState<Modo>('tela');
    const [cor, setCor] = useState(CORES[0]);
    const [convite, setConvite] = useState(true);

    const conversar = () => {
        setServico(servicos[0]);
        setHora('10:30');
        setConvite(false);
        setModo('conversa');
    };

    return (
        <div
            className="vitrine"
            style={{ '--marca': cor.valor } as CSSProperties}
        >
            <section className="amostra" aria-label="Simulador de agendamento">
                <div className="fachada">
                    <span>Demonstração</span>
                    <h2>Barbearia Central</h2>
                    <div
                        className="cores"
                        role="radiogroup"
                        aria-label="Cor da página"
                    >
                        {CORES.map((item) => (
                            <button
                                key={item.nome}
                                role="radio"
                                aria-checked={item === cor}
                                aria-label={item.nome}
                                title={item.nome}
                                style={{ '--cor': item.valor } as CSSProperties}
                                onClick={() => setCor(item)}
                            />
                        ))}
                    </div>
                </div>
                <div className="simulador" key={modo}>
                    {modo === 'concluida' && (
                        <Confirmacao
                            servico={servico}
                            hora={hora}
                            recomecar={() => setModo('tela')}
                        />
                    )}
                    {modo === 'conversa' && (
                        <Conversa
                            confirmar={() => setModo('concluida')}
                            voltar={() => setModo('tela')}
                        />
                    )}
                    {modo === 'tela' && (
                        <>
                            <fieldset>
                                <legend>Escolha o serviço</legend>
                                <div className="opcoes-servico">
                                    {servicos.map((item, i) => (
                                        <button
                                            key={item.nome}
                                            aria-pressed={item === servico}
                                            onClick={() => {
                                                setServico(item);
                                                if (
                                                    !item.horarios.includes(
                                                        hora,
                                                    )
                                                )
                                                    setHora(item.horarios[0]);
                                            }}
                                        >
                                            <span
                                                className="foto"
                                                style={{
                                                    backgroundPosition:
                                                        i * 50 + '% 50%',
                                                }}
                                            >
                                                {item === servico && (
                                                    <Check size={18} />
                                                )}
                                            </span>
                                            <strong>{item.nome}</strong>
                                            <small>
                                                {formatarPreco(item.preco)} ·{' '}
                                                {formatarDuracao(item.minutos)}
                                            </small>
                                        </button>
                                    ))}
                                </div>
                            </fieldset>
                            <fieldset>
                                <legend>Horários livres</legend>
                                <div className="opcoes-hora">
                                    {servico.horarios.map((h) => (
                                        <button
                                            key={h}
                                            aria-pressed={hora === h}
                                            onClick={() => setHora(h)}
                                        >
                                            {h}
                                        </button>
                                    ))}
                                </div>
                            </fieldset>
                            <button
                                className="simular"
                                onClick={() => setModo('concluida')}
                            >
                                Simular agendamento <ArrowRight size={16} />
                            </button>
                        </>
                    )}
                </div>
            </section>
            {/* A recepcionista, como aparece na página de verdade */}
            <div className="bia">
                {convite && modo === 'tela' && (
                    <div className="convite">
                        <b>{NOME_DA_RECEPCIONISTA}</b>
                        <button onClick={conversar}>
                            Oi! Prefere ser atendido por mim?
                        </button>
                        <button
                            className="fechar"
                            aria-label="Fechar o convite"
                            onClick={() => setConvite(false)}
                        >
                            <X size={14} />
                        </button>
                    </div>
                )}
                <button
                    className="avatar"
                    aria-label={`Conversar com a ${NOME_DA_RECEPCIONISTA}`}
                    onClick={conversar}
                >
                    <AvatarRecepcionista className="size-14" />
                </button>
            </div>
        </div>
    );
}

function Conversa({
    confirmar,
    voltar,
}: {
    confirmar: () => void;
    voltar: () => void;
}) {
    return (
        <div className="conversa" aria-label="Conversa de exemplo com a Bia">
            <p className="cliente">Quero cortar o cabelo amanhã de manhã</p>
            <p className="atendente">
                Tenho 09:00 e 10:30 com o Rafael. Qual fica melhor?
            </p>
            <p className="cliente">10:30</p>
            <div className="atendente pedido">
                <span>Posso reservar?</span>
                <strong>Corte · amanhã às 10:30</strong>
                <small>Rafael · 30 min · {formatarPreco(4000)}</small>
                <div>
                    <button className="simular" onClick={confirmar}>
                        Confirmar
                    </button>
                    <button className="voltar" onClick={voltar}>
                        Escolher na tela
                    </button>
                </div>
            </div>
        </div>
    );
}

function Confirmacao({
    servico,
    hora,
    recomecar,
}: {
    servico: (typeof servicos)[number];
    hora: string;
    recomecar: () => void;
}) {
    return (
        <div className="resultado" role="status">
            <Check size={30} />
            <h3>Reserva confirmada</h3>
            <p>
                {servico.nome} às {hora} · {formatarDuracao(servico.minutos)} ·{' '}
                {formatarPreco(servico.preco)}
            </p>
            {/* O que o cliente recebe na véspera */}
            <div className="aviso-telegram">
                <Send size={16} />
                <div>
                    <b>Lembrete pelo Telegram</b>
                    <p>
                        Amanhã às {hora}: {servico.nome} na Barbearia Central.
                    </p>
                    <span>
                        <i>Confirmar presença</i>
                        <i>Remarcar</i>
                    </span>
                </div>
            </div>
            <small>Simulação: nenhuma reserva foi criada.</small>
            <button className="voltar" onClick={recomecar}>
                <RotateCcw size={14} /> Simular novamente
            </button>
        </div>
    );
}

function MiniaturaPainel() {
    return (
        <div className="miniatura painel" aria-hidden="true">
            {[
                ['Corte', 'R$ 40'],
                ['Barba', 'R$ 25'],
                ['Corte e barba', 'R$ 60'],
            ].map(([nome, preco], i) => (
                <div key={nome}>
                    <span>{nome}</span>
                    <span>{preco}</span>
                    <i data-ligado={i !== 1 || undefined} />
                </div>
            ))}
        </div>
    );
}

function MiniaturaLink() {
    return (
        <div className="miniatura link" aria-hidden="true">
            <div className="mensagem">
                Agende seu horário por aqui 👇
                <span>
                    <Link2 size={13} /> marcai.app/b/barbearia-central
                </span>
            </div>
        </div>
    );
}

// O horário das 10:30 começa livre e é reservado quando a miniatura aparece na tela
function MiniaturaAgenda() {
    const [chegou, setChegou] = useState(false);
    const observar = (elemento: HTMLDivElement | null) => {
        if (!elemento) return;
        const observador = new IntersectionObserver(
            ([entrada]) => {
                if (!entrada.isIntersecting) return;
                observador.disconnect();
                setTimeout(() => setChegou(true), 500);
            },
            { threshold: 0.6 },
        );
        observador.observe(elemento);
        return () => observador.disconnect();
    };
    return (
        <div className="miniatura agenda" aria-hidden="true" ref={observar}>
            <div>
                <time>09:00</time>
                <span>Barba · Lucas</span>
            </div>
            <div className={chegou ? 'nova' : undefined}>
                <time>10:30</time>
                {chegou ? (
                    <>
                        <span>Corte · João</span>
                        <em>Nova</em>
                    </>
                ) : (
                    <span className="livre">Livre</span>
                )}
            </div>
            <div>
                <time>14:00</time>
                <span className="livre">Livre</span>
            </div>
        </div>
    );
}
export default function Welcome({ exemplo }: Props) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Agendamento online para negócios de serviço" />
            <div className="inicio-marcai">
                <header>
                    <div className="largura">
                        <Link href="/" className="marca">
                            <AppLogoIcon className="size-7 fill-current" />
                            MarcAI
                        </Link>
                        <nav aria-label="Página inicial">
                            <a href="#como-funciona">Como funciona</a>
                            <a href="#recursos">Recursos</a>
                            <a href="#duvidas">Dúvidas</a>
                        </nav>
                        <div className="acesso">
                            {auth.user ? (
                                <Link className="botao" href={dashboard()}>
                                    Abrir o painel <ArrowUpRight size={16} />
                                </Link>
                            ) : (
                                <>
                                    <Link href={login()}>Entrar</Link>
                                    <Link className="botao" href={register()}>
                                        Criar conta
                                    </Link>
                                </>
                            )}
                        </div>
                    </div>
                </header>
                <main>
                    <div className="largura abertura">
                        <div className="chamada">
                            <h1>
                                Seu cliente agenda.
                                <br />
                                <em>Você ganha tempo.</em>
                            </h1>
                            <p>
                                Compartilhe um link para seus clientes
                                escolherem o serviço, o profissional e o
                                horário. Sua agenda recebe as reservas até fora
                                do expediente.
                            </p>
                            <div className="acoes">
                                <Link
                                    className="botao"
                                    href={auth.user ? dashboard() : register()}
                                >
                                    {auth.user
                                        ? 'Abrir o painel'
                                        : 'Criar minha agenda'}{' '}
                                    <ArrowRight size={18} />
                                </Link>
                                {exemplo && (
                                    <Link
                                        className="botao secundario"
                                        href={show(exemplo)}
                                    >
                                        Ver página de exemplo{' '}
                                        <ArrowUpRight size={17} />
                                    </Link>
                                )}
                            </div>
                        </div>
                        <Demonstracao />
                    </div>
                    <section id="como-funciona">
                        <div className="largura">
                            <h2>Como funciona</h2>
                            <ol>
                                {PASSOS.map(
                                    ({ titulo, texto, Miniatura }, i) => (
                                        <li key={titulo}>
                                            <Miniatura />
                                            <div className="numero">
                                                <span>0{i + 1}</span>
                                            </div>
                                            <h3>{titulo}</h3>
                                            <p>{texto}</p>
                                        </li>
                                    ),
                                )}
                            </ol>
                        </div>
                    </section>
                    <section className="largura" id="recursos">
                        <h2>Recursos para o dia a dia</h2>
                        <div className="destaque-ia">
                            <div>
                                <AvatarRecepcionista className="size-14" />
                                <h3>
                                    Uma recepcionista que atende a qualquer hora
                                </h3>
                                <p>
                                    A {NOME_DA_RECEPCIONISTA} conversa com o
                                    cliente na sua página: consulta horários,
                                    marca, remarca e cancela. Nada muda na
                                    agenda sem o cliente tocar em confirmar.
                                </p>
                            </div>
                            <div className="pedido-remarcar" aria-hidden="true">
                                <p className="cliente">
                                    Consigo passar meu horário para sexta?
                                </p>
                                <div className="atendente pedido">
                                    <span>Mover seu horário?</span>
                                    <strong>
                                        Qui 10:30 <ArrowRight size={14} /> Sex
                                        14:00
                                    </strong>
                                    <small>Corte · Rafael</small>
                                    <div>
                                        <i className="sim">Confirmar</i>
                                        <i>Manter</i>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <dl>
                            {RECURSOS.map(({ icone: Icone, titulo, texto }) => (
                                <div key={titulo}>
                                    <dt>
                                        <Icone size={20} />
                                        {titulo}
                                    </dt>
                                    <dd>{texto}</dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                    <section id="duvidas">
                        <div className="largura">
                            <h2>Perguntas frequentes</h2>
                            <div className="perguntas">
                                {DUVIDAS.map(({ pergunta, resposta }) => (
                                    <details key={pergunta} name="duvidas">
                                        <summary>
                                            {pergunta}
                                            <Plus size={18} />
                                        </summary>
                                        <p>{resposta}</p>
                                    </details>
                                ))}
                            </div>
                        </div>
                    </section>
                    <section className="final">
                        <div className="largura">
                            <h2>Sua página de agendamento pronta hoje.</h2>
                            <p>
                                Cadastre os serviços e os horários, escolha a
                                cor e compartilhe o link.
                            </p>
                            <div className="acoes">
                                <Link
                                    className="botao"
                                    href={auth.user ? dashboard() : register()}
                                >
                                    {auth.user
                                        ? 'Abrir o painel'
                                        : 'Criar minha agenda'}{' '}
                                    <ArrowRight size={18} />
                                </Link>
                                {exemplo && (
                                    <Link
                                        className="botao secundario"
                                        href={show(exemplo)}
                                    >
                                        Ver página de exemplo{' '}
                                        <ArrowUpRight size={17} />
                                    </Link>
                                )}
                            </div>
                        </div>
                    </section>
                </main>
                <footer>
                    <div className="largura">
                        <p>MarcAI · Agendamento online</p>
                        <Link href={auth.user ? dashboard() : login()}>
                            {auth.user ? 'Abrir o painel' : 'Já tenho conta'} →
                        </Link>
                    </div>
                </footer>
            </div>
        </>
    );
}
