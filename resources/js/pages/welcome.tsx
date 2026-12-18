import { Head, Link, usePage } from '@inertiajs/react';
import {
    Bot,
    CalendarCheck,
    CalendarOff,
    CreditCard,
    Link2,
    Send,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { AgendaDePapel } from '@/components/inicio/agenda-de-papel';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';
import { show } from '@/routes/publico';

type Props = {
    /** Slug da barbearia do seed, quando ela existe. */
    exemplo: string | null;
};

const PASSOS = [
    {
        titulo: 'Cadastre serviços e horários',
        texto: 'Preço, duração, quem atende e em quais dias. Folgas e feriados saem da agenda sozinhos.',
    },
    {
        titulo: 'Divulgue o seu link',
        texto: 'Cada negócio ganha uma página própria para colocar na bio do Instagram ou mandar no WhatsApp.',
    },
    {
        titulo: 'O cliente agenda sozinho',
        texto: 'Pelo formulário ou conversando com o assistente. O horário entra na sua agenda e o cliente recebe a confirmação por e-mail.',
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

export default function Welcome({ exemplo }: Props) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Agendamento online para negócios de serviço" />

            <div className="min-h-screen bg-background text-foreground">
                <header className="mx-auto flex max-w-6xl items-center justify-between px-6 py-5">
                    <Link
                        href="/"
                        className="flex items-center gap-2 text-lg font-bold tracking-tight"
                    >
                        <span className="flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground">
                            <AppLogoIcon className="size-5 fill-current" />
                        </span>
                        MarcAI
                    </Link>

                    <nav className="flex items-center gap-2">
                        {auth.user ? (
                            <Button asChild>
                                <Link href={dashboard()}>Abrir o painel</Link>
                            </Button>
                        ) : (
                            <>
                                <Button asChild variant="ghost">
                                    <Link href={login()}>Entrar</Link>
                                </Button>
                                <Button asChild>
                                    <Link href={register()}>Criar conta</Link>
                                </Button>
                            </>
                        )}
                    </nav>
                </header>

                <main>
                    <section className="mx-auto grid max-w-6xl items-center gap-16 px-6 pt-10 pb-24 lg:grid-cols-[1.05fr_1fr] lg:pt-16">
                        <div className="max-w-xl">
                            <h1 className="text-4xl leading-[1.08] font-bold tracking-tight text-balance sm:text-5xl lg:text-[3.5rem]">
                                A agenda do seu negócio, aberta para os clientes
                                o dia todo.
                            </h1>
                            <p className="mt-6 max-w-[34rem] text-lg leading-relaxed text-muted-foreground">
                                O cliente escolhe o serviço e o horário pelo
                                link, recebe a confirmação por e-mail e remarca
                                sozinho se precisar. Você para de atender o
                                telefone para marcar horário.
                            </p>
                            <div className="mt-8 flex flex-wrap gap-3">
                                <Button asChild size="lg">
                                    <Link
                                        href={
                                            auth.user ? dashboard() : register()
                                        }
                                    >
                                        {auth.user
                                            ? 'Abrir o painel'
                                            : 'Criar a conta do negócio'}
                                    </Link>
                                </Button>
                                {exemplo && (
                                    <Button asChild size="lg" variant="outline">
                                        <Link href={show(exemplo)}>
                                            Ver uma página de exemplo
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </div>

                        <AgendaDePapel className="mx-auto w-full max-w-md lg:mr-0" />
                    </section>

                    <section className="border-y bg-card">
                        <div className="mx-auto max-w-6xl px-6 py-20">
                            <h2 className="text-2xl font-bold tracking-tight">
                                Como funciona
                            </h2>
                            <ol className="mt-10 grid gap-10 md:grid-cols-3">
                                {PASSOS.map((passo, i) => (
                                    <li
                                        key={passo.titulo}
                                        className="flex gap-4"
                                    >
                                        <span className="flex size-9 shrink-0 items-center justify-center rounded-full border-2 border-tinta font-mao text-2xl leading-none text-tinta">
                                            {i + 1}
                                        </span>
                                        <div>
                                            <h3 className="font-semibold">
                                                {passo.titulo}
                                            </h3>
                                            <p className="mt-1.5 leading-relaxed text-muted-foreground">
                                                {passo.texto}
                                            </p>
                                        </div>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </section>

                    <section className="mx-auto max-w-6xl px-6 py-20">
                        <h2 className="text-2xl font-bold tracking-tight">
                            Também vem junto
                        </h2>
                        <dl className="mt-8 grid gap-x-12 md:grid-cols-2">
                            {RECURSOS.map(({ icone: Icone, titulo, texto }) => (
                                <div
                                    key={titulo}
                                    className="flex gap-4 border-t py-6"
                                >
                                    <Icone className="mt-0.5 size-5 shrink-0 text-tinta" />
                                    <div>
                                        <dt className="font-semibold">
                                            {titulo}
                                        </dt>
                                        <dd className="mt-1 leading-relaxed text-muted-foreground">
                                            {texto}
                                        </dd>
                                    </div>
                                </div>
                            ))}
                        </dl>
                    </section>
                </main>

                <footer className="border-t">
                    <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-6 py-8 text-sm text-muted-foreground">
                        <p>
                            MarcAI, agendamento online para negócios de serviço.
                        </p>
                        {!auth.user && (
                            <Link
                                href={login()}
                                className="hover:text-foreground"
                            >
                                Já tenho conta
                            </Link>
                        )}
                    </div>
                </footer>
            </div>
        </>
    );
}
