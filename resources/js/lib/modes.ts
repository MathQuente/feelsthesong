import type { Category } from '@/types/game';

/** What changes on screen from one mode to another. */
export const MODES: Record<
    Category,
    {
        label: string;
        title: string;
        path: string;
        search: string;
        artist: string;
        genres: string;
    }
> = {
    geral: {
        label: 'Geral',
        title: 'Música',
        path: '/play',
        search: 'Música ou artista',
        artist: 'Artista certo',
        genres: 'Gêneros',
    },
    animes: {
        label: 'Animes',
        title: 'Animes',
        path: '/play/animes',
        search: 'Busque o anime',
        artist: 'Artista certo',
        genres: 'Gêneros do anime',
    },
    games: {
        label: 'Games',
        title: 'Games',
        path: '/play/games',
        search: 'Busque o jogo',
        artist: 'Compositor certo',
        genres: 'Gêneros do jogo',
    },
};

export const dayPath = (category: Category, number: number) =>
    `${MODES[category].path}/${number}`;
