import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ArrowUpRight,
    Check,
    RotateCcw,
    Bot,
    CalendarCheck,
    CalendarOff,
    CreditCard,
    Link2,
    Send,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { useState } from 'react';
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
    },
    {
        titulo: 'Compartilhe seu link',
        texto: 'Coloque sua página na bio do Instagram ou envie pelo WhatsApp.',
    },
    {
        titulo: 'Receba as reservas',
        texto: 'O horário entra na sua agenda e o cliente recebe a confirmação por e-mail.',
    },
];

const RECURSOS: { icone: LucideIcon; titulo: string; texto: string }[] = [
    {
        icone: Bot,
        titulo: 'Assistente com IA',
        texto: 'O cliente marca, remarca ou cancela conversando. Nada muda sem ele tocar em confirmar.',
    },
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

function Demonstracao() {
    const [servico, setServico] = useState(servicos[0]);
    const [hora, setHora] = useState(servicos[0].horarios[1]);
    const [concluida, setConcluida] = useState(false);
    return (
        <section className="amostra" aria-label="Simulador de agendamento">
            <div className="fachada">
                <span>Demonstração</span>
                <h2>Barbearia Central</h2>
            </div>
            <div className="simulador">
                {concluida ? (
                    <div className="resultado" role="status">
                        <Check size={32} />
                        <h3>Simulação concluída</h3>
                        <p>
                            {servico.nome} às {hora} ·{' '}
                            {formatarDuracao(servico.minutos)} ·{' '}
                            {formatarPreco(servico.preco)}
                        </p>
                        <small>Nenhuma reserva foi criada.</small>
                    </div>
                ) : (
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
                                            if (!item.horarios.includes(hora))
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
                    </>
                )}
                <button
                    className="simular"
                    onClick={() => setConcluida(!concluida)}
                >
                    {concluida ? (
                        <>
                            Simular novamente <RotateCcw size={16} />
                        </>
                    ) : (
                        <>
                            Simular agendamento <ArrowRight size={16} />
                        </>
                    )}
                </button>
            </div>
        </section>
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
                            <AppLogoIcon className="size-8 fill-current" />
                            MarcAI
                        </Link>
                        <nav aria-label="Página inicial">
                            <a href="#como-funciona">Como funciona</a>
                            <a href="#recursos">Recursos</a>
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
                            <div className="rotulo">Agendamento online</div>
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
                                {PASSOS.map(({ titulo, texto }, i) => (
                                    <li key={titulo}>
                                        <div className="numero">
                                            <span>0{i + 1}</span>
                                        </div>
                                        <h3>{titulo}</h3>
                                        <p>{texto}</p>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </section>
                    <section className="largura" id="recursos">
                        <h2>Recursos para o dia a dia</h2>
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
