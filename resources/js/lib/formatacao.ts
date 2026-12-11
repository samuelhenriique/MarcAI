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

/**
 * Datas vêm do servidor como "AAAA-MM-DD", já no fuso do negócio. Para o navegador
 * não mudar o dia pelo fuso de quem está vendo, a conta é feita sempre em UTC.
 */
function paraData(dia: string): Date {
    return new Date(`${dia}T12:00:00Z`);
}

const diaCurto = new Intl.DateTimeFormat('pt-BR', {
    weekday: 'short',
    day: '2-digit',
    month: '2-digit',
    timeZone: 'UTC',
});

const diaLongo = new Intl.DateTimeFormat('pt-BR', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    timeZone: 'UTC',
});

/**
 * "2026-12-14" vira "seg., 14/12".
 */
export function formatarDiaCurto(dia: string): string {
    return diaCurto.format(paraData(dia));
}

/**
 * "2026-12-14" vira "segunda-feira, 14 de dezembro".
 */
export function formatarDiaLongo(dia: string): string {
    return diaLongo.format(paraData(dia));
}

/**
 * Soma dias a uma data "AAAA-MM-DD": somarDias("2026-12-31", 1) vira "2027-01-01".
 */
export function somarDias(dia: string, quantidade: number): string {
    const data = paraData(dia);
    data.setUTCDate(data.getUTCDate() + quantidade);

    return data.toISOString().slice(0, 10);
}
