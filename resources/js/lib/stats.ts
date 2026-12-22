import type { SavedRound } from '../composables/useGameState';

export interface StatsDay {
    id: number;
    number: number;
    date: string;
}

export type Result = Pick<
    SavedRound,
    'status' | 'attempts' | 'genre' | 'year' | 'date' | 'v'
>;

/** One title for every five wins, on whichever attempt. */
export const TITLES = [
    'Ouvinte curioso',
    'Cantor de chuveiro',
    'Batuqueiro de mesa',
    'Assobiador de plantão',
    'Dono do fone',
    'Fã de carteirinha',
    'Rei do refrão',
    'Amigo do rádio',
    'Garimpeiro de playlist',
    'Bom de ouvido',
    'Colecionador de vinil',
    'Craque da introdução',
    'DJ da sala',
    'Sabe a letra toda',
    'Ouvido atento',
    'Caçador de melodias',
    'Puxador de coro',
    'Memória musical',
    'Rato de show',
    'Ouvido afiado',
    'DJ da galera',
    'Mestre do karaokê',
    'Detetive do som',
    'Enciclopédia do pop',
    'Meio século de hits',
    'Curador de festival',
    'Radar de sucessos',
    'Guru das paradas',
    'Afinação fina',
    'Ouvido de prata',
    'Produtor de estúdio',
    'Arranjador',
    'Compositor honorário',
    'Regente de plateia',
    'Maestro',
    'Virtuose',
    'Solista',
    'Lenda do karaokê',
    'Mestre das melodias',
    'Ouvido de ouro',
    'Ícone das paradas',
    'Lenda do som',
    'Imortal do vinil',
    'Ouvido de platina',
    'Disco de diamante',
    'Oráculo musical',
    'Sinfonia ambulante',
    'Entidade sonora',
    'Deus do ritmo',
    'Ouvido absoluto',
].map((name, i) => ({ from: 5 * (i + 1), name }));

export const STREAK_RULE =
    'Sequência: dias seguidos acertando o desafio no próprio dia.';

const RADAR_GENRES = 6;

/** `days` are the released days, oldest first; `results` what this browser saved of them. */
export function computeStats(days: StatsDay[], results: Map<number, Result>) {
    const distribution = [0, 0, 0, 0, 0, 0];
    const decades = new Map<number, number>();
    const genres = new Map<string, { played: number; wins: number }>();
    let played = 0;
    let wins = 0;
    let streak = 0;
    let best = 0;

    days.forEach((day, index) => {
        const result = results.get(day.id);

        if (result?.status !== 'won' && result?.status !== 'lost') {
            // The newest day can still be played; any other hole ends the run.
            if (index < days.length - 1) {
                streak = 0;
            }

            return;
        }

        const won = result.status === 'won';

        played++;
        streak = won && result.date === day.date ? streak + 1 : 0;
        best = Math.max(best, streak);

        if (result.genre) {
            const genre = genres.get(result.genre) ?? { played: 0, wins: 0 };
            genre.played++;
            genre.wins += won ? 1 : 0;
            genres.set(result.genre, genre);
        }

        if (!won) {
            return;
        }

        wins++;

        if (result.attempts !== undefined) {
            distribution[result.attempts]++;
        }

        if (result.year) {
            const decade = Math.floor(result.year / 10) * 10;
            decades.set(decade, (decades.get(decade) ?? 0) + 1);
        }
    });

    const counted = distribution.reduce((sum, n) => sum + n, 0);

    return {
        played,
        wins,
        losses: played - wins,
        rate: played ? Math.round((100 * wins) / played) : 0,
        streak,
        best,
        distribution,
        average: counted
            ? distribution.reduce((sum, n, i) => sum + n * (i + 1), 0) / counted
            : null,
        title: TITLES.findLast((t) => wins >= t.from) ?? null,
        nextTitle: TITLES.find((t) => wins < t.from) ?? null,
        decades: [...decades].sort(([a], [b]) => a - b),
        genres: [...genres]
            .sort(([, a], [, b]) => b.played - a.played)
            .slice(0, RADAR_GENRES)
            .map(([name, g]) => ({
                name,
                played: g.played,
                rate: Math.round((100 * g.wins) / g.played),
            })),
    };
}

export type Stats = ReturnType<typeof computeStats>;
