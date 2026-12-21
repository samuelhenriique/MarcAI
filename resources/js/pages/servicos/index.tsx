import { Form, Head, Link } from '@inertiajs/react';
import { Clock, Pencil, Plus } from 'lucide-react';
import ServicoController from '@/actions/App/Http/Controllers/ServicoController';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatarDuracao, formatarPreco } from '@/lib/formatacao';
import { create, edit, index } from '@/routes/servicos';

type Servico = {
    id: number;
    nome: string;
    categoria: string | null;
    componentes: number[] | null;
    destaque: boolean;
    descricao: string | null;
    duracao_minutos: number;
    preco_centavos: number;
    sinal_centavos: number;
    ativo: boolean;
};

type Props = {
    servicos: Servico[];
    podeGerenciar: boolean;
};

export default function Servicos({ servicos, podeGerenciar }: Props) {
    return (
        <>
            <Head title="Serviços" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Serviços"
                        description={
                            podeGerenciar
                                ? 'O que o seu negócio oferece. Serviços desativados não aparecem para os clientes.'
                                : 'O que o negócio oferece. Só o dono pode alterar os serviços.'
                        }
                    />

                    {podeGerenciar && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Novo serviço
                            </Link>
                        </Button>
                    )}
                </div>

                {servicos.length === 0 ? (
                    <div className="rounded-xl border border-dashed p-10 text-center">
                        <p className="font-medium">
                            Nenhum serviço cadastrado ainda
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {podeGerenciar
                                ? 'Cadastre o primeiro para que os clientes possam agendar.'
                                : 'Peça ao dono do negócio para cadastrar os serviços.'}
                        </p>
                    </div>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {servicos.map((servico) => (
                            <LinhaDoServico
                                key={servico.id}
                                servico={servico}
                                podeGerenciar={podeGerenciar}
                                inativosNoCombo={servicos.filter(
                                    (outro) =>
                                        !outro.ativo &&
                                        servico.componentes?.includes(outro.id),
                                )}
                            />
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

function LinhaDoServico({
    servico,
    podeGerenciar,
    inativosNoCombo,
}: {
    servico: Servico;
    podeGerenciar: boolean;
    /** Serviços desativados que fazem parte deste combo. */
    inativosNoCombo: Servico[];
}) {
    const acaoDoStatus = servico.ativo
        ? ServicoController.desativar
        : ServicoController.reativar;

    return (
        <li
            className="flex flex-wrap items-center gap-4 p-4"
            data-test={`servico-${servico.id}`}
        >
            <div
                className={
                    servico.ativo
                        ? 'min-w-0 flex-1'
                        : 'min-w-0 flex-1 opacity-60'
                }
            >
                <div className="flex flex-wrap items-center gap-2">
                    <span className="font-medium">{servico.nome}</span>
                    <span className="text-xs text-muted-foreground">
                        {[
                            servico.categoria,
                            servico.destaque && 'Destaque',
                            servico.componentes && 'Combo',
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </span>
                    {!servico.ativo && (
                        <Badge variant="secondary">Desativado</Badge>
                    )}
                    {servico.ativo && inativosNoCombo.length > 0 && (
                        <Badge
                            variant="outline"
                            className="border-amber-500/60 text-amber-700 dark:text-amber-400"
                            title={`Desativado: ${inativosNoCombo.map((s) => s.nome).join(', ')}. O combo continua à venda.`}
                        >
                            Combo com serviço desativado
                        </Badge>
                    )}
                </div>
                {servico.descricao && (
                    <p className="mt-0.5 line-clamp-2 text-sm text-muted-foreground">
                        {servico.descricao}
                    </p>
                )}
                <p className="mt-1 flex items-center gap-3 text-sm text-muted-foreground">
                    <span className="inline-flex items-center gap-1">
                        <Clock className="size-3.5" />
                        {formatarDuracao(servico.duracao_minutos)}
                    </span>
                    <span className="font-medium text-foreground">
                        {formatarPreco(servico.preco_centavos)}
                    </span>
                    {servico.sinal_centavos > 0 && (
                        <span>
                            sinal {formatarPreco(servico.sinal_centavos)}
                        </span>
                    )}
                </p>
            </div>

            {podeGerenciar && (
                <div className="flex items-center gap-2">
                    <Button variant="outline" size="sm" asChild>
                        <Link href={edit(servico.id)}>
                            <Pencil />
                            Editar
                        </Link>
                    </Button>

                    <Form
                        {...acaoDoStatus.form(servico.id)}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <Button
                                variant="ghost"
                                size="sm"
                                disabled={processing}
                            >
                                {servico.ativo ? 'Desativar' : 'Reativar'}
                            </Button>
                        )}
                    </Form>
                </div>
            )}
        </li>
    );
}

Servicos.layout = {
    breadcrumbs: [
        {
            title: 'Serviços',
            href: index(),
        },
    ],
};
