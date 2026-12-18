import { Bot } from 'lucide-react';
import { cn } from '@/lib/utils';

type Linha = {
    hora: string;
    /** Escrito à caneta; sem texto, o horário está livre. */
    cliente?: string;
    servico?: string;
    /** Passado no marca-texto: o próximo atendimento. */
    destaque?: boolean;
};

const DIA: Linha[] = [
    { hora: '09:00', cliente: 'Marina', servico: 'corte' },
    { hora: '09:30' },
    {
        hora: '10:00',
        cliente: 'João',
        servico: 'corte e barba',
        destaque: true,
    },
    { hora: '11:00', cliente: 'Paula', servico: 'barba' },
    { hora: '11:30' },
    { hora: '14:00', cliente: 'Rafael', servico: 'corte' },
];

/**
 * A folha de agenda do balcão, com os horários escritos à caneta. Na primeira
 * visita, os nomes aparecem um a um, como se alguém estivesse anotando.
 */
export function AgendaDePapel({ className }: { className?: string }) {
    let ordem = 0;

    return (
        <div className={cn('relative mb-24', className)}>
            <div
                className="relative rounded-lg border bg-card pt-5 pb-8 shadow-[0_1px_0_var(--border),0_18px_40px_-24px_rgb(29_58_143/0.35)]"
                aria-label="Exemplo de agenda do dia"
                role="img"
            >
                {/* Argolas da agenda */}
                <div className="absolute -top-2.5 right-0 left-0 flex justify-center gap-16">
                    {[0, 1, 2].map((i) => (
                        <span
                            key={i}
                            className="h-5 w-2.5 rounded-full border-2 border-muted-foreground/40 bg-background"
                        />
                    ))}
                </div>

                <p className="px-6 pb-3 text-sm font-semibold text-muted-foreground">
                    Segunda, 21 de dezembro
                </p>

                <ol className="relative">
                    {/* Margem da folha */}
                    <span className="absolute inset-y-0 left-[4.75rem] w-px bg-tinta/25" />
                    {DIA.map((linha) => {
                        const atraso = linha.cliente ? ordem++ * 260 + 300 : 0;

                        return (
                            <li
                                key={linha.hora}
                                className="flex h-12 items-center border-b border-border/80 last:border-b-0"
                            >
                                <time className="w-[4.75rem] shrink-0 pl-6 text-sm text-muted-foreground tabular-nums">
                                    {linha.hora}
                                </time>
                                {linha.cliente ? (
                                    <span
                                        className="escrita ml-4 font-mao text-2xl leading-none text-tinta"
                                        style={{
                                            animationDelay: `${atraso}ms`,
                                        }}
                                    >
                                        <span
                                            className={cn(
                                                linha.destaque &&
                                                    'marca-texto px-1',
                                            )}
                                        >
                                            {linha.cliente}
                                        </span>
                                        <span className="text-xl text-tinta/70">
                                            {' '}
                                            – {linha.servico}
                                        </span>
                                    </span>
                                ) : (
                                    <span className="ml-4 text-sm text-muted-foreground/70">
                                        livre
                                    </span>
                                )}
                            </li>
                        );
                    })}
                </ol>
            </div>

            {/* O assistente atendendo enquanto o dono trabalha */}
            <div className="absolute -bottom-24 -left-2 flex w-64 flex-col gap-2 sm:-left-10">
                <p className="self-end rounded-lg rounded-br-sm bg-primary px-3 py-2 text-sm text-primary-foreground shadow-md">
                    Tem horário segunda às 9h30?
                </p>
                <p className="flex gap-2 rounded-lg rounded-bl-sm border bg-card px-3 py-2 text-sm shadow-md">
                    <Bot className="mt-0.5 size-4 shrink-0 text-tinta" />
                    Tem sim! Confira o resumo e toque em confirmar.
                </p>
            </div>
        </div>
    );
}
