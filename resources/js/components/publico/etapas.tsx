import { cn } from '@/lib/utils';

/** Partes da área pública (agendar e remarcar pelo link). */

export function Etapa({
    numero,
    titulo,
    descricao,
    children,
}: {
    numero: number;
    titulo: string;
    descricao?: string;
    children: React.ReactNode;
}) {
    return (
        <section className="rounded-xl border bg-background p-4 sm:p-5">
            <div className="mb-3 flex items-center gap-2">
                <span className="flex size-6 items-center justify-center rounded-full bg-primary text-xs font-medium text-primary-foreground">
                    {numero}
                </span>
                <div>
                    <h2 className="font-medium">{titulo}</h2>
                    {descricao && (
                        <p className="text-sm text-muted-foreground first-letter:uppercase">
                            {descricao}
                        </p>
                    )}
                </div>
            </div>
            {children}
        </section>
    );
}

export function Opcao({
    ativa,
    onClick,
    dataTest,
    children,
}: {
    ativa: boolean;
    onClick: () => void;
    dataTest?: string;
    children: React.ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-pressed={ativa}
            data-test={dataTest}
            className={cn(
                'flex w-full rounded-lg border p-3 transition-colors hover:bg-accent',
                ativa && 'border-primary bg-accent ring-1 ring-primary',
            )}
        >
            {children}
        </button>
    );
}

export function Chip({
    ativo,
    onClick,
    className,
    dataTest,
    children,
}: {
    ativo: boolean;
    onClick: () => void;
    className?: string;
    dataTest?: string;
    children: React.ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-pressed={ativo}
            data-test={dataTest}
            className={cn(
                'inline-flex items-center gap-1.5 rounded-md border px-3 py-2 text-sm transition-colors hover:bg-accent',
                ativo &&
                    'border-primary bg-primary text-primary-foreground hover:bg-primary/90',
                className,
            )}
        >
            {children}
        </button>
    );
}
