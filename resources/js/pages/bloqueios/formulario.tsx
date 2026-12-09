import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import BloqueioController from '@/actions/App/Http/Controllers/BloqueioController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/bloqueios';

type Props = {
    profissionais: { id: number; nome: string; ativo: boolean }[];
    /** Data de hoje no fuso do negócio, como "2026-12-08". */
    hoje: string;
};

export default function FormularioDeBloqueio({ profissionais, hoje }: Props) {
    const [diaInteiro, setDiaInteiro] = useState(true);
    const [dataInicio, setDataInicio] = useState(hoje);

    return (
        <>
            <Head title="Novo bloqueio" />

            <div className="flex max-w-xl flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Novo bloqueio"
                    description="Um período em que não há atendimento, como um feriado ou a folga de um profissional."
                />

                <Form
                    {...BloqueioController.store.form()}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="profissional_id">
                                    Vale para
                                </Label>
                                <select
                                    id="profissional_id"
                                    name="profissional_id"
                                    defaultValue=""
                                    className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                                >
                                    <option value="">
                                        Negócio inteiro (todos os profissionais)
                                    </option>
                                    {profissionais.map((profissional) => (
                                        <option
                                            key={profissional.id}
                                            value={profissional.id}
                                        >
                                            Só {profissional.nome}
                                            {!profissional.ativo &&
                                                ' (desativado)'}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.profissional_id} />
                            </div>

                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="hidden"
                                    name="dia_inteiro"
                                    value={diaInteiro ? '1' : '0'}
                                />
                                <Checkbox
                                    checked={diaInteiro}
                                    onCheckedChange={(valor) =>
                                        setDiaInteiro(valor === true)
                                    }
                                />
                                Dia inteiro
                            </label>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="data_inicio">
                                        {diaInteiro ? 'Do dia' : 'Início'}
                                    </Label>
                                    <Input
                                        id="data_inicio"
                                        name="data_inicio"
                                        type="date"
                                        required
                                        min={hoje}
                                        value={dataInicio}
                                        onChange={(e) =>
                                            setDataInicio(e.target.value)
                                        }
                                    />
                                    {!diaInteiro && (
                                        <Input
                                            name="hora_inicio"
                                            type="time"
                                            step={300}
                                            required
                                            aria-label="Hora de início"
                                            defaultValue="12:00"
                                        />
                                    )}
                                    <InputError
                                        message={
                                            errors.data_inicio ??
                                            errors.hora_inicio
                                        }
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="data_fim">
                                        {diaInteiro ? 'Até o dia' : 'Fim'}
                                    </Label>
                                    <Input
                                        id="data_fim"
                                        name="data_fim"
                                        type="date"
                                        required
                                        min={dataInicio}
                                        defaultValue={hoje}
                                    />
                                    {!diaInteiro && (
                                        <Input
                                            name="hora_fim"
                                            type="time"
                                            step={300}
                                            required
                                            aria-label="Hora de fim"
                                            defaultValue="13:00"
                                        />
                                    )}
                                    <InputError
                                        message={
                                            errors.data_fim ?? errors.hora_fim
                                        }
                                    />
                                </div>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="motivo">
                                    Motivo{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (opcional, só o painel vê)
                                    </span>
                                </Label>
                                <Input
                                    id="motivo"
                                    name="motivo"
                                    maxLength={100}
                                    placeholder="Natal, consulta médica..."
                                />
                                <InputError message={errors.motivo} />
                            </div>

                            <div className="flex items-center gap-3">
                                <Button
                                    disabled={processing}
                                    data-test="salvar-bloqueio-button"
                                >
                                    Cadastrar bloqueio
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

FormularioDeBloqueio.layout = {
    breadcrumbs: [{ title: 'Bloqueios', href: index() }],
};
