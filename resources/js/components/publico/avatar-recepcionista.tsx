import { useEffect, useState } from 'react';
import { cn } from '@/lib/utils';

/** Nome da recepcionista virtual. Fictícia: o chat sempre diz que é uma assistente com IA. */
export const NOME_DA_RECEPCIONISTA = 'Bia';

/** Foto da recepcionista (pessoa fictícia). Sem o arquivo, fica a ilustração. */
const FOTO = '/images/recepcionista.webp';

/** Mostra a foto só depois de carregada; até lá (ou sem o arquivo), a ilustração. */
function useFotoCarregada(): boolean {
    const [carregada, setCarregada] = useState(false);

    useEffect(() => {
        const imagem = new Image();
        imagem.onload = () => setCarregada(true);
        imagem.src = FOTO;
    }, []);

    return carregada;
}

/**
 * Rosto da recepcionista virtual (fictícia): a foto, ou um retrato ilustrado com fone
 * de atendimento, com o fundo na cor do negócio (--marca).
 */
export function AvatarRecepcionista({ className }: { className?: string }) {
    const fotoCarregada = useFotoCarregada();

    if (fotoCarregada) {
        return (
            <img
                src={FOTO}
                alt={`${NOME_DA_RECEPCIONISTA}, recepcionista virtual`}
                className={cn('shrink-0 rounded-full object-cover', className)}
            />
        );
    }

    return (
        <svg
            viewBox="0 0 64 64"
            className={cn('shrink-0 rounded-full', className)}
            role="img"
            aria-label={`${NOME_DA_RECEPCIONISTA}, recepcionista virtual`}
        >
            <defs>
                <clipPath id="recepcionista-recorte">
                    <circle cx="32" cy="32" r="32" />
                </clipPath>
            </defs>
            <g clipPath="url(#recepcionista-recorte)">
                <rect width="64" height="64" fill="var(--marca, #1d3a8f)" />
                <circle cx="32" cy="30" r="26" fill="#ffffff" opacity="0.12" />

                {/* Cabelo atrás dos ombros */}
                <path
                    d="M16 34c0-12 7-20 16-20s16 8 16 20v16H16z"
                    fill="#2b1a12"
                />

                {/* Corpo: blusa e gola */}
                <path d="M10 64c1-11 10-17 22-17s21 6 22 17z" fill="#f4f6fb" />
                <path
                    d="M25 48l7 8 7-8c-2-1-4.5-1.5-7-1.5s-5 .5-7 1.5z"
                    fill="var(--marca, #1d3a8f)"
                    opacity="0.85"
                />

                {/* Pescoço e rosto */}
                <path d="M28 40h8v8.5c-2.5 1.5-5.5 1.5-8 0z" fill="#d89c74" />
                <ellipse cx="32" cy="31" rx="10.5" ry="12" fill="#eab08a" />

                {/* Cabelo na frente, com coque */}
                <circle cx="32" cy="13" r="5.5" fill="#2b1a12" />
                <path
                    d="M21.5 30c-.5-8 4.5-13 10.5-13s11 5 10.5 13c-2.5-4.5-6-7-10.5-7.5-3 2.5-7 4.5-10.5 7.5z"
                    fill="#3a2418"
                />

                {/* Olhos, sobrancelhas, bochechas e sorriso */}
                <path
                    d="M25.5 27.2c1.2-.8 2.6-.8 3.6 0M34.9 27.2c1.2-.8 2.6-.8 3.6 0"
                    stroke="#3a2418"
                    strokeWidth="1"
                    strokeLinecap="round"
                    fill="none"
                />
                <ellipse cx="27.4" cy="30.4" rx="1.2" ry="1.5" fill="#2b1a12" />
                <ellipse cx="36.6" cy="30.4" rx="1.2" ry="1.5" fill="#2b1a12" />
                <circle cx="25" cy="34.5" r="2" fill="#e88d7a" opacity="0.45" />
                <circle cx="39" cy="34.5" r="2" fill="#e88d7a" opacity="0.45" />
                <path
                    d="M28.6 36.2c1.9 2 4.9 2 6.8 0"
                    stroke="#a4523f"
                    strokeWidth="1.3"
                    strokeLinecap="round"
                    fill="none"
                />

                {/* Fone de atendimento com microfone */}
                <path
                    d="M20.5 31c0-8 5-13.5 11.5-13.5S43.5 23 43.5 31"
                    stroke="#1c2230"
                    strokeWidth="1.8"
                    fill="none"
                />
                <rect
                    x="18.6"
                    y="28.5"
                    width="4"
                    height="7"
                    rx="2"
                    fill="#1c2230"
                />
                <rect
                    x="41.4"
                    y="28.5"
                    width="4"
                    height="7"
                    rx="2"
                    fill="#1c2230"
                />
                <path
                    d="M21 35c0 4 3 6.5 7.5 6.5"
                    stroke="#1c2230"
                    strokeWidth="1.4"
                    strokeLinecap="round"
                    fill="none"
                />
                <circle cx="29" cy="41.5" r="1.4" fill="#1c2230" />
            </g>
        </svg>
    );
}
