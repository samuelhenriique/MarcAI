import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import NegocioController from '@/actions/App/Http/Controllers/Settings/NegocioController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { edit } from '@/routes/negocio';

type Props = {
    negocio: {
        nome: string;
        slug: string;
        telefone: string | null;
        fuso_horario: string;
    };
    podeEditar: boolean;
    urlPublicaBase: string;
    fusosHorarios: string[];
};

/**
 * Mesma normalização que o servidor faz ao salvar (Str::slug):
 * "Barbearia Bélla Centro" vira "barbearia-bella-centro".
 */
function paraSlug(valor: string): string {
    return valor
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

/**
 * Campo do endereço com a prévia ao vivo de como fica a página pública.
 */
function CampoSlug({
    inicial,
    urlPublicaBase,
    erro,
}: {
    inicial: string;
    urlPublicaBase: string;
    erro?: string;
}) {
    const [slug, setSlug] = useState(inicial);

    return (
        <div className="grid gap-2">
            <Label htmlFor="slug">Endereço da página de agendamento</Label>
            <Input
                id="slug"
                name="slug"
                value={slug}
                onChange={(e) => setSlug(e.target.value)}
                required
                aria-describedby="slug-previa"
            />
            <p
                id="slug-previa"
                className="text-sm break-all text-muted-foreground"
            >
                Seus clientes vão agendar em{' '}
                <span className="font-medium text-foreground">
                    {urlPublicaBase}
                    {paraSlug(slug) || '…'}
                </span>
            </p>
            <InputError message={erro} />
        </div>
    );
}

export default function ConfiguracoesNegocio({
    negocio,
    podeEditar,
    urlPublicaBase,
    fusosHorarios,
}: Props) {
    return (
        <>
            <Head title="Configurações do negócio" />

            <h1 className="sr-only">Configurações do negócio</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Negócio"
                    description={
                        podeEditar
                            ? 'Nome, endereço da página de agendamento e contato'
                            : 'Só o dono do negócio pode alterar estes dados'
                    }
                />

                <Form
                    {...NegocioController.update.form()}
                    options={{ preserveScroll: true }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <fieldset disabled={!podeEditar} className="space-y-6">
                            <div className="grid gap-2">
                                <Label htmlFor="nome">Nome do negócio</Label>
                                <Input
                                    id="nome"
                                    name="nome"
                                    defaultValue={negocio.nome}
                                    required
                                    autoComplete="organization"
                                />
                                <InputError message={errors.nome} />
                            </div>

                            {/* A key faz o campo voltar ao endereço salvo depois de salvar */}
                            <CampoSlug
                                key={negocio.slug}
                                inicial={negocio.slug}
                                urlPublicaBase={urlPublicaBase}
                                erro={errors.slug}
                            />

                            <div className="grid gap-2">
                                <Label htmlFor="telefone">Telefone</Label>
                                <Input
                                    id="telefone"
                                    name="telefone"
                                    type="tel"
                                    defaultValue={negocio.telefone ?? ''}
                                    autoComplete="tel"
                                    placeholder="(48) 99999-9999"
                                />
                                <InputError message={errors.telefone} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="fuso_horario">
                                    Fuso horário
                                </Label>
                                <Select
                                    name="fuso_horario"
                                    defaultValue={negocio.fuso_horario}
                                    disabled={!podeEditar}
                                >
                                    <SelectTrigger id="fuso_horario">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {fusosHorarios.map((fuso) => (
                                            <SelectItem key={fuso} value={fuso}>
                                                {fuso
                                                    .replace('America/', '')
                                                    .replace(/_/g, ' ')}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-sm text-muted-foreground">
                                    Usado para mostrar os horários de
                                    atendimento e da agenda.
                                </p>
                                <InputError message={errors.fuso_horario} />
                            </div>

                            {podeEditar && (
                                <Button
                                    disabled={processing}
                                    data-test="atualizar-negocio-button"
                                >
                                    Salvar
                                </Button>
                            )}
                        </fieldset>
                    )}
                </Form>
            </div>
        </>
    );
}

ConfiguracoesNegocio.layout = {
    breadcrumbs: [
        {
            title: 'Configurações do negócio',
            href: edit(),
        },
    ],
};
