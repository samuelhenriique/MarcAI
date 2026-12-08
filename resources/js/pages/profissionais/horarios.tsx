import { Head, Link, useForm } from '@inertiajs/react';
import { Copy, Plus, X } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index } from '@/routes/profissionais';
import { update } from '@/routes/profissionais/horarios';

type Intervalo = {
    /** 0 = domingo ... 6 = sábado */
    dia_semana: number;
    /** "09:00" */
    inicio: string;
    fim: string;
};

type Props = {
    profissional: { id: number; nome: string; ativo: boolean };
    intervalos: Intervalo[];
    /** Nomes dos dias, de domingo (0) a sábado (6). */
    diasDaSemana: string[];
};

/** A semana começa na segunda, como na agenda de um negócio. */
const ORDEM_DOS_DIAS = [1, 2, 3, 4, 5, 6, 0];
const DIAS_UTEIS = [1, 2, 3, 4, 5];

function somarUmaHora(hora: string): string {
    const [horas, minutos] = hora.split(':').map(Number);
    const total = Math.min(horas * 60 + minutos + 60, 23 * 60 + 55);

    return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
}

export default function HorariosDoProfissional({
    profissional,
    intervalos,
    diasDaSemana,
}: Props) {
    const form = useForm<{ intervalos: Intervalo[] }>({ intervalos });

    const adicionar = (dia: number) => {
        const doDia = form.data.intervalos.filter((i) => i.dia_semana === dia);
        const ultimo = doDia[doDia.length - 1];

        form.setData('intervalos', [
            ...form.data.intervalos,
            ultimo
                ? {
                      dia_semana: dia,
                      inicio: ultimo.fim,
                      fim: somarUmaHora(ultimo.fim),
                  }
                : { dia_semana: dia, inicio: '09:00', fim: '18:00' },
        ]);
    };

    const alterar = (
        indice: number,
        campo: 'inicio' | 'fim',
        valor: string,
    ) => {
        form.setData(
            'intervalos',
            form.data.intervalos.map((intervalo, i) =>
                i === indice ? { ...intervalo, [campo]: valor } : intervalo,
            ),
        );
    };

    const remover = (indice: number) => {
        form.setData(
            'intervalos',
            form.data.intervalos.filter((_, i) => i !== indice),
        );
    };

    const copiarSegundaParaDiasUteis = () => {
        const segunda = form.data.intervalos.filter((i) => i.dia_semana === 1);

        form.setData('intervalos', [
            ...form.data.intervalos.filter(
                (i) => !DIAS_UTEIS.includes(i.dia_semana),
            ),
            ...DIAS_UTEIS.flatMap((dia) =>
                segunda.map((i) => ({ ...i, dia_semana: dia })),
            ),
        ]);
    };

    const salvar = (evento: FormEvent) => {
        evento.preventDefault();
        form.put(update.url(profissional.id));
    };

    const erro = (indice: number, campo: 'inicio' | 'fim') =>
        form.errors[
            `intervalos.${indice}.${campo}` as keyof typeof form.errors
        ];

    const temSegunda = form.data.intervalos.some((i) => i.dia_semana === 1);

    return (
        <>
            <Head title={`Horários de ${profissional.nome}`} />

            <form
                onSubmit={salvar}
                className="flex max-w-2xl flex-col gap-6 p-4 md:p-6"
            >
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={`Horários de ${profissional.nome}`}
                        description="Quando atende em cada dia da semana. Um dia pode ter mais de um intervalo, como manhã e tarde. Dias sem intervalo ficam fechados."
                    />

                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={copiarSegundaParaDiasUteis}
                        disabled={!temSegunda}
                    >
                        <Copy />
                        Copiar segunda para os dias úteis
                    </Button>
                </div>

                <ul className="divide-y rounded-xl border">
                    {ORDEM_DOS_DIAS.map((dia) => {
                        const doDia = form.data.intervalos
                            .map((intervalo, indice) => ({ intervalo, indice }))
                            .filter(
                                ({ intervalo }) => intervalo.dia_semana === dia,
                            );

                        return (
                            <li
                                key={dia}
                                className="flex flex-col gap-3 p-4 sm:flex-row sm:items-start"
                                data-test={`dia-${dia}`}
                            >
                                <span className="w-24 shrink-0 pt-2 font-medium">
                                    {diasDaSemana[dia]}
                                </span>

                                <div className="flex flex-1 flex-col gap-2">
                                    {doDia.length === 0 && (
                                        <span className="pt-2 text-sm text-muted-foreground">
                                            Fechado
                                        </span>
                                    )}

                                    {doDia.map(({ intervalo, indice }) => (
                                        <div
                                            key={indice}
                                            className="grid gap-1"
                                        >
                                            <div className="flex items-center gap-2">
                                                <Input
                                                    type="time"
                                                    step={300}
                                                    required
                                                    aria-label={`${diasDaSemana[dia]}: início`}
                                                    value={intervalo.inicio}
                                                    onChange={(e) =>
                                                        alterar(
                                                            indice,
                                                            'inicio',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="w-32"
                                                />
                                                <span className="text-sm text-muted-foreground">
                                                    às
                                                </span>
                                                <Input
                                                    type="time"
                                                    step={300}
                                                    required
                                                    aria-label={`${diasDaSemana[dia]}: fim`}
                                                    value={intervalo.fim}
                                                    onChange={(e) =>
                                                        alterar(
                                                            indice,
                                                            'fim',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className="w-32"
                                                />
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label="Remover intervalo"
                                                    onClick={() =>
                                                        remover(indice)
                                                    }
                                                >
                                                    <X />
                                                </Button>
                                            </div>
                                            <InputError
                                                message={
                                                    erro(indice, 'inicio') ??
                                                    erro(indice, 'fim')
                                                }
                                            />
                                        </div>
                                    ))}

                                    <div>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => adicionar(dia)}
                                        >
                                            <Plus />
                                            {doDia.length === 0
                                                ? 'Abrir este dia'
                                                : 'Adicionar intervalo'}
                                        </Button>
                                    </div>
                                </div>
                            </li>
                        );
                    })}
                </ul>

                <InputError message={form.errors.intervalos} />

                <div className="flex items-center gap-3">
                    <Button
                        disabled={form.processing}
                        data-test="salvar-horarios-button"
                    >
                        Salvar horários
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href={index()}>Cancelar</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

HorariosDoProfissional.layout = {
    breadcrumbs: [{ title: 'Profissionais', href: index() }],
};
