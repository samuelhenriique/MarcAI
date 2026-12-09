import { Form, Head, Link } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import BloqueioController from '@/actions/App/Http/Controllers/BloqueioController';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/bloqueios';

type Bloqueio = {
    id: number;
    /** Já formatado no fuso do negócio, como "25/12/2026 (dia inteiro)". */
    periodo: string;
    motivo: string | null;
    /** null: vale para o negócio inteiro. */
    profissional: string | null;
    em_andamento: boolean;
};

type Props = {
    bloqueios: Bloqueio[];
    podeGerenciar: boolean;
};

export default function Bloqueios({ bloqueios, podeGerenciar }: Props) {
    return (
        <>
            <Head title="Bloqueios" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Bloqueios"
                        description="Feriados, folgas e outros períodos sem atendimento. Os horários bloqueados não aparecem para os clientes."
                    />

                    {podeGerenciar && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Novo bloqueio
                            </Link>
                        </Button>
                    )}
                </div>

                {bloqueios.length === 0 ? (
                    <div className="rounded-xl border border-dashed p-10 text-center">
                        <p className="font-medium">
                            Nenhum bloqueio pela frente
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {podeGerenciar
                                ? 'Cadastre feriados do negócio ou folgas de um profissional.'
                                : 'Só o dono pode cadastrar bloqueios.'}
                        </p>
                    </div>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {bloqueios.map((bloqueio) => (
                            <li
                                key={bloqueio.id}
                                className="flex flex-wrap items-center gap-4 p-4"
                                data-test={`bloqueio-${bloqueio.id}`}
                            >
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">
                                            {bloqueio.periodo}
                                        </span>
                                        {bloqueio.em_andamento && (
                                            <Badge>Em andamento</Badge>
                                        )}
                                    </div>
                                    <p className="mt-0.5 text-sm text-muted-foreground">
                                        {bloqueio.profissional
                                            ? `Só ${bloqueio.profissional}`
                                            : 'Negócio inteiro'}
                                        {bloqueio.motivo &&
                                            ` · ${bloqueio.motivo}`}
                                    </p>
                                </div>

                                {podeGerenciar && (
                                    <Form
                                        {...BloqueioController.destroy.form(
                                            bloqueio.id,
                                        )}
                                        options={{ preserveScroll: true }}
                                        onBefore={() =>
                                            confirm(
                                                `Remover o bloqueio de ${bloqueio.periodo}?`,
                                            )
                                        }
                                    >
                                        {({ processing }) => (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                <Trash2 />
                                                Remover
                                            </Button>
                                        )}
                                    </Form>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                <p className="text-sm text-muted-foreground">
                    Os bloqueios que já terminaram não aparecem aqui.
                </p>
            </div>
        </>
    );
}

Bloqueios.layout = {
    breadcrumbs: [{ title: 'Bloqueios', href: index() }],
};
