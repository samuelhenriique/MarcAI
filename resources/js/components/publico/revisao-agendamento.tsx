import { Form } from '@inertiajs/react';
import PaginaDeAgendamentoController from '@/actions/App/Http/Controllers/PaginaDeAgendamentoController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatarPreco } from '@/lib/formatacao';

export default function RevisaoAgendamento({
    slug,
    adicionais,
    servico,
    profissional,
    horarioEscolhido,
}: {
    slug: string;
    adicionais: number[];
    servico: { id: number; sinal_centavos: number };
    profissional?: { id: number };
    horarioEscolhido: { valor: string };
}) {
    return (
        <Form
            {...PaginaDeAgendamentoController.agendar.form(slug)}
            options={{ preserveScroll: true }}
            className="grid gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <input type="hidden" name="servico_id" value={servico.id} />
                    {adicionais.map((id) => (
                        <input
                            key={id}
                            type="hidden"
                            name="adicionais[]"
                            value={id}
                        />
                    ))}
                    <input
                        type="hidden"
                        name="profissional_id"
                        value={profissional?.id ?? ''}
                    />
                    <input
                        type="hidden"
                        name="inicio"
                        value={horarioEscolhido.valor}
                    />

                    <div className="grid gap-2">
                        <Label htmlFor="nome">Nome</Label>
                        <Input
                            id="nome"
                            name="nome"
                            required
                            autoComplete="name"
                        />
                        <InputError message={errors.nome} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="email">E-mail</Label>
                        <Input
                            id="email"
                            name="email"
                            type="email"
                            required
                            autoComplete="email"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="telefone">Telefone</Label>
                        <Input
                            id="telefone"
                            name="telefone"
                            type="tel"
                            required
                            autoComplete="tel"
                            placeholder="(48) 99999-9999"
                        />
                        <InputError message={errors.telefone} />
                    </div>

                    <InputError
                        message={
                            errors.inicio ??
                            errors.servico_id ??
                            errors.profissional_id ??
                            errors.adicionais ??
                            Object.entries(errors).find(([campo]) =>
                                campo.startsWith('adicionais.'),
                            )?.[1]
                        }
                    />

                    {servico.sinal_centavos > 0 && (
                        <p
                            className="rounded-lg bg-muted p-3 text-sm"
                            data-test="aviso-sinal"
                        >
                            Para confirmar, você paga um sinal de{' '}
                            {formatarPreco(servico.sinal_centavos)} pelo Mercado
                            Pago. O horário fica reservado por 30 minutos.
                        </p>
                    )}

                    <Button
                        size="lg"
                        className="bg-[var(--marca)] text-[color:var(--sobre-marca)] hover:bg-[var(--marca)] hover:brightness-95"
                        disabled={processing}
                        data-test="confirmar-agendamento"
                    >
                        {servico.sinal_centavos > 0
                            ? 'Reservar e pagar o sinal'
                            : 'Confirmar agendamento'}
                    </Button>
                </>
            )}
        </Form>
    );
}
