import { Form, Head, Link } from '@inertiajs/react';
import { Clock, KeyRound, Pencil, Plus } from 'lucide-react';
import ProfissionalController from '@/actions/App/Http/Controllers/ProfissionalController';
import Heading from '@/components/heading';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import { create, edit, index } from '@/routes/profissionais';
import { edit as editarHorarios } from '@/routes/profissionais/horarios';

type Profissional = {
    id: number;
    nome: string;
    ativo: boolean;
    foto_url: string | null;
    /** Usuário do painel ligado ao profissional, se houver. */
    usuario: { nome: string; email: string } | null;
    servicos: { id: number; nome: string; ativo: boolean }[];
    /** Se já tem algum intervalo de atendimento na semana. */
    tem_horarios: boolean;
};

type Props = {
    profissionais: Profissional[];
    podeGerenciar: boolean;
};

export default function Profissionais({ profissionais, podeGerenciar }: Props) {
    return (
        <>
            <Head title="Profissionais" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Profissionais"
                        description={
                            podeGerenciar
                                ? 'Quem atende no seu negócio e os serviços de cada um. Profissionais desativados não aparecem para os clientes.'
                                : 'Quem atende no negócio. Só o dono pode alterar os profissionais.'
                        }
                    />

                    {podeGerenciar && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Novo profissional
                            </Link>
                        </Button>
                    )}
                </div>

                {profissionais.length === 0 ? (
                    <div className="rounded-xl border border-dashed p-10 text-center">
                        <p className="font-medium">
                            Nenhum profissional cadastrado ainda
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {podeGerenciar
                                ? 'Cadastre quem atende e escolha os serviços de cada um.'
                                : 'Peça ao dono do negócio para cadastrar os profissionais.'}
                        </p>
                    </div>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {profissionais.map((profissional) => (
                            <LinhaDoProfissional
                                key={profissional.id}
                                profissional={profissional}
                                podeGerenciar={podeGerenciar}
                            />
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

function LinhaDoProfissional({
    profissional,
    podeGerenciar,
}: {
    profissional: Profissional;
    podeGerenciar: boolean;
}) {
    const getInitials = useInitials();
    const acaoDoStatus = profissional.ativo
        ? ProfissionalController.desativar
        : ProfissionalController.reativar;

    return (
        <li
            className="flex flex-wrap items-center gap-4 p-4"
            data-test={`profissional-${profissional.id}`}
        >
            <div
                className={
                    profissional.ativo
                        ? 'flex min-w-0 flex-1 items-start gap-3'
                        : 'flex min-w-0 flex-1 items-start gap-3 opacity-60'
                }
            >
                <Avatar className="size-10">
                    {profissional.foto_url && (
                        <AvatarImage
                            src={profissional.foto_url}
                            alt=""
                            className="object-cover"
                        />
                    )}
                    <AvatarFallback>
                        {getInitials(profissional.nome)}
                    </AvatarFallback>
                </Avatar>

                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-medium">{profissional.nome}</span>
                        {!profissional.ativo && (
                            <Badge variant="secondary">Desativado</Badge>
                        )}
                    </div>

                    {profissional.usuario && (
                        <p className="mt-0.5 inline-flex items-center gap-1 text-sm text-muted-foreground">
                            <KeyRound className="size-3.5" />
                            Entra no painel como {profissional.usuario.email}
                        </p>
                    )}

                    {!profissional.tem_horarios && (
                        <p className="mt-1 text-sm text-amber-700 dark:text-amber-400">
                            Sem horários de atendimento: não pode ser agendado.
                        </p>
                    )}

                    {profissional.servicos.length === 0 ? (
                        <p className="mt-1 text-sm text-amber-700 dark:text-amber-400">
                            Nenhum serviço escolhido: não pode ser agendado.
                        </p>
                    ) : (
                        <div className="mt-1.5 flex flex-wrap gap-1.5">
                            {profissional.servicos.map((servico) => (
                                <Badge
                                    key={servico.id}
                                    variant="outline"
                                    className={
                                        servico.ativo ? undefined : 'opacity-60'
                                    }
                                >
                                    {servico.nome}
                                </Badge>
                            ))}
                        </div>
                    )}
                </div>
            </div>

            {podeGerenciar && (
                <div className="flex items-center gap-2">
                    <Button variant="outline" size="sm" asChild>
                        <Link href={editarHorarios(profissional.id)}>
                            <Clock />
                            Horários
                        </Link>
                    </Button>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={edit(profissional.id)}>
                            <Pencil />
                            Editar
                        </Link>
                    </Button>

                    <Form
                        {...acaoDoStatus.form(profissional.id)}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <Button
                                variant="ghost"
                                size="sm"
                                disabled={processing}
                            >
                                {profissional.ativo ? 'Desativar' : 'Reativar'}
                            </Button>
                        )}
                    </Form>
                </div>
            )}
        </li>
    );
}

Profissionais.layout = {
    breadcrumbs: [
        {
            title: 'Profissionais',
            href: index(),
        },
    ],
};
