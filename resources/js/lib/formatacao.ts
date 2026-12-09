const reais = new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
});

/**
 * 3550 vira "R$ 35,50". Zero vira "Gratuito".
 */
export function formatarPreco(centavos: number): string {
    return centavos === 0 ? 'Gratuito' : reais.format(centavos / 100);
}

/**
 * 30 vira "30 min", 60 vira "1h" e 90 vira "1h 30min".
 */
export function formatarDuracao(minutos: number): string {
    const horas = Math.floor(minutos / 60);
    const resto = minutos % 60;

    if (horas === 0) {
        return `${resto} min`;
    }

    return resto === 0 ? `${horas}h` : `${horas}h ${resto}min`;
}
