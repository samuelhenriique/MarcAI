import { Form, Head, router } from '@inertiajs/react';
import { CalendarDays, Clock, Phone, UserRound, Users } from 'lucide-react';
import { useState } from 'react';
import AssistenteController from '@/actions/App/Http/Controllers/AssistenteController';
import PaginaDeAgendamentoController from '@/actions/App/Http/Controllers/PaginaDeAgendamentoController';
import InputError from '@/components/input-error';
import {
    AssistenteDeAgendamento,
    type Conversa,
} from '@/components/publico/assistente-de-agendamento';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    formatarDiaCurto,
    formatarDiaLongo,
    formatarDuracao,
    formatarPreco,
    somarDias,
} from '@/lib/formatacao';
import { Chip, Etapa, Opcao } from '@/components/publico/etapas';
import { show } from '@/routes/publico';

type Servico = {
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
    negocio: { nome: string; slug: string; telefone: string | null };
    servicos: Servico[];
    profissionais: Profissional[];
    selecao: Selecao;
    hoje: string;
    ultimoDia: string;
    horarios: Horario[];
    /** null quando o assistente de IA não está configurado. */
    assistente: Conversa | null;
};

/** Quantos dias aparecem como atalho; os outros ficam no campo de data. */
const DIAS_DE_ATALHO = 14;

/**
 * Cada etapa só aparece depois da anterior. A escolha fica na URL, então o cliente
 * pode recarregar ou voltar sem perder o que já escolheu.
 */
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
    const [horarioEscolhido, setHorarioEscolhido] = useState<Horario | null>(
        null,
    );

    const servico = servicos.find((s) => s.id === selecao.servico) ?? null;
    const profissional =
        profissionais.find((p) => p.id === selecao.profissional) ?? null;

    function escolher(alteracoes: Partial<Selecao>) {
        const nova = { ...selecao, ...alteracoes };

        setHorarioEscolhido(null);
        router.get(
            show.url(negocio.slug),
            {
                ...(nova.servico && { servico: nova.servico }),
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
            <Head title={`Agendar em ${negocio.nome}`} />

            <div className="min-h-screen bg-muted/40">
                <header className="border-b bg-background">
                    <div className="mx-auto flex max-w-2xl flex-col gap-1 px-4 py-6">
                        <p className="text-sm text-muted-foreground">
                            Agendamento online
                        </p>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {negocio.nome}
                        </h1>
                        {negocio.telefone && (
                            <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                                <Phone className="size-3.5" />
                                {negocio.telefone}
                            </p>
                        )}
                    </div>
                </header>

                <main className="mx-auto flex max-w-2xl flex-col gap-4 px-4 py-6">
                    {assistente && servicos.length > 0 && (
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
                            saudacao={`Oi! Sou o assistente de ${negocio.nome}. Me diga o serviço e o dia que prefere, que eu procuro um horário. Se preferir, use o formulário abaixo.`}
                            sugestoes={[
                                'Quais serviços vocês fazem?',
                                'Qual o próximo horário livre?',
                            ]}
                        />
                    )}

                    <Etapa numero={1} titulo="Escolha o serviço">
                        {servicos.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Nenhum serviço disponível para agendamento no
                                momento.
                            </p>
                        ) : (
                            <div className="grid gap-2">
                                {servicos.map((item) => (
                                    <Opcao
                                        key={item.id}
                                        ativa={item.id === selecao.servico}
                                        onClick={() =>
                                            escolher({
                                                servico: item.id,
                                                profissional: null,
                                            })
                                        }
                                        dataTest={`servico-${item.id}`}
                                    >
                                        <div className="flex w-full items-start justify-between gap-4">
                                            <div className="min-w-0 text-left">
                                                <p className="font-medium">
                                                    {item.nome}
                                                </p>
                                                {item.descricao && (
                                                    <p className="mt-0.5 text-sm text-muted-foreground">
                                                        {item.descricao}
                                                    </p>
                                                )}
                                            </div>
                                            <div className="shrink-0 text-right text-sm">
                                                <p className="font-medium">
                                                    {formatarPreco(
                                                        item.preco_centavos,
                                                    )}
                                                </p>
                                                <p className="text-muted-foreground">
                                                    {formatarDuracao(
                                                        item.duracao_minutos,
                                                    )}
                                                </p>
                                                {item.sinal_centavos > 0 && (
                                                    <p className="text-muted-foreground">
                                                        Sinal{' '}
                                                        {formatarPreco(
                                                            item.sinal_centavos,
                                                        )}
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    </Opcao>
                                ))}
                            </div>
                        )}
                    </Etapa>

                    {servico && (
                        <Etapa numero={2} titulo="Com quem?">
                            <div className="flex flex-wrap gap-2">
                                <Chip
                                    ativo={selecao.profissional === null}
                                    onClick={() =>
                                        escolher({ profissional: null })
                                    }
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
                    )}

                    {servico && (
                        <Etapa numero={3} titulo="Escolha o dia">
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
                    )}

                    {servico && selecao.data && (
                        <Etapa
                            numero={4}
                            titulo="Escolha o horário"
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

                    {servico && selecao.data && horarioEscolhido && (
                        <Etapa numero={5} titulo="Seus dados">
                            <div className="mb-4 rounded-lg bg-muted p-3 text-sm">
                                <p className="font-medium">{servico.nome}</p>
                                <p className="mt-1 flex items-center gap-1.5 text-muted-foreground">
                                    <CalendarDays className="size-3.5" />
                                    {formatarDiaLongo(selecao.data)}, às{' '}
                                    {horarioEscolhido.hora}
                                </p>
                                <p className="mt-0.5 flex items-center gap-1.5 text-muted-foreground">
                                    <Clock className="size-3.5" />
                                    {formatarDuracao(servico.duracao_minutos)}
                                    {' · '}
                                    {profissional
                                        ? `com ${profissional.nome}`
                                        : 'com qualquer profissional'}
                                </p>
                            </div>

                            <Form
                                {...PaginaDeAgendamentoController.agendar.form(
                                    negocio.slug,
                                )}
                                options={{ preserveScroll: true }}
                                className="grid gap-4"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="servico_id"
                                            value={servico.id}
                                        />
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

                                        <div className="grid gap-2">
                                            <Label htmlFor="nome">Nome</Label>
                                            <Input
                                                id="nome"
                                                name="nome"
                                                required
                                                autoComplete="name"
                                            />
                                            <InputError message={errors.nome} />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="email">
                                                E-mail
                                            </Label>
                                            <Input
                                                id="email"
                                                name="email"
                                                type="email"
                                                required
                                                autoComplete="email"
                                            />
                                            <InputError
                                                message={errors.email}
                                            />
                                        </div>

                                        <div className="grid gap-2">
                                            <Label htmlFor="telefone">
                                                Telefone
                                            </Label>
                                            <Input
                                                id="telefone"
                                                name="telefone"
                                                type="tel"
                                                required
                                                autoComplete="tel"
                                                placeholder="(48) 99999-9999"
                                            />
                                            <InputError
                                                message={errors.telefone}
                                            />
                                        </div>

                                        <InputError
                                            message={
                                                errors.inicio ??
                                                errors.servico_id ??
                                                errors.profissional_id
                                            }
                                        />

                                        {servico &&
                                            servico.sinal_centavos > 0 && (
                                                <p
                                                    className="rounded-lg bg-muted p-3 text-sm"
                                                    data-test="aviso-sinal"
                                                >
                                                    Para confirmar, você paga um
                                                    sinal de{' '}
                                                    {formatarPreco(
                                                        servico.sinal_centavos,
                                                    )}{' '}
                                                    pelo Mercado Pago. O horário
                                                    fica reservado por 30
                                                    minutos.
                                                </p>
                                            )}

                                        <Button
                                            size="lg"
                                            disabled={processing}
                                            data-test="confirmar-agendamento"
                                        >
                                            {servico &&
                                            servico.sinal_centavos > 0
                                                ? 'Reservar e pagar o sinal'
                                                : 'Confirmar agendamento'}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </Etapa>
                    )}
                </main>
            </div>
        </>
    );
}
