import { Form, Head, Link } from '@inertiajs/react';
import ServicoController from '@/actions/App/Http/Controllers/ServicoController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/servicos';

type Props = {
    opcoes: {
        id: number;
        nome: string;
        categoria: string | null;
        componentes: number[] | null;
        ativo: boolean;
    }[];

    /** Sem o Mercado Pago configurado, o sinal fica salvo mas não é cobrado. */
    mercadoPagoConfigurado: boolean;
    /** null ao cadastrar um serviço novo. */
    servico: {
        id: number;
        categoria: string | null;
        destaque: boolean;
        componentes: number[] | null;
        nome: string;
        descricao: string | null;
        duracao_minutos: number;
        /** Em reais, como o dono digita: "35,50". */
        preco: string;
        /** Em reais; vazio quando não cobra sinal. */
        sinal: string;
        ativo: boolean;
    } | null;
};

export default function FormularioDeServico({
    servico,
    mercadoPagoConfigurado,
    opcoes,
}: Props) {
    const editando = servico !== null;
    const titulo = editando ? 'Editar serviço' : 'Novo serviço';
    const acao = editando
        ? ServicoController.update.form(servico.id)
        : ServicoController.store.form();

    return (
        <>
            <Head title={titulo} />

            <div className="flex max-w-xl flex-col gap-6 p-4 md:p-6">
                <Heading
                    title={titulo}
                    description="Nome, duração e preço que os clientes vão ver ao agendar."
                />

                <Form {...acao} className="space-y-6">
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="nome">Nome</Label>
                                <Input
                                    id="nome"
                                    name="nome"
                                    defaultValue={servico?.nome}
                                    required
                                    maxLength={100}
                                    placeholder="Corte masculino"
                                    autoFocus={!editando}
                                />
                                <InputError message={errors.nome} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="categoria">Categoria</Label>
                                <Input
                                    id="categoria"
                                    name="categoria"
                                    list="categorias"
                                    maxLength={60}
                                    defaultValue={servico?.categoria ?? ''}
                                    placeholder="Ex. Cabelo, Barba ou Combos"
                                />
                                <datalist id="categorias">
                                    {Array.from(
                                        new Set(opcoes.map((o) => o.categoria)),
                                    ).map(
                                        (nome) =>
                                            nome && (
                                                <option
                                                    key={nome}
                                                    value={nome}
                                                />
                                            ),
                                    )}
                                </datalist>
                                <InputError message={errors.categoria} />
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name="destaque"
                                        value="1"
                                        defaultChecked={servico?.destaque}
                                    />
                                    Destacar na página de agendamento
                                </label>
                            </div>
                            <fieldset className="space-y-2 rounded-xl border p-4">
                                <legend className="px-1 font-medium">
                                    Serviços incluídos no combo
                                </legend>
                                <p className="text-sm text-muted-foreground">
                                    Para um serviço avulso, deixe em branco.
                                    Para um combo, marque dois ou mais itens e
                                    informe o preço e a duração do conjunto.
                                    Vincule os profissionais ao combo em
                                    Profissionais.
                                </p>
                                <div className="max-h-48 overflow-auto">
                                    {opcoes
                                        .filter(
                                            (o) =>
                                                o.id !== servico?.id &&
                                                !o.componentes,
                                        )
                                        .map((o) => (
                                            <label
                                                key={o.id}
                                                className="flex items-center gap-2 py-2 text-sm"
                                            >
                                                <input
                                                    type="checkbox"
                                                    name="componentes[]"
                                                    value={o.id}
                                                    defaultChecked={servico?.componentes?.includes(
                                                        o.id,
                                                    )}
                                                    // Inativo só fica marcável se já estava no combo, para poder desmarcar
                                                    disabled={
                                                        !o.ativo &&
                                                        !servico?.componentes?.includes(
                                                            o.id,
                                                        )
                                                    }
                                                />
                                                {o.nome}
                                                {!o.ativo && ' (inativo)'}
                                            </label>
                                        ))}
                                </div>
                                <InputError message={errors.componentes} />
                            </fieldset>
                            <div className="grid gap-2">
                                <Label htmlFor="descricao">
                                    Descrição{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (opcional)
                                    </span>
                                </Label>
                                <textarea
                                    id="descricao"
                                    name="descricao"
                                    defaultValue={servico?.descricao ?? ''}
                                    maxLength={1000}
                                    rows={3}
                                    className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                                />
                                <InputError message={errors.descricao} />
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="duracao_minutos">
                                        Duração (minutos)
                                    </Label>
                                    <Input
                                        id="duracao_minutos"
                                        name="duracao_minutos"
                                        type="number"
                                        inputMode="numeric"
                                        min={5}
                                        max={480}
                                        step={5}
                                        defaultValue={
                                            servico?.duracao_minutos ?? 30
                                        }
                                        required
                                        aria-describedby="duracao-ajuda"
                                    />
                                    <p
                                        id="duracao-ajuda"
                                        className="text-sm text-muted-foreground"
                                    >
                                        De 5 em 5 minutos, até 8 horas.
                                    </p>
                                    <InputError
                                        message={errors.duracao_minutos}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="preco">Preço (R$)</Label>
                                    <Input
                                        id="preco"
                                        name="preco"
                                        inputMode="decimal"
                                        defaultValue={servico?.preco ?? ''}
                                        required
                                        placeholder="35,00"
                                        aria-describedby="preco-ajuda"
                                    />
                                    <p
                                        id="preco-ajuda"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Use 0 para um serviço gratuito.
                                    </p>
                                    <InputError message={errors.preco} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="sinal">
                                        Sinal (R$, opcional)
                                    </Label>
                                    <Input
                                        id="sinal"
                                        name="sinal"
                                        inputMode="decimal"
                                        defaultValue={servico?.sinal ?? ''}
                                        placeholder="10,00"
                                        aria-describedby="sinal-ajuda"
                                    />
                                    <p
                                        id="sinal-ajuda"
                                        className="text-sm text-muted-foreground"
                                    >
                                        {mercadoPagoConfigurado
                                            ? 'O cliente paga pelo Mercado Pago para confirmar o agendamento; sem pagamento em 30 minutos, a reserva é cancelada. Deixe em branco para não cobrar.'
                                            : 'O Mercado Pago ainda não foi configurado neste servidor: o sinal fica salvo, mas só é cobrado depois de configurar (veja o README).'}
                                    </p>
                                    <InputError message={errors.sinal} />
                                </div>
                            </div>

                            <div className="flex items-center gap-3">
                                <Button
                                    disabled={processing}
                                    data-test="salvar-servico-button"
                                >
                                    {editando ? 'Salvar' : 'Cadastrar serviço'}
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

FormularioDeServico.layout = {
    breadcrumbs: [{ title: 'Serviços', href: index() }],
};
