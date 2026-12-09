import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import ProfissionalController from '@/actions/App/Http/Controllers/ProfissionalController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useInitials } from '@/hooks/use-initials';
import { index } from '@/routes/profissionais';
import { create as novoServico } from '@/routes/servicos';

type Props = {
    /** null ao cadastrar um profissional novo. */
    profissional: {
        id: number;
        nome: string;
        usuario_id: number | null;
        ativo: boolean;
        foto_url: string | null;
        /** Ids dos serviços que ele faz. */
        servicos: number[];
    } | null;
    /** Todos os serviços do negócio. */
    servicos: { id: number; nome: string; ativo: boolean }[];
    /** Usuários do negócio que ainda não são outro profissional. */
    usuarios: { id: number; nome: string; email: string }[];
};

export default function FormularioDeProfissional({
    profissional,
    servicos,
    usuarios,
}: Props) {
    const editando = profissional !== null;
    const titulo = editando ? 'Editar profissional' : 'Novo profissional';
    const acao = editando
        ? ProfissionalController.update.form(profissional.id)
        : ProfissionalController.store.form();

    const getInitials = useInitials();
    const [previaDaFoto, setPreviaDaFoto] = useState<string | null>(
        profissional?.foto_url ?? null,
    );
    const [removerFoto, setRemoverFoto] = useState(false);

    return (
        <>
            <Head title={titulo} />

            <div className="flex max-w-xl flex-col gap-6 p-4 md:p-6">
                <Heading
                    title={titulo}
                    description="Quem atende e quais serviços faz. Os clientes escolhem o profissional ao agendar."
                />

                <Form {...acao} className="space-y-6">
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="nome">Nome</Label>
                                <Input
                                    id="nome"
                                    name="nome"
                                    defaultValue={profissional?.nome}
                                    required
                                    maxLength={100}
                                    placeholder="João"
                                    autoFocus={!editando}
                                />
                                <InputError message={errors.nome} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="foto">
                                    Foto{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (opcional)
                                    </span>
                                </Label>
                                <div className="flex items-center gap-4">
                                    <Avatar className="size-14">
                                        {previaDaFoto && !removerFoto && (
                                            <AvatarImage
                                                src={previaDaFoto}
                                                alt=""
                                                className="object-cover"
                                            />
                                        )}
                                        <AvatarFallback>
                                            {getInitials(
                                                profissional?.nome ?? '?',
                                            )}
                                        </AvatarFallback>
                                    </Avatar>
                                    <div className="grid flex-1 gap-2">
                                        <Input
                                            id="foto"
                                            name="foto"
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            onChange={(evento) => {
                                                const arquivo =
                                                    evento.target.files?.[0];
                                                setRemoverFoto(false);
                                                setPreviaDaFoto(
                                                    arquivo
                                                        ? URL.createObjectURL(
                                                              arquivo,
                                                          )
                                                        : (profissional?.foto_url ??
                                                              null),
                                                );
                                            }}
                                        />
                                        {profissional?.foto_url && (
                                            <label className="flex items-center gap-2 text-sm">
                                                <Checkbox
                                                    name="remover_foto"
                                                    value="1"
                                                    checked={removerFoto}
                                                    onCheckedChange={(valor) =>
                                                        setRemoverFoto(
                                                            valor === true,
                                                        )
                                                    }
                                                />
                                                Remover a foto atual
                                            </label>
                                        )}
                                    </div>
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    JPG, PNG ou WebP, até 2 MB.
                                </p>
                                <InputError message={errors.foto} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="usuario_id">
                                    Acesso ao painel
                                </Label>
                                <select
                                    id="usuario_id"
                                    name="usuario_id"
                                    defaultValue={
                                        profissional?.usuario_id ?? ''
                                    }
                                    className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                                    aria-describedby="usuario-ajuda"
                                >
                                    <option value="">
                                        Não entra no painel
                                    </option>
                                    {usuarios.map((usuario) => (
                                        <option
                                            key={usuario.id}
                                            value={usuario.id}
                                        >
                                            {usuario.nome} ({usuario.email})
                                        </option>
                                    ))}
                                </select>
                                <p
                                    id="usuario-ajuda"
                                    className="text-sm text-muted-foreground"
                                >
                                    Ligue a um usuário do painel se essa pessoa
                                    for ver a própria agenda. Se você também
                                    atende, escolha a sua conta.
                                </p>
                                <InputError message={errors.usuario_id} />
                            </div>

                            <fieldset className="grid gap-3">
                                <legend className="mb-2 text-sm font-medium">
                                    Serviços que faz
                                </legend>

                                {servicos.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        Nenhum serviço cadastrado ainda.{' '}
                                        <Link
                                            href={novoServico()}
                                            className="underline underline-offset-4"
                                        >
                                            Cadastre um serviço
                                        </Link>{' '}
                                        para escolher aqui.
                                    </p>
                                ) : (
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {servicos.map((servico) => (
                                            <label
                                                key={servico.id}
                                                className="flex items-center gap-2 rounded-md border p-3 text-sm"
                                            >
                                                <Checkbox
                                                    name="servicos[]"
                                                    value={String(servico.id)}
                                                    defaultChecked={profissional?.servicos.includes(
                                                        servico.id,
                                                    )}
                                                />
                                                <span
                                                    className={
                                                        servico.ativo
                                                            ? undefined
                                                            : 'text-muted-foreground'
                                                    }
                                                >
                                                    {servico.nome}
                                                    {!servico.ativo &&
                                                        ' (desativado)'}
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                )}
                                <InputError
                                    message={
                                        errors.servicos ??
                                        Object.entries(errors).find(([campo]) =>
                                            campo.startsWith('servicos.'),
                                        )?.[1]
                                    }
                                />
                            </fieldset>

                            <div className="flex items-center gap-3">
                                <Button
                                    disabled={processing}
                                    data-test="salvar-profissional-button"
                                >
                                    {editando
                                        ? 'Salvar'
                                        : 'Cadastrar profissional'}
                                </Button>
                                <Button variant="ghost" asChild>
                                    <Link href={index()}>Cancelar</Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

FormularioDeProfissional.layout = {
    breadcrumbs: [{ title: 'Profissionais', href: index() }],
};
