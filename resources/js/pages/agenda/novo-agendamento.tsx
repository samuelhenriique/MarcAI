import { useForm } from '@inertiajs/react';
import { Check, Copy, Plus, UserPlus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useClipboard } from '@/hooks/use-clipboard';
import { useIsMobile } from '@/hooks/use-mobile';
import { formatarDuracao, formatarPreco } from '@/lib/formatacao';
import { clientes, horarios, store } from '@/routes/agenda';

type Pessoa = { id: number; nome: string };
type Cliente = Pessoa & { telefone: string; email: string };
type Servico = Pessoa & {
    duracao: number;
    preco: number;
    sinal: number;
    profissionais: Pessoa[];
};
export type Manual = { servicos: Servico[]; limite: string; prazo: number };
type Props = {
    manual: Manual;
    data: string;
    hoje: string;
    filtro: number | null;
};

export function LinkDoSinal({ link, prazo }: { link: string; prazo: string }) {
    const [copiado, copiar] = useClipboard();
    const [falhou, setFalhou] = useState(false);
    return (
        <div className="flex min-w-0 flex-wrap items-center gap-2">
            <span className="text-xs">
                Envie ao cliente · Pagamento até {prazo}
            </span>
            <Button
                size="sm"
                variant="outline"
                onClick={async () => setFalhou(!(await copiar(link)))}
            >
                {copiado === link ? (
                    <>
                        <Check />
                        Copiado
                    </>
                ) : (
                    <>
                        <Copy />
                        Copiar link do sinal
                    </>
                )}
            </Button>
            {falhou && (
                <Input
                    readOnly
                    value={link}
                    aria-label="Link da reserva para copiar"
                    onFocus={(e) => e.target.select()}
                />
            )}
        </div>
    );
}

function useConsulta<T>(url: string | null, tentativa = 0) {
    const [resposta, setResposta] = useState<{
        url: string;
        tentativa: number;
        dados: T[] | null;
    }>();
    useEffect(() => {
        if (!url) return;
        const abortar = new AbortController();
        const timer = setTimeout(async () => {
            try {
                const resp = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: abortar.signal,
                });
                if (!resp.ok) throw new Error();
                const dados: T[] = await resp.json();
                if (!abortar.signal.aborted)
                    setResposta({ url, tentativa, dados });
            } catch {
                if (!abortar.signal.aborted)
                    setResposta({ url, tentativa, dados: null });
            }
        }, 250);
        return () => {
            clearTimeout(timer);
            abortar.abort();
        };
    }, [url, tentativa]);
    return resposta?.url === url && resposta.tentativa === tentativa
        ? resposta.dados
        : undefined;
}

export function NovoAgendamento(props: Props) {
    const [aberto, setAberto] = useState(false);
    const celular = useIsMobile();
    return (
        <Sheet open={aberto} onOpenChange={setAberto}>
            <SheetTrigger asChild>
                <Button>
                    <Plus />
                    Novo agendamento
                </Button>
            </SheetTrigger>
            <SheetContent
                side={celular ? 'bottom' : 'right'}
                className="max-h-[94dvh] gap-0 rounded-t-2xl bg-card md:max-h-dvh md:max-w-md md:rounded-none"
            >
                <div className="border-b px-5 py-4">
                    <SheetTitle>Novo agendamento</SheetTitle>
                    <SheetDescription className="sr-only">
                        Escolha o cliente, o serviço e um horário disponível.
                    </SheetDescription>
                </div>
                {aberto && (
                    <Formulario {...props} fechar={() => setAberto(false)} />
                )}
            </SheetContent>
        </Sheet>
    );
}

function Formulario({
    manual,
    data,
    hoje,
    filtro,
    fechar,
}: Props & { fechar: () => void }) {
    const servicos = manual.servicos.filter((s) => s.profissionais.length);
    const inicial =
        servicos.find((s) => s.profissionais.some((p) => p.id === filtro)) ??
        servicos[0];
    const [dia, setDia] = useState(
        data >= hoje && data <= manual.limite ? data : hoje,
    );
    const [novo, setNovo] = useState(false);
    const [busca, setBusca] = useState('');
    const [cliente, setCliente] = useState<Cliente | null>(null);
    const [tentativa, repetir] = useState(0);
    const form = useForm({
        cliente_id: null as number | null,
        nome: '',
        telefone: '',
        email: '',
        servico_id: inicial?.id ?? 0,
        profissional_id:
            inicial?.profissionais.find((p) => p.id === filtro)?.id ??
            inicial?.profissionais[0]?.id ??
            0,
        inicio: '',
        sinal: inicial?.sinal ?? 0,
        filtrado: filtro !== null,
    });
    const valores = form.data;
    const servico = servicos.find((s) => s.id === valores.servico_id);
    const encontrados = useConsulta<Cliente>(
        novo || cliente ? null : clientes.url({ query: { q: busca } }),
        tentativa,
    );
    const livres = useConsulta<string>(
        servico && dia && dia >= hoje && dia <= manual.limite
            ? horarios.url({
                  query: {
                      data: dia,
                      servico_id: servico.id,
                      profissional_id: valores.profissional_id,
                  },
              })
            : null,
        tentativa,
    );
    const classe = 'grid min-w-0 gap-1.5 text-sm font-medium';
    const campo =
        'h-11 w-full min-w-0 rounded-lg border border-input bg-background px-3 text-base font-normal md:text-sm';
    const recarregar = (
        <Button
            type="button"
            variant="outline"
            onClick={() => repetir((n) => n + 1)}
        >
            Tentar novamente
        </Button>
    );
    function trocarCliente(c: Cliente | null, cadastrar = false) {
        setNovo(cadastrar);
        setCliente(c);
        form.clearErrors();
        form.setData({ ...valores, cliente_id: c?.id ?? null });
    }
    function trocarServico(s: Servico) {
        const prof =
            s.profissionais.find((p) => p.id === valores.profissional_id) ??
            s.profissionais[0];
        form.clearErrors();
        form.setData({
            ...valores,
            servico_id: s.id,
            profissional_id: prof.id,
            inicio: '',
            sinal: s.sinal,
        });
    }
    if (!servico)
        return (
            <p className="p-5 text-sm">
                Para agendar, vincule um serviço ativo a um profissional ativo.
                Se o cadastro mudou, feche e abra novamente.
            </p>
        );
    const pronto =
        (novo || cliente) &&
        livres?.some((h) => valores.inicio === dia + ' ' + h);
    return (
        <form
            className="flex min-h-0 flex-1 flex-col"
            onSubmit={(e) => {
                e.preventDefault();
                if (!pronto || form.processing) return;
                form.post(store.url(), {
                    onSuccess: fechar,
                    onError: (erros) => {
                        if (erros.inicio) {
                            form.setData('inicio', '');
                            repetir((n) => n + 1);
                        }
                    },
                });
            }}
        >
            <div className="min-h-0 flex-1 space-y-5 overflow-y-auto px-5 py-4">
                <section className="space-y-2">
                    <div className="flex items-center justify-between">
                        <strong className="text-sm">
                            {novo ? 'Novo cliente' : 'Cliente'}
                        </strong>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                trocarCliente(null, !novo && !cliente)
                            }
                        >
                            {novo ? (
                                'Buscar cliente'
                            ) : cliente ? (
                                'Trocar'
                            ) : (
                                <>
                                    <UserPlus />
                                    Novo cliente
                                </>
                            )}
                        </Button>
                    </div>
                    {novo ? (
                        <div className="grid gap-3">
                            <label className={classe}>
                                Nome
                                <Input
                                    required
                                    autoComplete="off"
                                    minLength={2}
                                    maxLength={100}
                                    value={valores.nome}
                                    onChange={(e) =>
                                        form.setData('nome', e.target.value)
                                    }
                                />
                            </label>
                            <label className={classe}>
                                Telefone
                                <Input
                                    required
                                    type="tel"
                                    maxLength={20}
                                    placeholder="(11) 99999-9999"
                                    value={valores.telefone}
                                    onChange={(e) =>
                                        form.setData('telefone', e.target.value)
                                    }
                                />
                            </label>
                            <label className={classe}>
                                E-mail
                                <Input
                                    required
                                    type="email"
                                    maxLength={255}
                                    value={valores.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                />
                            </label>
                        </div>
                    ) : cliente ? (
                        <div className="rounded-lg border bg-background p-3 text-sm wrap-anywhere">
                            {cliente.nome}
                            <p className="text-xs text-muted-foreground">
                                {cliente.telefone} · {cliente.email}
                            </p>
                        </div>
                    ) : (
                        <>
                            <Input
                                aria-label="Buscar cliente"
                                placeholder="Nome, telefone ou e-mail"
                                maxLength={100}
                                value={busca}
                                onChange={(e) => setBusca(e.target.value)}
                            />
                            <div
                                className="max-h-36 divide-y overflow-y-auto rounded-lg bg-background text-sm"
                                aria-live="polite"
                            >
                                {encontrados === undefined ? (
                                    <p className="p-3">Buscando clientes…</p>
                                ) : encontrados === null ? (
                                    <div className="p-3">
                                        Falha ao buscar clientes. {recarregar}
                                    </div>
                                ) : encontrados.length ? (
                                    encontrados.map((c) => (
                                        <button
                                            key={c.id}
                                            type="button"
                                            onClick={() => trocarCliente(c)}
                                            className="block w-full cursor-pointer p-3 text-left wrap-anywhere hover:bg-muted"
                                        >
                                            {c.nome}
                                            <span className="block text-xs text-muted-foreground">
                                                {c.telefone} · {c.email}
                                            </span>
                                        </button>
                                    ))
                                ) : (
                                    <button
                                        type="button"
                                        className="w-full cursor-pointer p-3"
                                        onClick={() =>
                                            trocarCliente(null, true)
                                        }
                                    >
                                        Nenhum cliente encontrado. Cadastrar
                                        novo
                                    </button>
                                )}
                            </div>
                        </>
                    )}
                </section>
                <label className={classe}>
                    Serviço
                    <select
                        className={campo}
                        value={servico.id}
                        onChange={(e) =>
                            trocarServico(servicos[e.target.selectedIndex])
                        }
                    >
                        {servicos.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.nome} · {formatarDuracao(s.duracao)}
                            </option>
                        ))}
                    </select>
                </label>
                <label className={classe}>
                    Profissional
                    <select
                        className={campo}
                        value={valores.profissional_id}
                        onChange={(e) => {
                            form.clearErrors('inicio', 'profissional_id');
                            form.setData({
                                ...valores,
                                profissional_id: Number(e.target.value),
                                inicio: '',
                            });
                        }}
                    >
                        {servico.profissionais.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.nome}
                            </option>
                        ))}
                    </select>
                </label>
                <label className={classe}>
                    Data
                    <input
                        className={campo}
                        type="date"
                        required
                        min={hoje}
                        max={manual.limite}
                        value={dia}
                        onChange={(e) => {
                            setDia(e.target.value);
                            form.clearErrors('inicio');
                            form.setData('inicio', '');
                        }}
                    />
                </label>
                <fieldset className="text-sm">
                    <legend className="mb-2 font-medium">
                        Horários disponíveis
                    </legend>
                    {dia < hoje || dia > manual.limite ? (
                        'Selecione uma data dentro do período de agendamento.'
                    ) : livres === undefined ? (
                        'Consultando horários…'
                    ) : livres === null ? (
                        <>Falha ao consultar horários. {recarregar}</>
                    ) : livres.length ? (
                        <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                            {livres.map((h) => (
                                <button
                                    type="button"
                                    key={h}
                                    className="h-11 cursor-pointer rounded-lg border tabular-nums hover:bg-muted aria-pressed:border-(--painel-detalhe) aria-pressed:bg-accent aria-pressed:font-semibold aria-pressed:text-(--painel-detalhe)"
                                    aria-pressed={
                                        valores.inicio === dia + ' ' + h
                                    }
                                    onClick={() => {
                                        form.clearErrors('inicio');
                                        form.setData('inicio', dia + ' ' + h);
                                    }}
                                >
                                    {h}
                                </button>
                            ))}
                        </div>
                    ) : (
                        'Sem horários livres. Escolha outro dia ou profissional.'
                    )}
                </fieldset>
            </div>
            <div className="max-h-[50dvh] shrink-0 space-y-3 overflow-y-auto border-t p-4">
                {servico.sinal > 0 ? (
                    <fieldset className="grid grid-cols-2 gap-2 text-sm">
                        <legend className="sr-only">Confirmação</legend>
                        {[0, servico.sinal].map((valor) => (
                            <label
                                key={valor}
                                className="flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-lg border p-2 text-xs font-medium has-checked:border-(--painel-detalhe) has-checked:bg-accent sm:text-sm"
                            >
                                <input
                                    type="radio"
                                    name="confirmacao"
                                    checked={valores.sinal === valor}
                                    onChange={() => {
                                        form.clearErrors('sinal');
                                        form.setData('sinal', valor);
                                    }}
                                />
                                {valor === 0
                                    ? 'Confirmar diretamente'
                                    : 'Cobrar sinal de ' + formatarPreco(valor)}
                            </label>
                        ))}
                    </fieldset>
                ) : (
                    <p className="text-xs text-muted-foreground">
                        Confirmação direta · Sinal indisponível para este
                        serviço.
                    </p>
                )}
                <p className="text-xs text-muted-foreground">
                    {valores.sinal
                        ? `Envie o link ao cliente. Ele terá ${manual.prazo} minutos a partir da reserva para pagar e confirmar.`
                        : 'Confirmação por e-mail, sem registrar pagamento.'}
                </p>
                {form.hasErrors && (
                    <div role="alert" className="text-sm text-destructive">
                        {Object.values(form.errors).map((erro, i) => (
                            <p key={i}>{erro}</p>
                        ))}
                    </div>
                )}
                <div className="flex flex-wrap justify-between gap-1 text-sm">
                    <span>
                        {valores.inicio.slice(11)} {valores.inicio && '·'}{' '}
                        {formatarDuracao(servico.duracao)}
                    </span>
                    <strong>{formatarPreco(servico.preco)}</strong>
                </div>
                <Button
                    className="h-11 w-full"
                    disabled={!pronto || form.processing}
                    type="submit"
                >
                    {form.processing
                        ? 'Salvando…'
                        : valores.sinal
                          ? 'Reservar e gerar link'
                          : 'Confirmar agendamento'}
                </Button>
            </div>
        </form>
    );
}
