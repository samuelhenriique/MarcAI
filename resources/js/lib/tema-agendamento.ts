import type { CSSProperties } from 'react';

const marinho = '#172846';

// Luminância relativa sRGB para escolher o texto mais legível sobre a cor da marca.
function luminancia(cor: string) {
    const [r, g, b] = [1, 3, 5].map((i) => {
        const canal = parseInt(cor.slice(i, i + 2), 16) / 255;
        return canal <= 0.04045
            ? canal / 12.92
            : ((canal + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export function temaAgendamento(valor: string) {
    const cor = /^#[0-9a-f]{6}$/i.test(valor) ? valor : marinho;
    const luz = luminancia(cor);
    return {
        '--marca': cor,
        '--sobre-marca': luz > 0.179 ? '#000' : '#fff',
        '--destaque': `light-dark(${luz > 0.13 ? `color-mix(in srgb, ${cor} 38%, #000)` : cor}, ${luz < 0.45 ? `color-mix(in srgb, ${cor} 28%, #fff)` : cor})`,
    } as CSSProperties;
}
