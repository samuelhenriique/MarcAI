import { Form, Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, UserRound, Users } from 'lucide-react';
import { useState } from 'react';
import GerenciarAgendamentoController from '@/actions/App/Http/Controllers/GerenciarAgendamentoController';
import InputError from '@/components/input-error';
import { Chip, Etapa } from '@/components/publico/etapas';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    formatarDiaCurto,
    formatarDiaLongo,
    formatarDuracao,
    somarDias,
} from '@/lib/formatacao';
import { remarcar, show } from '@/routes/gerenciar';

type Profissional = { id: number; nome: string; foto: string | null };

type Horario = { hora: string; valor: string };

type Selecao = {
    /** null = qualquer profissional */
    profissional: number | null;
    data: string | null;
};

type Props = {
    negocio: { nome: string; slug: string; telefone: string | null };
    token: string;
    agendamento: {
        servico: string;
        duracao_minutos: number;
        profissional: string;
        data: string;
        hora: string;
    };
    profissionais: Profissional[];
    selecao: Selecao;
    hoje: string;
    ultimoDia: string;
    horarios: Horario[];
};

const DIAS_DE_ATALHO = 14;

/**
 * Remarcar pelo link: o serviço continua o mesmo; o cliente escolhe profissional,
 * dia e horário de novo.
 */
export default function Remarcar({
    negocio,
    token,
    agendamento,
    profissionais,
    selecao,
    hoje,
    ultimoDia,
    horarios,
}: Props) {
    const [horarioEscolhido, setHorarioEscolhido] = useState<Horario | null>(
        null,
    );

    const profissional =
        profissionais.find((p) => p.id === selecao.profissional) ?? null;

    function escolher(alteracoes: Partial<Selecao>) {
        const nova = { ...selecao, ...alteracoes };

        setHorarioEscolhido(null);
        router.get(
            remarcar.url(token),
            {
                ...(nova.profissional && { profissional: nova.profissional }),
                ...(nova.data && { data: nova.data }),
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    const atalhos = Array.from({ length: DIAS_DE_ATALHO }, (_, i) =>
        somarDias(hoje, i),
    ).filter((dia) => dia <= ultimoDia);

    return (
        <>
            <Head title={`Remarcar em ${negocio.nome}`} />

            <div className="min-h-screen bg-muted/40">
                <header className="border-b bg-background">
                    <div className="mx-auto flex max-w-2xl flex-col gap-1 px-4 py-6">
                        <Link
                            href={show(token)}
                            className="mb-2 flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                        >
                            <ArrowLeft className="size-4" />
                            Voltar ao agendamento
                        </Link>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Remarcar {agendamento.servico}
                        </h1>
                        <p className="text-sm text-muted-foreground first-letter:uppercase">
                            Hoje: {formatarDiaLongo(agendamento.data)}, às{' '}
                            {agendamento.hora}, com {agendamento.profissional}
                        </p>
                    </div>
                </header>

                <main className="mx-auto flex max-w-2xl flex-col gap-4 px-4 py-6">
                    <Etapa numero={1} titulo="Com quem?">
                        <div className="flex flex-wrap gap-2">
                            <Chip
                                ativo={selecao.profissional === null}
                                onClick={() => escolher({ profissional: null })}
                            >
                                <Users className="size-4" />
                                Qualquer profissional
                            </Chip>
                            {profissionais.map((item) => (
                                <Chip
                                    key={item.id}
                                    ativo={item.id === selecao.profissional}
                                    onClick={() =>
                                        escolher({ profissional: item.id })
                                    }
                                >
                                    {item.foto ? (
                                        <img
                                            src={item.foto}
                                            alt=""
                                            className="size-5 rounded-full object-cover"
                                        />
                                    ) : (
                                        <UserRound className="size-4" />
                                    )}
                                    {item.nome}
                                </Chip>
                            ))}
                        </div>
                    </Etapa>

                    <Etapa numero={2} titulo="Escolha o novo dia">
                        <div className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
                            {atalhos.map((dia) => (
                                <Chip
                                    key={dia}
                                    ativo={dia === selecao.data}
                                    onClick={() => escolher({ data: dia })}
                                    className="shrink-0"
                                >
                                    {dia === hoje
                                        ? 'Hoje'
                                        : formatarDiaCurto(dia)}
                                </Chip>
                            ))}
                        </div>
                        <div className="mt-3 flex items-center gap-2">
                            <Label
                                htmlFor="outra-data"
                                className="text-sm font-normal text-muted-foreground"
                            >
                                Outra data:
                            </Label>
                            <Input
                                id="outra-data"
                                type="date"
                                min={hoje}
                                max={ultimoDia}
                                value={selecao.data ?? ''}
                                onChange={(e) =>
                                    e.target.value &&
                                    escolher({ data: e.target.value })
                                }
                                className="w-auto"
                            />
                        </div>
                    </Etapa>

                    {selecao.data && (
                        <Etapa
                            numero={3}
                            titulo="Escolha o novo horário"
                            descricao={formatarDiaLongo(selecao.data)}
                        >
                            {horarios.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Nenhum horário livre neste dia. Tente outra
                                    data
                                    {profissional && ' ou outro profissional'}.
                                </p>
                            ) : (
                                <div className="grid grid-cols-4 gap-2 sm:grid-cols-6">
                                    {horarios.map((horario) => (
                                        <Chip
                                            key={horario.valor}
                                            ativo={
                                                horario.valor ===
                                                horarioEscolhido?.valor
                                            }
                                            onClick={() =>
                                                setHorarioEscolhido(horario)
                                            }
                                            className="justify-center"
                                            dataTest={`horario-${horario.hora}`}
                                        >
                                            {horario.hora}
                                        </Chip>
                                    ))}
                                </div>
                            )}
                        </Etapa>
                    )}

                    {selecao.data && horarioEscolhido && (
                        <section className="rounded-xl border bg-background p-4 sm:p-5">
                            <p className="font-medium">Novo horário</p>
                            <p className="mt-1 flex items-center gap-1.5 text-sm text-muted-foreground first-letter:uppercase">
                                <CalendarDays className="size-3.5" />
                                {formatarDiaLongo(selecao.data)}, às{' '}
                                {horarioEscolhido.hora} ·{' '}
                                {formatarDuracao(agendamento.duracao_minutos)} ·{' '}
                                {profissional
                                    ? `com ${profissional.nome}`
                                    : 'com qualquer profissional'}
                            </p>

                            <Form
                                {...GerenciarAgendamentoController.salvarRemarcacao.form(
                                    token,
                                )}
                                options={{ preserveScroll: true }}
                                className="mt-4 grid gap-3"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="profissional_id"
                                            value={profissional?.id ?? ''}
                                        />
                                        <input
                                            type="hidden"
                                            name="inicio"
                                            value={horarioEscolhido.valor}
                                        />
                                        <InputError
                                            message={
                                                errors.inicio ??
                                                errors.profissional_id ??
                                                errors.agendamento
                                            }
                                        />
                                        <Button
                                            size="lg"
                                            disabled={processing}
                                            data-test="confirmar-remarcacao"
                                        >
                                            Confirmar novo horário
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </section>
                    )}
                </main>
            </div>
        </>
    );
}
