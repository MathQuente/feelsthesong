export interface Song {
    title: string;
    artist: string;
    album: string;
    genre: string;
    year: number | null;
    artwork_url: string | null;
    apple_url: string;
    // Only songs from an anime or game have these.
    category?: Category;
    work?: string;
    status?: string;
    episodes?: string;
    opening?: string | null;
    platforms?: string;
    developer?: string;
}

export interface DailyChallenge {
    id: number;
    preview_url: string;
    date: string;
}

export interface Hint {
    label: string;
    value: string;
}

export interface RoundState {
    status: GameStatus;
    attempts: number;
    near: Near[];
    hints: Hint[];
    song: Song | null;
}

export type GameStatus = 'playing' | 'won' | 'lost';

/** `null` is a skipped attempt. */
export type Guess = string | null;

/** How close a miss was. */
export type Near = 'franchise' | 'artist' | null;

export type Category = 'geral' | 'animes' | 'games';

export interface Day {
    id: number;
    number: number;
    date: string;
}
