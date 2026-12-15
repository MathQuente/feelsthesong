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
    }
> = {
    geral: {
        label: 'Geral',
        title: 'Música',
        path: '/play',
        search: 'Busque a música ou o artista',
        artist: 'Artista certo',
    },
    animes: {
        label: 'Animes',
        title: 'Animes',
        path: '/play/animes',
        search: 'Busque o anime ou a música',
        artist: 'Artista certo',
    },
    games: {
        label: 'Games',
        title: 'Games',
        path: '/play/games',
        search: 'Busque o jogo',
        artist: 'Compositor certo',
    },
};
