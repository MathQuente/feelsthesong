/** The calendar's months are "YYYY-MM", oldest first. */
export const yearsOf = (months: string[]) => [
    ...new Set(months.map((key) => Number(key.slice(0, 4)))),
];

const NAMES = [
    'Janeiro',
    'Fevereiro',
    'Março',
    'Abril',
    'Maio',
    'Junho',
    'Julho',
    'Agosto',
    'Setembro',
    'Outubro',
    'Novembro',
    'Dezembro',
];

/** The twelve months of a year; `index` is -1 for one without days. */
export const monthsOfYear = (months: string[], year: number) =>
    NAMES.map((name, i) => ({
        name,
        index: months.indexOf(`${year}-${String(i + 1).padStart(2, '0')}`),
    }));
