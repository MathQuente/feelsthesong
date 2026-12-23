import type { SavedRound } from '../composables/useGameState';
import type { Category } from '../types/game';

export interface StatsDay {
    id: number;
    number: number;
    date: string;
}

export type Result = Pick<
    SavedRound,
    'status' | 'attempts' | 'genre' | 'year' | 'date' | 'v'
>;

/** One title for every five wins of the mode, on whichever attempt. */
const ladder = (names: string[]) =>
    names.map((name, i) => ({ from: 5 * (i + 1), name }));

export const TITLES: Record<Category, ReturnType<typeof ladder>> = {
    geral: ladder([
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
    ]),
    animes: ladder([
        'Primeiro episódio',
        'Pulador de abertura',
        'Espectador de fim de semana',
        'Fã de shounen',
        'Maratonista de sofá',
        'Cantor de abertura',
        'Leitor de legendas',
        'Colecionador de chaveiros',
        'Aluno transferido',
        'Calouro do clube',
        'Dono da carteira da janela',
        'Rival promissor',
        'Veterano do clube',
        'Caçador de temporadas',
        'Japonês de ouvido',
        'Defensor de filler',
        'Voz do encerramento',
        'Sobrevivente do arco de treino',
        'Crítico de dublagem',
        'Presidente do clube',
        'Otaku de carteirinha',
        'Espadachim iniciante',
        'Aventureiro da guilda',
        'Mestre das maratonas',
        'Herói da vila',
        'Invocador de refrões',
        'Mago das aberturas',
        'Capitão de esquadrão',
        'Samurai das estreias',
        'Ninja das legendas',
        'Domador de spoilers',
        'Poder oculto desperto',
        'Herói do arco final',
        'Transformação completa',
        'Sensei das trilhas',
        'Guardião dos clássicos',
        'Caçador de raridades',
        'Enciclopédia otaku',
        'Rank S',
        'Herói reencarnado',
        'Lenda da guilda',
        'Eremita das aberturas',
        'Espírito do festival',
        'Mestre supremo',
        'Passagem para outro mundo',
        'Rei das temporadas',
        'Além dos limites',
        'Oráculo das estreias',
        'Divindade otaku',
        'Protagonista absoluto',
    ]),
    games: ladder([
        'Tutorial concluído',
        'Press Start',
        'Apertador de botões',
        'Coletor de moedas',
        'Explorador de menus',
        'Noob promissor',
        'Caçador de checkpoints',
        'Jogador casual',
        'Player dois',
        'Subiu de nível',
        'Farmador de XP',
        'Caçador de baús',
        'Sobrevivente da fase um',
        'Veterano de lan house',
        'Mestre do save',
        'Amigo dos NPCs',
        'Herói das side quests',
        'Combo certeiro',
        'Caçador de segredos',
        'Chefe de fase',
        'Só mais uma fase',
        'Tanque da equipe',
        'Suporte de respeito',
        'Atirador de elite',
        'Matador de mini-chefes',
        'Mestre dos atalhos',
        'Caçador de troféus',
        'Domador de chefões',
        'Mago do inventário',
        'Paladino da trilha sonora',
        'Lenda do fliperama',
        'Soprador de cartucho',
        'Modo difícil',
        'Sem perder uma vida',
        'Rei do multiplayer',
        'Guardião do retrô',
        'Caçador de easter eggs',
        'Enciclopédia gamer',
        'Platinador',
        'Cem por cento',
        'Jogo zerado',
        'Novo jogo mais',
        'MVP da partida',
        'Mestre do jogo',
        'Pro player',
        'Rank diamante',
        'Chefão secreto',
        'Modo lendário',
        'Deus Gamer',
        'Final verdadeiro',
    ]),
};

export const STREAK_RULE =
    'Sequência: dias seguidos acertando o desafio no próprio dia.';

const RADAR_GENRES = 6;

/** `days` are the released days of the mode, oldest first; `results` what this browser saved of them. */
export function computeStats(
    days: StatsDay[],
    results: Map<number, Result>,
    category: Category = 'geral',
) {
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

        // An anime or game comes with all its genres in one text; a song has one.
        const named =
            category === 'geral'
                ? [result.genre]
                : (result.genre?.split(',') ?? []);

        for (const name of named.map((n) => n?.trim())) {
            if (name) {
                const genre = genres.get(name) ?? { played: 0, wins: 0 };
                genre.played++;
                genre.wins += won ? 1 : 0;
                genres.set(name, genre);
            }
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
        title: TITLES[category].findLast((t) => wins >= t.from) ?? null,
        nextTitle: TITLES[category].find((t) => wins < t.from) ?? null,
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
