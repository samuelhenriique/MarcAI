import { Monitor, Smartphone, RotateCcw } from 'lucide-react';
import { useRef, useState, type PointerEvent } from 'react';
import {
    ImagemRecortada,
    centralizado,
    type Recorte,
    type Recortes,
} from '@/components/publico/imagem-recortada';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';

type Marca = {
    negocio: { nome: string; telefone: string | null };
    logo?: string;
    recortes: Recortes;
};

export function PreviaCapa({
    src,
    mobile,
    negocio,
    logo,
    recortes,
}: Marca & { src: string; mobile: boolean }) {
    return (
        <div
            className="[container-type:inline-size] relative w-full overflow-hidden rounded-lg bg-neutral-800 text-white"
            style={{ aspectRatio: mobile ? '390 / 136' : '1280 / 210' }}
        >
            <ImagemRecortada
                src={src}
                className="absolute inset-0 size-full"
                recorte={mobile ? recortes.capa_mobile : recortes.capa}
            />
            <div
                className="pointer-events-none absolute inset-0 flex select-none"
                style={{
                    background: 'linear-gradient(90deg,#000b,#0007)',
                    alignItems: mobile ? 'end' : 'center',
                    padding: mobile ? '5.64cqw 4cqw' : '0 7cqw',
                }}
            >
                <div
                    className="flex items-center"
                    style={{ gap: mobile ? '4cqw' : '1.25cqw' }}
                >
                    {logo && (
                        <ImagemRecortada
                            src={logo}
                            recorte={recortes.logo}
                            conter
                            className={
                                mobile
                                    ? 'size-[16.4cqw] shrink-0 rounded-[3cqw] bg-white p-[1cqw]'
                                    : 'size-[7.5cqw] shrink-0 rounded-[1cqw] bg-white p-[.31cqw]'
                            }
                        />
                    )}
                    <div>
                        <div
                            style={{
                                font: `400 ${mobile ? '8.2' : '4.22'}cqw/1.08 Georgia, serif`,
                                letterSpacing: '-.045em',
                                overflowWrap: 'anywhere',
                            }}
                        >
                            {negocio.nome}
                        </div>
                        {negocio.telefone && (
                            <div
                                style={{
                                    fontSize: mobile ? '3.6cqw' : '1.1cqw',
                                    marginTop: mobile ? '2.56cqw' : '.78cqw',
                                }}
                            >
                                {negocio.telefone}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}

type Arraste = {
    inicioX: number;
    inicioY: number;
    posicao: Recorte;
    sobraX: number;
    sobraY: number;
};

function deslocar(inicio: number, delta: number, sobra: number) {
    if (Math.abs(sobra) < 1) return inicio;
    return Math.min(
        100,
        Math.max(0, Math.round(inicio - (delta * 100) / sobra)),
    );
}

export default function EditorRecorte({
    campo,
    nome,
    src,
    negocio,
    logo,
    recortes,
    fechar,
    aplicar,
}: Marca & {
    campo: string;
    nome: string;
    src: string;
    fechar: () => void;
    aplicar: (novos: Recortes) => void;
}) {
    const capa = campo === 'capa';
    const logotipo = campo === 'logo';
    const [ativo, setAtivo] = useState(campo);
    const [ajustes, setAjustes] = useState<Recortes>({
        [campo]: recortes[campo] ?? centralizado,
        ...(capa ? { capa_mobile: recortes.capa_mobile ?? centralizado } : {}),
    });
    const [falhou, setFalhou] = useState(false);
    const arraste = useRef<Arraste | null>(null);
    const atual = ajustes[ativo];
    function ajustar(parcial: Partial<Recorte>) {
        setAjustes((prev) => ({
            ...prev,
            [ativo]: { ...prev[ativo], ...parcial },
        }));
    }
    function iniciar(e: PointerEvent<HTMLDivElement>, chave: string) {
        if (!e.isPrimary || e.button !== 0) return;
        const alvo = e.currentTarget;
        const img = alvo.querySelector('img');
        if (!img?.naturalWidth) return;
        setAtivo(chave);
        alvo.setPointerCapture(e.pointerId);
        const posicao = ajustes[chave];
        const { width, height } = alvo.getBoundingClientRect();
        const escala =
            ((logotipo ? Math.min : Math.max)(
                width / img.naturalWidth,
                height / img.naturalHeight,
            ) *
                posicao.zoom) /
            100;
        arraste.current = {
            inicioX: e.clientX,
            inicioY: e.clientY,
            posicao,
            sobraX: img.naturalWidth * escala - width,
            sobraY: img.naturalHeight * escala - height,
        };
    }
    function mover(e: PointerEvent<HTMLDivElement>) {
        const a = arraste.current;
        if (!a || !e.currentTarget.hasPointerCapture(e.pointerId)) return;
        ajustar({
            x: deslocar(a.posicao.x, e.clientX - a.inicioX, a.sobraX),
            y: deslocar(a.posicao.y, e.clientY - a.inicioY, a.sobraY),
        });
    }
    function moldura(chave: string) {
        const mobile = chave === 'capa_mobile';
        const titulo = mobile ? 'Celular' : 'Desktop';
        return (
            <div
                key={chave}
                className={mobile ? 'mx-auto w-full max-w-[390px]' : 'w-full'}
            >
                {capa && (
                    <button
                        type="button"
                        aria-pressed={chave === ativo}
                        className="mb-2 flex items-center gap-2 text-sm font-medium text-muted-foreground aria-pressed:text-foreground"
                        onClick={() => setAtivo(chave)}
                    >
                        {mobile ? (
                            <Smartphone size={16} />
                        ) : (
                            <Monitor size={16} />
                        )}
                        {titulo}{' '}
                        <span className="text-xs font-normal">
                            {mobile ? '390 × 136' : '1280 × 210'}
                        </span>
                    </button>
                )}
                <div
                    data-recorte={chave}
                    className={
                        'cursor-grab touch-none overflow-hidden rounded-lg select-none active:cursor-grabbing ' +
                        (ativo === chave
                            ? 'ring-2 ring-primary ring-offset-2 ring-offset-background'
                            : 'ring-1 ring-border')
                    }
                    onPointerDown={(e) => iniciar(e, chave)}
                    onPointerMove={mover}
                    onLostPointerCapture={() => {
                        arraste.current = null;
                    }}
                    onErrorCapture={() => setFalhou(true)}
                >
                    {capa ? (
                        <PreviaCapa
                            {...{ src, mobile, negocio, logo }}
                            recortes={{ ...recortes, ...ajustes }}
                        />
                    ) : (
                        <ImagemRecortada
                            src={src}
                            conter={logotipo}
                            recorte={atual}
                            className={
                                logotipo
                                    ? 'aspect-square w-full bg-white'
                                    : 'aspect-[1.85] w-full'
                            }
                        />
                    )}
                </div>
            </div>
        );
    }

    return (
        <Dialog
            open
            onOpenChange={(aberto) => {
                if (!aberto) fechar();
            }}
        >
            <DialogContent className="max-h-[94dvh] gap-4 overflow-y-auto p-5 sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Ajustar imagem · {nome}</DialogTitle>
                    <DialogDescription>
                        Arraste a foto ou use os controles.{' '}
                        {capa
                            ? 'Selecione cada prévia para ajustar os enquadramentos separadamente.'
                            : 'Aumente o zoom para recortar a imagem.'}
                    </DialogDescription>
                </DialogHeader>
                {capa ? (
                    <div className="grid min-w-0 gap-4">
                        {moldura('capa')}
                        {moldura('capa_mobile')}
                    </div>
                ) : (
                    <div
                        className={
                            logotipo
                                ? 'mx-auto w-full max-w-64'
                                : 'mx-auto w-full max-w-md'
                        }
                    >
                        {moldura(campo)}
                    </div>
                )}
                {falhou && (
                    <p role="alert">
                        Não foi possível abrir a imagem. Selecione outro
                        arquivo.
                    </p>
                )}
                <div className="space-y-2">
                    <div className="flex items-center justify-between">
                        <strong className="text-sm">
                            {capa
                                ? ativo === 'capa'
                                    ? 'Desktop'
                                    : 'Celular'
                                : 'Enquadramento'}
                        </strong>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() => ajustar(centralizado)}
                        >
                            <RotateCcw />
                            Centralizar e redefinir
                        </Button>
                    </div>
                    {(['zoom', 'x', 'y'] as const).map((chave) => {
                        const texto = {
                            zoom: 'Zoom',
                            x: 'Horizontal',
                            y: 'Vertical',
                        }[chave];
                        return (
                            <label
                                key={chave}
                                className="grid grid-cols-[5rem_1fr_3rem] items-center gap-2 text-sm"
                            >
                                {texto}
                                <input
                                    aria-label={texto}
                                    className="h-6 w-full min-w-0 accent-primary"
                                    type="range"
                                    min={chave === 'zoom' ? 100 : 0}
                                    max={chave === 'zoom' ? 400 : 100}
                                    value={atual[chave]}
                                    onChange={(e) =>
                                        ajustar({
                                            [chave]: Number(e.target.value),
                                        })
                                    }
                                />
                                <span className="text-right tabular-nums">
                                    {atual[chave]}%
                                </span>
                            </label>
                        );
                    })}
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={fechar}>
                        Cancelar
                    </Button>
                    <Button
                        type="button"
                        disabled={falhou}
                        onClick={() => aplicar(ajustes)}
                    >
                        Aplicar recorte
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
