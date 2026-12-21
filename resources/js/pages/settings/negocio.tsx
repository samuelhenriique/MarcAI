import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import NegocioController from '@/actions/App/Http/Controllers/Settings/NegocioController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PersonalizarPagina, {
    type DadosPagina,
} from '@/components/personalizar-pagina';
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

type Props = DadosPagina & {
    negocio: {
        nome: string;
        slug: string;
        telefone: string | null;
        endereco: string | null;
        horario_funcionamento: string | null;
        fuso_horario: string;
        antecedencia_minima_minutos: number;
        limite_dias_futuro: number;
        intervalo_horarios_minutos: number;
        prazo_alteracao_minutos: number;
    };
    podeEditar: boolean;
    urlPublicaBase: string;
    fusosHorarios: string[];
    antecedenciasMinimas: number[];
    intervalosDeHorarios: number[];
    limiteDiasFuturoMaximo: number;
    prazosDeAlteracao: number[];
};

/**
 * Minutos por extenso: 0 vira "Sem antecedência", 30 vira "30 minutos",
 * 120 vira "2 horas" e 1440 vira "1 dia".
 */
function antecedenciaPorExtenso(minutos: number): string {
    if (minutos === 0) {
        return 'Sem antecedência';
    }

    if (minutos < 60) {
        return `${minutos} minutos`;
    }

    if (minutos < 1440) {
        const horas = minutos / 60;

        return horas === 1 ? '1 hora' : `${horas} horas`;
    }

    const dias = minutos / 1440;

    return dias === 1 ? '1 dia' : `${dias} dias`;
}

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
    aparencia,
    servicos,
    podeEditar,
    urlPublicaBase,
    fusosHorarios,
    antecedenciasMinimas,
    intervalosDeHorarios,
    limiteDiasFuturoMaximo,
    prazosDeAlteracao,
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

                {podeEditar && (
                    <PersonalizarPagina {...{ negocio, aparencia, servicos }} />
                )}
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
                                <Label htmlFor="endereco">
                                    Endereço do estabelecimento
                                </Label>
                                <Input
                                    id="endereco"
                                    name="endereco"
                                    defaultValue={negocio.endereco ?? ''}
                                    maxLength={255}
                                    placeholder="Rua das Flores, 123, Centro, Florianópolis, SC"
                                    aria-describedby="ajuda-endereco"
                                />
                                <p
                                    id="ajuda-endereco"
                                    className="text-sm text-muted-foreground"
                                >
                                    O endereço será público. Inclua a cidade e o
                                    estado para facilitar a localização no mapa.
                                </p>
                                <InputError message={errors.endereco} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="horario_funcionamento">
                                    Horário de funcionamento
                                </Label>
                                <textarea
                                    id="horario_funcionamento"
                                    name="horario_funcionamento"
                                    rows={3}
                                    className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm placeholder:text-muted-foreground"
                                    placeholder={
                                        'Segunda a sexta, das 9h às 18h\nSábado, das 9h às 13h'
                                    }
                                    defaultValue={
                                        negocio.horario_funcionamento ?? ''
                                    }
                                    maxLength={400}
                                    aria-describedby="ajuda-funcionamento"
                                />
                                <p
                                    id="ajuda-funcionamento"
                                    className="text-sm text-muted-foreground"
                                >
                                    Este texto aparece na página pública. As
                                    vagas seguem os horários dos profissionais e
                                    os bloqueios.
                                </p>
                                <InputError
                                    message={errors.horario_funcionamento}
                                />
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

                            <Heading
                                variant="small"
                                title="Agenda"
                                description="Quando e de quanto em quanto tempo os clientes podem agendar"
                            />

                            <div className="grid gap-2">
                                <Label htmlFor="antecedencia_minima_minutos">
                                    Antecedência mínima
                                </Label>
                                <Select
                                    name="antecedencia_minima_minutos"
                                    defaultValue={String(
                                        negocio.antecedencia_minima_minutos,
                                    )}
                                    disabled={!podeEditar}
                                >
                                    <SelectTrigger id="antecedencia_minima_minutos">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {antecedenciasMinimas.map((minutos) => (
                                            <SelectItem
                                                key={minutos}
                                                value={String(minutos)}
                                            >
                                                {antecedenciaPorExtenso(
                                                    minutos,
                                                )}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-sm text-muted-foreground">
                                    Com 2 horas, um cliente que entra às 10:00
                                    vê horários a partir das 12:00.
                                </p>
                                <InputError
                                    message={errors.antecedencia_minima_minutos}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="limite_dias_futuro">
                                    Agendar até quantos dias à frente
                                </Label>
                                <Input
                                    id="limite_dias_futuro"
                                    name="limite_dias_futuro"
                                    type="number"
                                    min={1}
                                    max={limiteDiasFuturoMaximo}
                                    defaultValue={negocio.limite_dias_futuro}
                                    required
                                    className="max-w-32"
                                />
                                <p className="text-sm text-muted-foreground">
                                    De 1 a {limiteDiasFuturoMaximo} dias,
                                    contando a partir de hoje.
                                </p>
                                <InputError
                                    message={errors.limite_dias_futuro}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="intervalo_horarios_minutos">
                                    Intervalo entre os horários oferecidos
                                </Label>
                                <Select
                                    name="intervalo_horarios_minutos"
                                    defaultValue={String(
                                        negocio.intervalo_horarios_minutos,
                                    )}
                                    disabled={!podeEditar}
                                >
                                    <SelectTrigger id="intervalo_horarios_minutos">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {intervalosDeHorarios.map((minutos) => (
                                            <SelectItem
                                                key={minutos}
                                                value={String(minutos)}
                                            >
                                                A cada {minutos} minutos
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-sm text-muted-foreground">
                                    Com 15 minutos, o cliente vê 09:00, 09:15,
                                    09:30...
                                </p>
                                <InputError
                                    message={errors.intervalo_horarios_minutos}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="prazo_alteracao_minutos">
                                    Prazo para o cliente cancelar ou remarcar
                                </Label>
                                <Select
                                    name="prazo_alteracao_minutos"
                                    defaultValue={String(
                                        negocio.prazo_alteracao_minutos,
                                    )}
                                    disabled={!podeEditar}
                                >
                                    <SelectTrigger id="prazo_alteracao_minutos">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {prazosDeAlteracao.map((minutos) => (
                                            <SelectItem
                                                key={minutos}
                                                value={String(minutos)}
                                            >
                                                {minutos === 0
                                                    ? 'Até a hora do atendimento'
                                                    : `Até ${antecedenciaPorExtenso(minutos)} antes`}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-sm text-muted-foreground">
                                    Pelo link que recebe por e-mail. Depois do
                                    prazo, o cliente precisa falar com o
                                    negócio.
                                </p>
                                <InputError
                                    message={errors.prazo_alteracao_minutos}
                                />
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
