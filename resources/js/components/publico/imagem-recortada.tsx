import type { CSSProperties } from 'react';

export type Recorte = { x: number; y: number; zoom: number };
export type Recortes = Record<string, Recorte>;
export const centralizado: Recorte = { x: 50, y: 50, zoom: 100 };

export function ImagemRecortada({
    src,
    recorte,
    mobile,
    conter = false,
    className = '',
    lazy = false,
}: {
    src: string;
    recorte?: Recorte | null;
    mobile?: Recorte;
    conter?: boolean;
    className?: string;
    lazy?: boolean;
}) {
    const base = recorte ?? centralizado;
    const celular = mobile ?? base;
    // A origem do zoom acompanha o object-position. Assim, as bordas continuam
    // dentro da moldura mesmo quando o enquadramento está em 0% ou 100%.
    const estilo = {
        '--posicao': `${base.x}% ${base.y}%`,
        '--escala': base.zoom / 100,
        '--posicao-mobile': `${celular.x}% ${celular.y}%`,
        '--escala-mobile': celular.zoom / 100,
    } as CSSProperties;
    return (
        <span className={'block overflow-hidden ' + className} style={estilo}>
            <img
                src={src}
                alt=""
                draggable={false}
                loading={lazy ? 'lazy' : 'eager'}
                className="pointer-events-none block size-full select-none [--foco:var(--posicao)] [--zoom:var(--escala)] [@media(max-width:800px)]:[--foco:var(--posicao-mobile)] [@media(max-width:800px)]:[--zoom:var(--escala-mobile)]"
                style={{
                    objectFit: conter ? 'contain' : 'cover',
                    objectPosition: 'var(--foco)',
                    transformOrigin: 'var(--foco)',
                    transform: 'scale(var(--zoom))',
                }}
            />
        </span>
    );
}
